// Draws the pictures that a chat shows under the link of an agent, one for each post and one for each kind of reader.
// Run it again after a change of the looks: pnpm build, then node scripts/share-pictures.mjs http://localhost:8000
import { readFileSync, writeFileSync } from 'node:fs';
import { chromium } from '@playwright/test';
import { resolve } from 'node:path';
import { build } from 'vite';

const out = await build({
    configFile: false, logLevel: 'error', resolve: { alias: { '@': resolve('resources/js') } }, define: { 'process.env.NODE_ENV': '"production"' },
    build: { write: false, lib: { entry: resolve('resources/js/kit/sharing.tsx'), formats: ['iife'], name: 'draw' } },
});
const code = (Array.isArray(out) ? out[0] : out).output[0].code;
const words = { everybody: ['One system for your practice', 'Diary, files, queue and bills in one place'], doctors: ['The evening belongs to you again', 'Diary, files, scripts and bills for doctors'], centres: ['Your whole centre on one page', 'Queue, rooms, team, stock and money'], reception: ['A calm front desk, also at 08:03', 'Who comes, who waits and who calls'], nurses: ['Write it once. Then hold a hand', 'Rounds, medicine and handover on one list'], laboratories: ['From the needle to the report', 'You see who has the sample, and where'], imaging: ['Right picture, right side, right person', 'Requests, diary and reports together'], hospitals: ['One look instead of five calls', 'Beds, wards, theatre, pharmacy and bills'], specialists: ['Made for what you do', 'Teeth, eyes, therapy and more'], shops: ['Sell where clinics work', 'They pay you directly'], money: ['Month end is only the last day', 'Bills, claims and cash that fit together'] };
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
const page = await browser.newPage({ bypassCSP: true });
await page.goto(process.argv[2] ?? 'http://localhost:8000');
await page.addScriptTag({ content: code });
const suits = JSON.parse(readFileSync('../../packages/domain/photos.json', 'utf8')).for;
const look = { doctors: ['doctor', 'laptop'], centres: ['owner', 'board'], reception: ['desk', 'ticket'], nurses: ['nurse', 'checklist'], laboratories: ['lab', 'tubes'], imaging: ['lab', 'xray'], hospitals: ['nurse', 'bed'], specialists: ['doctor', 'tooth'], shops: ['owner', 'truck'], money: ['books', 'chart'], everybody: ['doctor', 'calendar'] };
const all = [...Object.entries(words).map(([key, [title, ask]]) => ({ file: key, key: `${key}-08`, kind: 'challenge', title, ask, text: '', look: look[key][0], things: [look[key][1]], photo: suits[key][0] })), ...JSON.parse(readFileSync('../../packages/domain/share-library.json', 'utf8')).posts.map((p) => ({ ...p, file: p.key }))];
for (const p of all) {
    const data = await page.evaluate(async (x) => { const c = document.createElement('canvas'); await window.draw.drawPost(c, x, '', 'link'); return c.toDataURL('image/jpeg', 0.74); }, p);
    writeFileSync(`public/site/share/${p.file}.jpg`, Buffer.from(data.split(',')[1], 'base64'));
}
await browser.close();
