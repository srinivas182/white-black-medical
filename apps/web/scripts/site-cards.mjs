// Draws the icon of the product, and the picture that a chat or a network shows under a link to each public page.
// Run it again after a change of packages/domain/website.json or of the screens: node scripts/site-cards.mjs http://localhost:8000
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { chromium } from '@playwright/test';

const book = JSON.parse(readFileSync('../../packages/domain/website.json', 'utf8'));
const screen = (f) => `data:image/webp;base64,${readFileSync(`public/site/${f}.webp`).toString('base64')}`;
const esc = (s) => s.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);
// Light and dark end of each area colour, as in packages/design.
const colours = [['#f0b429', '#b67a00'], ['#6f86ff', '#3d55e0'], ['#38c08d', '#0b7450'], ['#a57ff0', '#7a4bd1'], ['#f673b0', '#c02a72'], ['#3dbcd8', '#077189'], ['#ff9550', '#bd480a'], ['#6f86ff', '#3d55e0']];
const leaf = 'M0 -40 C 32 -54 48 -88 48 -112 C 48 -142 27 -160 0 -160 C -27 -160 -48 -142 -48 -112 C -48 -88 -32 -54 0 -40 Z';
const flower = `${colours.map(([a, b], i) => `<linearGradient id="c${i}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="${a}"/><stop offset="1" stop-color="${b}"/></linearGradient>`).join('')}${colours.map((_, i) => `<path d="${leaf}" fill="url(#c${i})" transform="rotate(${i * 45})"/>`).join('')}`;
const sign = `<path d="M-14 -40h28v26h26v28h-26v26h-28v-26h-26v-28h26z" fill="#16203a"/>`;
const icon = (box, room) => `<svg xmlns="http://www.w3.org/2000/svg" viewBox="${-box} ${-box} ${2 * box} ${2 * box}">${room}${flower}${sign}</svg>`;
writeFileSync('public/favicon.svg', `${icon(166, '')}\n`);

const wide = new Set(['owner', 'diary', 'lab', 'bed', 'shop']);
const looks = {
    home: ['owner', 'queue', '#dfe5ff', '#ffe6f1'], doctors: ['diary', 'book', '#fff2d1', '#ffeddf'], centres: ['owner', 'queue', '#e0e6ff', '#efe7ff'], laboratories: ['lab', 'pass', '#dcf4fa', '#e8ecff'],
    hospitals: ['bed', 'queue', '#ffe6f1', '#efe7ff'], shops: ['shop', 'pay', '#ffeddf', '#fff2d1'], patients: ['pass', 'queue', '#dcf6ea', '#dcf4fa'], prices: ['pay', 'book', '#dcf6ea', '#fff2d1'],
    switch: ['diary', 'book', '#efe7ff', '#dcf4fa'], safety: ['pass', 'book', '#dcf4fa', '#dcf6ea'], news: ['owner', 'queue', '#fff2d1', '#ffe6f1'], agents: ['owner', 'pay', '#ffe6f1', '#fff2d1'], join: ['owner', 'book', '#dcf6ea', '#e8ecff'],
};
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
const page = await browser.newPage({ viewport: { width: 1200, height: 630 }, bypassCSP: true });
// The website itself brings the letters.
await page.goto(process.argv[2] ?? 'http://localhost:8000');
await page.evaluate(() => Promise.all(["700 60px 'Gabarito Variable'", "400 30px 'Atkinson Hyperlegible Next Variable'", "600 30px 'Atkinson Hyperlegible Next Variable'"].map((f) => document.fonts.load(f))));
mkdirSync('public/site/cards', { recursive: true });
for (const { key, card, name } of [...book.pages, { key: 'join', ...book.join }]) {
    const [main, side, one, two] = looks[key];
    const big = wide.has(main);
    await page.evaluate((html) => { document.body.innerHTML = html; }, `<div style="position:fixed;inset:0;z-index:99;overflow:hidden;background:linear-gradient(120deg,#fff 30%,${one} 70%,${two});color:#16203a;font-family:'Atkinson Hyperlegible Next Variable'">
        <div style="position:absolute;left:64px;top:56px;display:flex;align-items:center;gap:18px"><div style="width:72px;height:72px">${icon(166, '')}</div><b style="font:700 32px 'Gabarito Variable'">Black and White Medicals</b></div>
        <div style="position:absolute;left:64px;top:184px;width:560px"><div style="font:700 ${card.title.length > 34 ? 60 : 68}px/1.06 'Gabarito Variable';letter-spacing:-.5px;text-wrap:balance">${esc(card.title)}</div><div style="margin-top:22px;font-size:29px;line-height:1.35;color:#3c4660;max-width:520px">${esc(card.text)}</div></div>
        <div style="position:absolute;left:64px;bottom:50px;font-size:25px;font-weight:600;color:#56607a">blackandwhitemedical.com</div>
        <div style="position:absolute;left:${big ? 680 : 740}px;top:${big ? 118 : 70}px;width:${big ? 700 : 262}px;height:${big ? 440 : 620}px;border-radius:${big ? 22 : 34}px;border:${big ? 6 : 9}px solid #16203a;overflow:hidden;background:#fff;box-shadow:0 30px 60px #16203a40"><img src="${screen(main)}" style="width:100%;display:block"></div>
        <div style="position:absolute;left:${big ? 640 : 950}px;top:${big ? 262 : 150}px;width:${big ? 206 : 226}px;height:${big ? 420 : 540}px;border-radius:30px;border:8px solid #16203a;overflow:hidden;background:#fff;box-shadow:0 24px 50px #16203a59"><img src="${screen(side)}" style="width:100%;display:block"></div>
    </div>`);
    await page.waitForFunction(() => [...document.images].every((i) => i.complete && i.naturalWidth > 0));
    await page.screenshot({ path: `public/site/cards/${key}.jpg`, type: 'jpeg', quality: 84 });
    void name;
}
for (const [file, size, room] of [['icon-32', 32, ''], ['apple-touch-icon', 180, '<rect x="-216" y="-216" width="432" height="432" fill="#fff"/>'], ['icon-192', 192, '<rect x="-216" y="-216" width="432" height="432" fill="#fff"/>'], ['icon-512', 512, '<rect x="-216" y="-216" width="432" height="432" fill="#fff"/>']]) {
    await page.setViewportSize({ width: size, height: size });
    await page.evaluate((svg) => { document.body.innerHTML = `<div style="position:fixed;inset:0;z-index:99;line-height:0">${svg}</div>`; document.body.style.background = document.documentElement.style.background = 'transparent'; }, icon(room === '' ? 166 : 216, room));
    await page.screenshot({ path: `public/${file}.png`, omitBackground: true });
}
await browser.close();
