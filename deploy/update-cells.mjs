#!/usr/bin/env node
/**
 * Brings a new version of the program to all cells: the test cell, one live cell, then more at a time.
 * A cell that does not work gets its old version back, and no other cell gets the new one.
 *
 *   node deploy/update-cells.mjs <version> --cells deploy/cells.json --tool ./deploy/tool.sh [--rest 86400] [--night 1-5]
 *
 * The tool is the only part that knows the hosting. It is called as: tool <step> <cell> <version>, and answers with exit 0 or 1.
 *   before   runs "php artisan release:check before" with the new program, next to the old one
 *   tables   runs the changes of the tables (they only add, so the old program goes on working)
 *   switch   sends people to the given version
 *   after    runs "php artisan release:check after"
 */
import { spawnSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { pathToFileURL } from 'node:url';

/**
 * The order: test cell alone, first live cell alone, then the first cell of each other country, one after the other, then a tenth, half and the rest.
 * A rule of a country breaks only there. So no country gets a new version in all its cells before one of them has worked with it for a day.
 */
export function waves(cells) {
    const [test, ...live] = [...cells].sort((a, b) => Number(b.test ?? false) - Number(a.test ?? false));
    if (!test?.test) throw new Error('There is no test cell. The first cell must be one without real patients.');
    const many = (c) => live.filter((l) => l.country === c.country).length;
    // The country with most cells goes first: we know it best.
    const first = [...live].sort((a, b) => Number(a.test ?? false) - Number(b.test ?? false) || many(b) - many(a))[0];
    const scouts = first ? [...new Set(live.map((c) => c.country))].filter((c) => c !== first.country).map((c) => live.find((l) => l.country === c)) : [];
    const rest = live.filter((c) => c !== first && !scouts.includes(c));
    const cut = [0, Math.ceil(rest.length * 0.1), Math.ceil(rest.length * 0.5), rest.length];
    return [[test], first ? [first] : [], ...scouts.map((c) => [c]), ...[1, 2, 3].map((i) => rest.slice(cut[i - 1], cut[i]))].filter((w) => w.length > 0);
}

/** Is it night where this cell works? "1-5" is from one to before five. A cell that does not say where it is has no night. */
export function isNight(cell, hours, now = new Date()) {
    if (!hours || !cell.zone || cell.test) return true;
    const [from, until] = hours.split('-').map(Number);
    const hour = Number(new Intl.DateTimeFormat('en-GB', { timeZone: cell.zone, hour: '2-digit', hourCycle: 'h23' }).format(now));
    return from < until ? hour >= from && hour < until : hour >= from || hour < until;
}

/** One cell. Gives "done", "stopped" (nothing has changed for people), "back", or "broken" (the old version does not work either). */
export async function updateCell(cell, version, { run, wait, tries = 10, good = 3 }) {
    if (!(await run('before', cell.name, version))) return 'stopped';
    if (!(await run('tables', cell.name, version))) return 'stopped';
    const works = async (now) => {
        let inRow = 0;
        // Several times good, one after the other: a program can fall over in its first minute.
        for (let i = 0; i < tries; i++) {
            inRow = (await run('after', cell.name, now)) ? inRow + 1 : 0;
            if (inRow === good) return true;
            await wait(20);
        }
        return false;
    };
    if ((await run('switch', cell.name, version)) && (await works(version))) return 'done';
    return (await run('switch', cell.name, cell.version)) && (await works(cell.version)) ? 'back' : 'broken';
}

export async function updateAll(cells, version, tools, { rest = 86_400, night = '', say = console.log } = {}) {
    const order = waves(cells);
    for (const [i, wave] of order.entries()) {
        say(`Wave ${i + 1} of ${order.length}: ${wave.map((c) => c.name).join(', ')}`);
        for (const cell of wave) {
            if (cell.version === version) { say(`  ${cell.name}: has it already`); continue; }
            if (!isNight(cell, night, tools.now?.())) {
                say(`  ${cell.name}: waits for the night in ${cell.zone}`);
                while (!isNight(cell, night, tools.now?.())) await tools.wait(600);
            }
            const result = await updateCell(cell, version, tools);
            say(`  ${cell.name}: ${result}`);
            if (result !== 'done') return { ok: false, cell: cell.name, result };
            cell.version = version;
        }
        if (i < order.length - 1) await tools.wait(rest);
    }
    return { ok: true };
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
    const [version, ...rest] = process.argv.slice(2);
    const option = (name, or) => (rest.includes(`--${name}`) ? rest[rest.indexOf(`--${name}`) + 1] : or);
    const [list, tool] = [option('cells'), option('tool')];
    if (!/^[\w.-]{1,60}$/.test(version ?? '') || !list || !tool) { console.error('Use: update-cells.mjs <version> --cells <file> --tool <program> [--rest <seconds>] [--night 1-5]'); process.exit(2); }
    const night = option('night', '');
    if (night && !/^([01]?\d|2[0-3])-([01]?\d|2[0-3])$/.test(night)) { console.error('--night needs two hours, for example 1-5'); process.exit(2); }
    const cells = JSON.parse(readFileSync(list, 'utf8'));
    const run = async (...words) => spawnSync(tool, words, { stdio: 'inherit' }).status === 0;
    const wait = (seconds) => new Promise((done) => setTimeout(done, seconds * 1000));
    const end = await updateAll(cells, version, { run, wait }, { rest: Number(option('rest', 86_400)), night });
    if (!end.ok) { console.error(`Stopped at ${end.cell}: ${end.result}. No other cell has the new version.${end.result === 'broken' ? ' THE OLD VERSION DOES NOT WORK EITHER: call somebody now.' : ''}`); process.exit(1); }
}
