// Draws the icon of the product, and the picture that a chat or a network shows under a link to each public page.
// Run it again after a change of packages/domain/website.json or of the screens: node scripts/site-cards.mjs http://localhost:8000
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { chromium } from '@playwright/test';

const book = JSON.parse(readFileSync('../../packages/domain/website.json', 'utf8'));
const screen = (f) => `data:image/webp;base64,${readFileSync(`public/site/${f}.webp`).toString('base64')}`;
const esc = (s) => s.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);
/** The logo, as on the website and in the menu. Around it `room`, so a phone can cut its corners. */
const logo = (room, back) => `<svg xmlns="http://www.w3.org/2000/svg" viewBox="${-room} ${-room} ${44 + 2 * room} ${44 + 2 * room}"><rect x="${-room}" y="${-room}" width="${44 + 2 * room}" height="${44 + 2 * room}"${back}/><path d="M22 0h9a13 13 0 0 1 13 13v18a13 13 0 0 1-13 13h-9z" fill="#16203a"/><path d="M17 11h5v22h-5v-6h-7V17h7z" fill="#16203a"/><path d="M22 11h5v6h7v10h-7v6h-5z" fill="#fff"/></svg>`;
const edge = ' rx="15" fill="#fff" stroke="#16203a" stroke-width="2"';
writeFileSync('public/favicon.svg', `${logo(3, edge)}\n`);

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
        <div style="position:absolute;left:64px;top:56px;display:flex;align-items:center;gap:18px"><div style="width:72px;height:72px">${logo(3, edge)}</div><b style="font:700 32px 'Gabarito Variable'">Black and White Medicals</b></div>
        <div style="position:absolute;left:64px;top:184px;width:560px"><div style="font:700 ${card.title.length > 34 ? 60 : 68}px/1.06 'Gabarito Variable';letter-spacing:-.5px;text-wrap:balance">${esc(card.title)}</div><div style="margin-top:22px;font-size:29px;line-height:1.35;color:#3c4660;max-width:520px">${esc(card.text)}</div></div>
        <div style="position:absolute;left:64px;bottom:50px;font-size:25px;font-weight:600;color:#56607a">blackandwhitemedical.com</div>
        <div style="position:absolute;left:${big ? 680 : 740}px;top:${big ? 118 : 70}px;width:${big ? 700 : 262}px;height:${big ? 440 : 620}px;border-radius:${big ? 22 : 34}px;border:${big ? 6 : 9}px solid #16203a;overflow:hidden;background:#fff;box-shadow:0 30px 60px #16203a40"><img src="${screen(main)}" style="width:100%;display:block"></div>
        <div style="position:absolute;left:${big ? 640 : 950}px;top:${big ? 262 : 150}px;width:${big ? 206 : 226}px;height:${big ? 420 : 540}px;border-radius:30px;border:8px solid #16203a;overflow:hidden;background:#fff;box-shadow:0 24px 50px #16203a59"><img src="${screen(side)}" style="width:100%;display:block"></div>
    </div>`);
    await page.waitForFunction(() => [...document.images].every((i) => i.complete && i.naturalWidth > 0));
    await page.screenshot({ path: `public/site/cards/${key}.jpg`, type: 'jpeg', quality: 84 });
    void name;
}
for (const [file, size] of [['icon-32', 32], ['apple-touch-icon', 180], ['icon-192', 192], ['icon-512', 512]]) {
    await page.setViewportSize({ width: size, height: size });
    await page.evaluate((svg) => { document.body.innerHTML = `<div style="position:fixed;inset:0;z-index:99;line-height:0">${svg}</div>`; document.body.style.background = document.documentElement.style.background = 'transparent'; }, size === 32 ? logo(3, edge) : logo(9, ' fill="#fff"'));
    await page.screenshot({ path: `public/${file}.png`, omitBackground: true });
}
await browser.close();
