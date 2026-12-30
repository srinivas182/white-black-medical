import assert from 'node:assert/strict';
import { execFileSync, spawnSync } from 'node:child_process';
import { chmodSync, mkdtempSync, readFileSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { test } from 'node:test';
import { isNight, updateAll, updateCell, waves } from './update-cells.mjs';

const cells = (n) => [...Array.from({ length: n }, (_, i) => ({ name: `za-${i + 1}`, version: '1' })), { name: 'test', version: '1', test: true }];
/** A made-up hosting. It remembers which version each cell runs, and "no" says what goes wrong. */
function hosting(no = () => false) {
    const log = [], runs = {}, waits = [];
    return { log, runs, waits, wait: async (s) => void waits.push(s), run: async (step, cell, version) => { log.push(`${step} ${cell} ${version}`); if (no(step, cell, version, log)) return false; if (step === 'switch') runs[cell] = version; return true; } };
}

test('goes to the test cell, one live cell, then more', () => {
    assert.deepEqual(waves(cells(21)).map((w) => w.length), [1, 1, 2, 8, 10]);
    assert.equal(waves(cells(21))[0][0].name, 'test');
    assert.deepEqual(waves(cells(1)).map((w) => w.length), [1, 1]);
    assert.throws(() => waves([{ name: 'za-1', version: '1' }]), /no test cell/);
});

test('tries each country in one cell before all its cells get it', () => {
    const two = [...cells(6).map((c) => ({ ...c, country: 'ZA' })), { name: 'xa-1', version: '1', country: 'XA' }, { name: 'xa-2', version: '1', country: 'XA' }, { name: 'xb-1', version: '1', country: 'XB' }];
    const order = waves(two).map((w) => w.map((c) => c.name));
    assert.deepEqual(order.slice(0, 4), [['test'], ['za-1'], ['xa-1'], ['xb-1']]);
    assert.equal(order.flat().length, two.length);
    // One cell of a new country never goes first, wherever it stands in the list.
    assert.equal(waves([two.at(-1), ...two.slice(0, -1)])[1][0].name, 'za-1');
});

test('waits for the night of each country', async () => {
    assert.equal(isNight({ zone: 'Africa/Johannesburg' }, '1-5', new Date('2027-01-05T00:30:00Z')), true);
    assert.equal(isNight({ zone: 'Africa/Johannesburg' }, '1-5', new Date('2027-01-05T03:30:00Z')), false);
    assert.equal(isNight({ zone: 'Asia/Kathmandu' }, '22-4', new Date('2027-01-05T17:00:00Z')), true);
    assert.equal(isNight({}, '1-5'), true);
    const h = hosting();
    let at = Date.parse('2027-01-05T20:00:00Z');
    h.wait = async (s) => void (at += s * 1000);
    h.now = () => new Date(at);
    assert.equal((await updateAll([{ name: 'test', version: '1', test: true, zone: 'Africa/Johannesburg' }, { name: 'za-1', version: '1', zone: 'Africa/Johannesburg' }], '2', h, { rest: 0, night: '1-5', say: () => {} })).ok, true);
    assert.equal(new Date(at).toISOString().slice(0, 13), '2027-01-05T23');
});

test('gives every cell the new version when all is well, with a rest between waves', async () => {
    const h = hosting();
    assert.deepEqual(await updateAll(cells(12), '2', h, { rest: 5, say: () => {} }), { ok: true });
    assert.equal(Object.values(h.runs).filter((v) => v === '2').length, 13);
    assert.equal(h.waits.filter((s) => s === 5).length, waves(cells(12)).length - 1);
});

test('puts the old version back and stops when a cell does not work', async () => {
    const h = hosting((step, cell, version) => step === 'after' && cell === 'za-1' && version === '2');
    assert.deepEqual(await updateAll(cells(12), '2', h, { say: () => {} }), { ok: false, cell: 'za-1', result: 'back' });
    assert.deepEqual(h.runs, { test: '2', 'za-1': '1' });
});

test('changes nothing for people when a check before says no, or the tables cannot change', async () => {
    for (const bad of ['before', 'tables']) {
        const h = hosting((step) => step === bad);
        assert.equal(await updateCell({ name: 'za-1', version: '1' }, '2', h), 'stopped');
        assert.deepEqual(h.runs, {});
    }
});

test('wants it to work several times in a row', async () => {
    let n = 0;
    const h = hosting((step) => step === 'after' && ++n === 3);
    assert.equal(await updateCell({ name: 'za-1', version: '1' }, '2', h), 'done');
    assert.equal(n, 6);
});

test('says loudly when the old version does not work either', async () => {
    assert.equal(await updateCell({ name: 'za-1', version: '1' }, '2', hosting((step) => step === 'after')), 'broken');
});

test('works from the command line with a real program as tool', () => {
    const dir = mkdtempSync(join(tmpdir(), 'cells-'));
    const [list, tool, log] = ['cells.json', 'tool.sh', 'log'].map((f) => join(dir, f));
    writeFileSync(list, JSON.stringify(cells(1)));
    writeFileSync(tool, `#!/bin/sh\necho "$1 $2 $3" >> ${log}\n[ "$1 $2 $3" != "before za-1 bad" ]\n`);
    chmodSync(tool, 0o755);
    const start = (version) => spawnSync(process.execPath, [new URL('./update-cells.mjs', import.meta.url).pathname, version, '--cells', list, '--tool', tool, '--rest', '0'], { encoding: 'utf8' });
    const bad = start('bad; rm -rf x');
    assert.equal(bad.status, 2);
    // The checks after an update wait 20 seconds in real life, so only the stop is played here.
    writeFileSync(list, JSON.stringify([{ name: 'test', version: 'bad', test: true }, { name: 'za-1', version: '1' }]));
    const stopped = start('bad');
    assert.equal(stopped.status, 1);
    assert.match(stopped.stderr, /Stopped at za-1: stopped/);
    assert.equal(readFileSync(log, 'utf8'), 'before za-1 bad\n');
    execFileSync('rm', ['-r', dir]);
});
