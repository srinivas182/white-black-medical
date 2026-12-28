import assert from 'node:assert/strict';
import { existsSync, mkdtempSync, readdirSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { createServer as tcp } from 'node:net';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { afterEach, test } from 'node:test';
import { check, Link } from './link.mjs';
import { astmText, block, fileText, frames, hl7Text, sendAstm, sendHl7 } from './machines.mjs';
import { ACK, Blocks, checksum, ENQ, EOT, Frames, NAK } from './talk.mjs';

const tube = [{ sample: 'ABCD234567', values: [['GLU', '5.4', 'mmol/L'], ['K', '4.1', 'mmol/L', 'H', 'Slightly cloudy']] }];
const key = 'a'.repeat(64);
const open = [];
afterEach(() => { open.splice(0).forEach((c) => c()); });
const soon = async (ok) => { for (let i = 0; i < 300; i++) { if (ok()) return; await new Promise((r) => setTimeout(r, 10)); } assert.fail('It did not happen'); };

/** A made-up server. "says" gives the status for each message. */
async function office(says = () => 200) {
    const got = [], beats = [];
    const s = createServer((req, res) => {
        let b = '';
        req.on('data', (d) => { b += d; }).on('end', () => {
            const body = JSON.parse(b);
            if (req.url.endsWith('/beat')) { beats.push(body); res.end('{}'); return; }
            const status = says(got.length, req);
            if (status === 200) got.push({ text: Buffer.from(body.said, 'base64').toString('latin1'), cut: body.cut, key: req.headers.authorization });
            res.statusCode = status; res.end('{}');
        });
    });
    await new Promise((r) => s.listen(0, '127.0.0.1', r));
    open.push(() => { s.closeAllConnections(); s.close(); });
    return { got, beats, address: `http://127.0.0.1:${s.address().port}/api/machines/x` };
}
async function beside(machine, address, more = {}) {
    const disc = mkdtempSync(join(tmpdir(), 'link-'));
    const port = await new Promise((r) => { const t = tcp().listen(0, '127.0.0.1', () => { const p = t.address().port; t.close(() => r(p)); }); });
    const link = new Link({ name: 'M 1', key, host: '127.0.0.1', ...(machine.way === 'file' || machine.connect ? {} : { listen: port }), ...machine }, { address, disc, every: { look: 20, again: 20, most: 40, quiet: 80 }, ...more }).start();
    open.push(() => link.stop());
    if (machine.way !== 'file' && !machine.connect) await soon(() => link.port);
    return { link, port, disc };
}
const talk = (line, bytes) => [...line.take(Buffer.from(bytes))];

test('ASTM: whole frames only, each one once, and saved before the last yes', () => {
    const kept = [];
    const line = new Frames((b, cut) => kept.push([b.toString('latin1'), cut]));
    const text = astmText(tube);
    const all = frames(text, 20);
    assert.ok(all.length > 8, 'the numbers of the frames begin again at 0');
    assert.deepEqual(talk(line, all[0]), [], 'nothing counts before the machine has asked');
    assert.deepEqual(talk(line, [ENQ]), [ACK]);
    const broken = Buffer.from(all[0]); broken[5] ^= 1;
    assert.deepEqual(talk(line, broken), [NAK]);
    assert.deepEqual(talk(line, all[1]), [NAK], 'one is missing');
    for (const [i, f] of all.entries()) {
        assert.equal(kept.length, 0);
        // Byte by byte, as a slow line does.
        const back = [...f].flatMap((b) => talk(line, [b]));
        assert.deepEqual(back, [ACK]);
        if (i === 2) assert.deepEqual(talk(line, f), [ACK], 'our yes got lost');
    }
    assert.deepEqual(kept, [[text, false]]);
    talk(line, [EOT]);
    assert.equal(kept.length, 1);
});

test('ASTM: no yes when the disc is full, and a message that broke off is kept as such', () => {
    let full = true;
    const kept = [];
    const line = new Frames((b, cut) => { if (full) throw new Error('full'); kept.push([b.toString('latin1'), cut]); });
    const text = astmText(tube);
    talk(line, [ENQ]);
    const [one] = frames(text, 5000);
    assert.deepEqual(talk(line, one), [NAK]);
    full = false;
    assert.deepEqual(talk(line, one), [ACK]);
    talk(line, [EOT, ENQ]);
    assert.deepEqual(talk(line, frames(text, 40)[0]), [ACK]);
    line.end();
    assert.deepEqual(kept.map(([, cut]) => cut), [false, true]);
    assert.equal(checksum(Buffer.from('A')), '41');
});

test('HL7: the answer carries the number of the message, and says no when it is not saved', () => {
    const kept = [];
    let full = false;
    const line = new Blocks((b, cut) => { if (full) throw new Error('full'); kept.push([b.toString('latin1'), cut]); });
    const text = hl7Text(tube, '77');
    const bytes = block(text);
    assert.equal(line.take(bytes.subarray(0, 30)).length, 0);
    const back = line.take(Buffer.concat([bytes.subarray(30), bytes])).toString('latin1');
    assert.equal(back.match(/MSA\|AA\|77/g).length, 2);
    assert.match(back, /ACK\^R01/);
    full = true;
    assert.match(line.take(bytes).toString('latin1'), /MSA\|AE\|77/);
    full = false;
    line.take(bytes.subarray(0, 50));
    line.end();
    assert.deepEqual(kept.map(([, c]) => c), [false, false, true]);
    assert.equal(kept[0][0], text);
});

test('sends what machines say over the network, with the key of the machine', async () => {
    const server = await office();
    const a = await beside({ way: 'astm' }, server.address);
    await sendAstm(a.port, astmText(tube), 40);
    const b = await beside({ way: 'hl7', name: 'M 2', key: 'b'.repeat(64) }, server.address);
    assert.match(await sendHl7(b.port, hl7Text(tube)), /MSA\|AA/);
    await soon(() => server.got.length === 2);
    assert.deepEqual(server.got.map((g) => g.text).sort(), [astmText(tube), hl7Text(tube)].sort());
    assert.deepEqual(server.got.map((g) => g.key).sort(), [`Bearer ${key}`, `Bearer ${'b'.repeat(64)}`]);
    await soon(() => a.link.waiting().length + b.link.waiting().length === 0);
});

test('goes to a machine that waits to be called, and comes back when it was away', async () => {
    const server = await office();
    const machine = tcp((s) => s.end(block(hl7Text(tube))));
    await new Promise((r) => machine.listen(0, '127.0.0.1', r));
    open.push(() => machine.close());
    const { port } = machine.address();
    const { link } = await beside({ way: 'hl7', connect: { host: '127.0.0.1', port } }, server.address);
    await soon(() => server.got.length >= 2);
    machine.close();
    await soon(() => link.trouble === 'machine');
});

test('keeps everything while there is no internet, also over a restart, and sends it in the same order', async () => {
    let up = false;
    const server = await office(() => (up ? 200 : 503));
    const { link, port, disc } = await beside({ way: 'hl7' }, server.address);
    for (const n of ['1', '2', '3']) await sendHl7(port, hl7Text(tube, n));
    assert.equal(link.waiting().length, 3);
    link.stop();
    up = true;
    const again = new Link(link.machine, { address: server.address, disc, every: { again: 20 } });
    open.push(() => again.stop());
    await again.send();
    // One can arrive twice, when the program stopped before it heard the yes. The server knows it and keeps one.
    assert.deepEqual([...new Set(server.got.map((g) => g.text))], ['1', '2', '3'].map((n) => hl7Text(tube, n)));
    assert.equal(again.waiting().length, 0);
});

test('a key that is ended keeps the messages here. One that the server can never take makes way for the others', async () => {
    let status = 401;
    const server = await office(() => status);
    const { link, port } = await beside({ way: 'hl7' }, server.address);
    await sendHl7(port, hl7Text(tube, '1'));
    await new Promise((r) => setTimeout(r, 100));
    assert.equal(link.waiting().length, 1);
    status = 422;
    await soon(() => link.waiting().length === 0);
    assert.equal(readdirSync(join(link.folder, 'refused')).length, 1);
    await link.beat();
    assert.deepEqual(server.beats.at(-1), { queue: 0, trouble: 'refused' });
});

test('never follows an answer to another address', async () => {
    const other = await office();
    const moved = createServer((req, res) => { res.statusCode = 307; res.setHeader('location', `${other.address}/say`); res.end(); });
    await new Promise((r) => moved.listen(0, '127.0.0.1', r));
    open.push(() => { moved.closeAllConnections(); moved.close(); });
    const { link, port } = await beside({ way: 'hl7' }, `http://127.0.0.1:${moved.address().port}/api`);
    await sendHl7(port, hl7Text(tube));
    await new Promise((r) => setTimeout(r, 150));
    assert.equal(other.got.length, 0);
    assert.equal(link.waiting().length, 1);
});

test('reads a file only when it has stopped growing, and never deletes it', async () => {
    const server = await office();
    const folder = mkdtempSync(join(tmpdir(), 'export-'));
    const { link } = await beside({ way: 'file', folder }, server.address);
    writeFileSync(join(folder, 'run1.csv'), fileText(tube));
    await soon(() => server.got.length === 1);
    assert.equal(server.got[0].text, fileText(tube));
    await soon(() => existsSync(join(folder, 'sent', 'run1.csv')));
    writeFileSync(join(folder, 'run1.csv'), fileText(tube) + 'x');
    await soon(() => server.got.length === 2);
    await soon(() => readdirSync(join(folder, 'sent')).length === 2);
    link.stop();
});

test('says what is wrong in the settings, and never sends without https', () => {
    const m = { name: 'A', key, way: 'astm', listen: 4001 };
    assert.deepEqual(check({ address: 'https://x.example/api/machines/1', machines: [m, { ...m, name: 'B', way: 'file', folder: '/x' }] }), []);
    assert.equal(check({ address: 'http://x.example/api', machines: [m] }).length, 1);
    assert.equal(check({ address: 'https://x.example', machines: [m, m] }).length, 1);
    assert.equal(check({ address: 'https://x.example', machines: [{ ...m, key: 'no', way: 'fax', listen: 0 }] }).length, 3);
    assert.equal(check({}).length, 2);
});
