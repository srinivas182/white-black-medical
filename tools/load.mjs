// Load test of our own program on our own machine. Never point it at a system of somebody else, nor at the live one.
// node tools/load.mjs sessions.json --at=300 --seconds=60 --pause=5000 [--url=http://127.0.0.1:8300]
// Each "person" belongs to another centre, opens a page, reads it for a while, and opens the next one.
import { readFileSync } from 'node:fs';
import http from 'node:http';

const [file, ...rest] = process.argv.slice(2);
const said = Object.fromEntries(rest.map((r) => r.replace(/^--/, '').split('=')));
const url = new URL(said.url ?? 'http://127.0.0.1:8300');
if (!['127.0.0.1', 'localhost'].includes(url.hostname)) throw new Error('Only for this machine.');
const people = JSON.parse(readFileSync(file, 'utf8'));
const many = Number(said.at ?? 50), seconds = Number(said.seconds ?? 30), pause = Number(said.pause ?? 5000);
/** What a morning looks like: the queue and the diary all the time, the money now and then. */
const pages = [['/centre', 3], ['/centre/queue', 5], ['/centre/diary', 4], ['/centre/patients', 3], ['/centre/patients?find=Dlamini', 2], ['/centre/patients/{patient}', 3], ['/centre/bills', 2], ['/centre/income', 1]];
const bag = pages.flatMap(([p, n]) => Array(n).fill(p));
const agent = new http.Agent({ keepAlive: false });
const times = new Map(), wrong = new Map();
let end = 0;

const ask = (person, path) => new Promise((done) => {
    const from = performance.now();
    http.get({ host: url.hostname, port: url.port, path: path.replace('{patient}', person.patient), headers: { cookie: person.cookie }, agent }, (r) => {
        r.resume();
        r.on('end', () => {
            const took = performance.now() - from;
            if (r.statusCode === 200) times.set(path, [...(times.get(path) ?? []), took]);
            else wrong.set(`${path} ${r.statusCode} ${r.headers.location ?? ''}`, (wrong.get(`${path} ${r.statusCode} ${r.headers.location ?? ''}`) ?? 0) + 1);
            done();
        });
    }).on('error', (e) => { wrong.set(e.code, (wrong.get(e.code) ?? 0) + 1); done(); });
});
const wait = (ms) => new Promise((r) => setTimeout(r, ms));
async function person(i) {
    const me = people[i % people.length];
    await wait(Math.random() * pause);
    for (let k = i; performance.now() < end; k += 7) { await ask(me, bag[k % bag.length]); await wait(pause * (0.5 + Math.random())); }
}
const at = (list, p) => { const s = [...list].sort((a, b) => a - b); return Math.round(s[Math.min(s.length - 1, Math.floor(s.length * p))] ?? 0); };
const begun = performance.now();
end = begun + seconds * 1000;
await Promise.all(Array.from({ length: many }, (_, i) => person(i)));
const all = [...times.values()].flat(), took = (performance.now() - begun) / 1000;
console.log(`${many} people, ${all.length} pages in ${Math.round(took)} s, ${(all.length / took).toFixed(1)} pages a second. Half under ${at(all, 0.5)} ms, 95% under ${at(all, 0.95)} ms, slowest ${at(all, 1)} ms`);
for (const [p, l] of [...times].sort((a, b) => at(b[1], 0.95) - at(a[1], 0.95))) console.log(`  ${p.padEnd(34)} ${String(l.length).padStart(5)}  half ${at(l, 0.5)} ms, 95% ${at(l, 0.95)} ms`);
if (wrong.size) console.log('NOT GOOD', Object.fromEntries(wrong));
