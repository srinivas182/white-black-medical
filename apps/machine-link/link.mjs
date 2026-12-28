#!/usr/bin/env node
/**
 * The small program beside the machines of a laboratory. It listens to the machines inside the laboratory, writes each message to the disc,
 * and sends it out. Nothing from outside can reach it: it opens no door to the internet, it only calls.
 * No server, no internet: the messages wait on the disc and go out later, in the same order.
 *
 *   node link.mjs settings.json
 */
import { closeSync, existsSync, fsyncSync, mkdirSync, openSync, readdirSync, readFileSync, realpathSync, renameSync, rmSync, statSync, writeSync } from 'node:fs';
import { createServer, connect } from 'node:net';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { Blocks, Frames, MOST } from './talk.mjs';

const BEAT = 5 * 60_000;

/** First whole on the disc, then with its name. So a cut of the power leaves no half message. */
export function save(folder, name, text) {
    const [part, whole] = [join(folder, `${name}.part`), join(folder, name)];
    const file = openSync(part, 'w', 0o600);
    try { writeSync(file, text); fsyncSync(file); } finally { closeSync(file); }
    renameSync(part, whole);
}

export function check(settings) {
    const wrong = [];
    const address = URL.canParse(settings?.address) ? new URL(settings.address) : null;
    if (address === null) wrong.push('The address is missing. Copy it from the page of the machine.');
    else if (address.protocol !== 'https:' && !['localhost', '127.0.0.1', '[::1]'].includes(address.hostname)) wrong.push('The address has to begin with https.');
    if (!Array.isArray(settings?.machines) || settings.machines.length === 0) wrong.push('No machine stands in the settings.');
    const names = new Set();
    for (const m of settings?.machines ?? []) {
        if (!/^[\w -]{1,40}$/.test(m.name ?? '') || names.has(m.name)) wrong.push('Each machine needs a short name of its own: letters, numbers, spaces.');
        names.add(m.name);
        if (!/^[0-9a-f]{64}$/.test(m.key ?? '')) wrong.push(`${m.name}: the key is not whole.`);
        if (!['astm', 'hl7', 'file'].includes(m.way)) wrong.push(`${m.name}: the way is astm, hl7 or file.`);
        const isPort = (p) => Number.isInteger(p) && p > 0 && p < 65536;
        if (m.way === 'file' ? !m.folder : !(isPort(m.listen) || (m.connect?.host && isPort(m.connect.port)))) wrong.push(`${m.name}: ${m.way === 'file' ? 'the folder is missing.' : 'say "listen" with a number, or "connect" with host and port.'}`);
    }
    return wrong;
}

export class Link {
    #stop = [];
    #count = 0;

    constructor(machine, { address, disc, log = () => {}, fetch: call = fetch, every = {} }) {
        Object.assign(this, { machine, address: address.replace(/\/$/, ''), log, call });
        this.every = { beat: BEAT, look: 5_000, again: 3_000, most: 60_000, quiet: 30_000, ...every };
        this.folder = join(disc, machine.name.replace(/ /g, '_'));
        this.trouble = '';
        this.wait = this.every.again;
        mkdirSync(join(this.folder, 'refused'), { recursive: true, mode: 0o700 });
    }

    keep = (bytes, cut) => {
        try {
            // Time and a counter: the order of the machine stays, also within one moment.
            save(this.folder, `${String(Date.now()).padStart(14, '0')}-${String(this.#count++ % 1e6).padStart(6, '0')}.json`, JSON.stringify({ said: bytes.toString('base64'), cut }));
        } catch (e) { this.log(`${this.machine.name}: cannot write to the disc (${e.code ?? 'error'})`); throw e; }
        this.log(`${this.machine.name}: a message of ${bytes.length} bytes is saved${cut ? '. It broke off' : ''}`);
        queueMicrotask(() => this.send());
    };

    waiting = () => readdirSync(this.folder).filter((n) => n.endsWith('.json')).sort();

    start() {
        const { way, listen, connect: to } = this.machine;
        if (way === 'file') this.#repeat(this.look, this.every.look);
        else if (listen) this.#listen(listen);
        else this.#reach(to);
        this.#repeat(this.beat, this.every.beat);
        this.send();
        return this;
    }

    stop() { this.stopped = true; clearTimeout(this.later); this.#stop.forEach((f) => f()); }

    #repeat(work, ms) { void work(); const t = setInterval(work, ms); this.#stop.push(() => clearInterval(t)); }

    #talk(socket) {
        const line = this.machine.way === 'astm' ? new Frames(this.keep) : new Blocks(this.keep);
        let quiet;
        const wait = () => { clearTimeout(quiet); quiet = setTimeout(() => line.end(), this.every.quiet); };
        socket.on('data', (d) => { wait(); const back = line.take(d); if (back.length) socket.write(back); });
        socket.on('close', () => { clearTimeout(quiet); line.end(); });
        socket.on('error', () => {});
        socket.setKeepAlive(true, 60_000);
        this.#stop.push(() => socket.destroy());
    }

    #listen(port) {
        const server = createServer((s) => this.#talk(s));
        server.on('listening', () => { this.trouble = ''; this.port = server.address().port; this.log(`${this.machine.name}: listens on ${this.port}`); });
        server.on('error', () => { this.trouble = 'port'; this.log(`${this.machine.name}: place ${port} is taken`); if (!this.stopped) setTimeout(() => this.stopped || server.listen(port, this.machine.host), this.every.again).unref(); });
        server.listen(port, this.machine.host);
        this.#stop.push(() => server.close());
    }

    #reach({ host, port }) {
        const socket = connect(port, host);
        socket.on('connect', () => { this.trouble = ''; this.log(`${this.machine.name}: connected`); });
        this.#talk(socket);
        socket.on('close', () => { if (this.stopped) return; this.trouble = 'machine'; setTimeout(() => this.stopped || this.#reach({ host, port }), this.every.again).unref(); });
    }

    /** A file counts when it has stopped growing. It is put into "sent", never deleted. */
    look = () => {
        this.sizes ??= new Map();
        try {
            const folder = this.machine.folder;
            mkdirSync(join(folder, 'sent'), { recursive: true });
            for (const name of readdirSync(folder).sort()) {
                const [path, s] = [join(folder, name), statSync(join(folder, name))];
                if (!s.isFile() || name.startsWith('.')) continue;
                if (this.sizes.get(name) !== `${s.size} ${s.mtimeMs}`) { this.sizes.set(name, `${s.size} ${s.mtimeMs}`); continue; }
                this.sizes.delete(name);
                let to = join(folder, 'sent', name);
                if (existsSync(to)) to = join(folder, 'sent', `${Date.now()}-${name}`);
                if (s.size > MOST) { renameSync(path, join(this.folder, 'refused', `${Date.now()}-${name.replace(/[^\w.-]/g, '_')}`)); this.refused = true; continue; }
                if (s.size > 0) this.keep(readFileSync(path), false);
                renameSync(path, to);
            }
            if (this.trouble === 'folder') this.trouble = '';
        } catch { this.trouble = 'folder'; }
    };

    async #post(what, body) {
        const r = await this.call(`${this.address}/${what}`, { method: 'POST', redirect: 'error', headers: { authorization: `Bearer ${this.machine.key}`, 'content-type': 'application/json', accept: 'application/json' }, body, signal: AbortSignal.timeout(30_000) });
        await r.arrayBuffer();
        return r.status;
    }

    /** One after the other, the oldest first. It leaves the disc only when the server has it. */
    send = async () => {
        if (this.sending || this.stopped) return;
        this.sending = true;
        clearTimeout(this.later);
        try {
            for (let names = this.waiting(); names.length > 0 && !this.stopped; names = this.waiting()) {
                const path = join(this.folder, names[0]);
                const status = await this.#post('say', readFileSync(path));
                if (status === 200) rmSync(path, { force: true });
                // The server can never take this one. It stays here for a person, and the others go on.
                else if (status === 413 || status === 422) { renameSync(path, join(this.folder, 'refused', names[0])); this.refused = true; this.log(`${this.machine.name}: the server refused a message. It lies in "refused"`); }
                else throw new Error(`answer ${status}`);
                this.wait = this.every.again;
            }
        } catch (e) {
            this.log(`${this.machine.name}: ${this.waiting().length} wait here (${e.message.startsWith('answer') ? e.message : 'no connection'})`);
            if (!this.stopped) { this.later = setTimeout(this.send, this.wait); this.wait = Math.min(this.wait * 2, this.every.most); }
        } finally { this.sending = false; }
    };

    beat = async () => {
        try { await this.#post('beat', JSON.stringify({ queue: this.waiting().length, trouble: this.trouble || (this.refused ? 'refused' : '') })); } catch { /* The page of the laboratory says since when it is silent. */ }
    };
}

if (process.argv[1] && realpathSync(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const file = resolve(process.argv[2] ?? 'settings.json');
    let settings;
    try { settings = JSON.parse(readFileSync(file, 'utf8')); } catch { console.error(`Cannot read ${file}.`); process.exit(1); }
    const wrong = check(settings);
    if (wrong.length) { wrong.forEach((w) => console.error(w)); process.exit(1); }
    const log = (words) => console.log(`${new Date().toISOString()} ${words}`);
    const links = settings.machines.map((m) => new Link(m, { address: settings.address, disc: settings.disc ?? join(dirname(file), 'waiting'), log }).start());
    for (const s of ['SIGINT', 'SIGTERM']) process.on(s, () => { links.forEach((l) => l.stop()); process.exit(0); });
}
