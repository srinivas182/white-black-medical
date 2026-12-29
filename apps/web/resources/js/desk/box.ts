import type { Pack } from '@bwm/domain/desk';
import type { WardPack, WardPrinted } from '@bwm/domain/ward-paper';
import { makeSafe, seal, type Safe, type Sealed } from './lock';

/** What lies in the browser. Names of staff and centre are readable, so somebody can choose. All about patients is locked. */
export interface Owner { id: string; name: string; centre: string; tag: string; safe: Safe; made: string; /** Clock of the server minus this one, in milliseconds. */ skew: number; seq: number; tries: number; wait: number; /** False: only the lists of the wards lie here. */ desk?: boolean; /** The lists of the wards lie here. */ ward?: boolean }
export const usesDesk = (o: Owner): boolean => o.desk !== false;
interface KeptPack { person: string; until: string; at: string; sealed: Sealed }
export interface KeptTap { key: string; person: string; seq: number; /** Needs a person. */ stuck: boolean; sent: boolean; sealed: Sealed }

const letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
let open: Promise<IDBDatabase> | null = null;

function db(): Promise<IDBDatabase> {
    open ??= new Promise((yes, no) => {
        const ask = indexedDB.open('bwm-desk', 2);
        ask.onupgradeneeded = (e) => {
            // A computer that was ready before keeps what waits there.
            if (e.oldVersion < 1) { ask.result.createObjectStore('owners', { keyPath: 'id' }); ask.result.createObjectStore('packs', { keyPath: 'person' }); ask.result.createObjectStore('taps', { keyPath: 'key' }).createIndex('person', 'person'); }
            ask.result.createObjectStore('sheets', { keyPath: 'person' }); ask.result.createObjectStore('prints', { keyPath: 'key' });
        };
        ask.onsuccess = () => { ask.result.onversionchange = () => { ask.result.close(); open = null; }; yes(ask.result); };
        ask.onerror = () => { open = null; no(ask.error ?? new Error('No room in this browser.')); };
    });
    return open;
}

async function work<T>(stores: string[], mode: IDBTransactionMode, run: (get: (name: string) => IDBObjectStore) => IDBRequest<T> | void): Promise<T | undefined> {
    const base = await db();
    return new Promise((yes, no) => {
        // Strict: it is on the disk before we say "written down".
        const step = base.transaction(stores, mode, { durability: 'strict' });
        const ask = run((name) => step.objectStore(name));
        step.oncomplete = () => yes(ask ? ask.result : undefined);
        step.onerror = step.onabort = () => no(step.error ?? new Error('This could not be kept.'));
    });
}

export const owners = async (): Promise<Owner[]> => (await work<Owner[]>(['owners'], 'readonly', (s) => s('owners').getAll())) ?? [];
export const owner = async (id: string): Promise<Owner | undefined> => work<Owner | undefined>(['owners'], 'readonly', (s) => s('owners').get(id) as IDBRequest<Owner | undefined>);
export const packOf = async (person: string): Promise<KeptPack | undefined> => work<KeptPack | undefined>(['packs'], 'readonly', (s) => s('packs').get(person) as IDBRequest<KeptPack | undefined>);
export const tapsOf = async (person: string): Promise<KeptTap[]> => ((await work<KeptTap[]>(['taps'], 'readonly', (s) => s('taps').index('person').getAll(person))) ?? []).sort((a, b) => a.seq - b.seq);
export const saveOwner = (o: Owner) => work(['owners'], 'readwrite', (s) => { s('owners').put(o); });
export const saveTap = (t: KeptTap) => work(['taps'], 'readwrite', (s) => { s('taps').put(t); });
export const dropTaps = (keys: string[]) => work(['taps'], 'readwrite', (s) => { keys.forEach((k) => s('taps').delete(k)); });

/** What still has to go to the server. */
export const waitingOf = async (person: string): Promise<number> => (await tapsOf(person)).filter((t) => !t.sent).length;

async function makeOwner(who: { id: string; name: string }, centre: string, now: string, code: string, use: 'desk' | 'ward'): Promise<Owner> {
    // Asks the browser not to throw it away when the disk is full.
    await navigator.storage?.persist?.().catch(() => false);
    const pick = () => letters[crypto.getRandomValues(new Uint8Array(1))[0]! % letters.length];
    const o: Owner = { id: who.id, name: who.name, centre, tag: `${pick()}${pick()}`, safe: await makeSafe(code), made: now, skew: 0, seq: 0, tries: 0, wait: 0, desk: use === 'desk', ward: use === 'ward' };
    await saveOwner(o);
    return o;
}

export async function makeReady(pack: Pack, code: string): Promise<Owner> {
    const o = await makeOwner(pack.person, pack.centre.name, pack.now, code, 'desk');
    await keepPack(pack);
    return o;
}

/** One person has one code on a computer, for the desk and for the wards. Null: this person has a code here already, so none was made. */
export async function makeWardReady(pack: WardPack, code: string | null): Promise<Owner> {
    const old = await owner(pack.person.id);
    const o = old ? { ...old, desk: usesDesk(old), ward: true } : await makeOwner(pack.person, pack.centre.name, pack.now, code ?? '', 'ward');
    await saveOwner(o);
    await keepSheets(pack);
    return o;
}

export async function deskToo(pack: Pack): Promise<Owner> {
    const o = { ...(await owner(pack.person.id))!, desk: true };
    await saveOwner(o);
    await keepPack(pack);
    return o;
}

export async function keepSheets(pack: WardPack): Promise<void> {
    const o = await owner(pack.person.id);
    if (!o?.ward) return;
    const sealed = await seal(o.safe, pack);
    const skew = Date.parse(pack.now) - Date.now();
    await work(['owners', 'sheets'], 'readwrite', (s) => {
        const ask = s('owners').get(o.id) as IDBRequest<Owner | undefined>;
        ask.onsuccess = () => { if (ask.result) s('owners').put({ ...ask.result, name: pack.person.name, centre: pack.centre.name, skew }); };
        s('sheets').put({ person: o.id, until: pack.until, at: pack.now, sealed } satisfies KeptPack);
    });
}
export const sheetsOf = async (person: string): Promise<KeptPack | undefined> => work<KeptPack | undefined>(['sheets'], 'readonly', (s) => s('sheets').get(person) as IDBRequest<KeptPack | undefined>);

/** The lists of the wards go from this computer. The desk of this person stays, when there is one. */
export async function wardOff(person: string): Promise<void> {
    const o = await owner(person);
    if (o && !usesDesk(o)) { await forget(person); return; }
    await work(['owners', 'sheets'], 'readwrite', (s) => { s('sheets').delete(person); if (o) s('owners').put({ ...o, ward: false }); });
}

/** Which ward, how many names and when. No name of a patient, so it is not locked. The server writes it down later. */
export const savePrint = (p: WardPrinted & { person: string }) => work(['prints'], 'readwrite', (s) => { s('prints').put(p); });
export const printsOf = async (person?: string): Promise<(WardPrinted & { person: string })[]> => ((await work<(WardPrinted & { person: string })[]>(['prints'], 'readonly', (s) => s('prints').getAll())) ?? []).filter((p) => !person || p.person === person);
export const dropPrint = (key: string) => work(['prints'], 'readwrite', (s) => { s('prints').delete(key); });

export async function keepPack(pack: Pack): Promise<void> {
    const o = await owner(pack.person.id);
    if (!o) return;
    const sealed = await seal(o.safe, pack);
    const skew = Date.parse(pack.now) - Date.now();
    await work(['owners', 'packs'], 'readwrite', (s) => {
        const ask = s('owners').get(o.id) as IDBRequest<Owner | undefined>;
        // Read again in the same step: another window may have counted on.
        ask.onsuccess = () => { if (ask.result) s('owners').put({ ...ask.result, name: pack.person.name, centre: pack.centre.name, skew }); };
        s('packs').put({ person: o.id, until: pack.until, at: pack.now, sealed } satisfies KeptPack);
    });
}

/** The next number on this computer, also with two windows open. */
export async function nextSeq(person: string): Promise<number> {
    let n = 0;
    await work(['owners'], 'readwrite', (s) => {
        const ask = s('owners').get(person) as IDBRequest<Owner | undefined>;
        ask.onsuccess = () => { if (ask.result) { n = ask.result.seq + 1; s('owners').put({ ...ask.result, seq: n }); } };
    });
    return n;
}

/** The list of the day goes when the day is over. What waits stays until it is sent. */
export async function tidy(): Promise<void> {
    for (const o of await owners()) {
        const pack = await packOf(o.id);
        if (pack && Date.now() + o.skew > Date.parse(pack.until)) await work(['packs'], 'readwrite', (s) => { s('packs').delete(o.id); });
        const sheets = await sheetsOf(o.id);
        if (sheets && Date.now() + o.skew > Date.parse(sheets.until)) await work(['sheets'], 'readwrite', (s) => { s('sheets').delete(o.id); });
    }
}

/** At sign-out, or when somebody takes it off this computer. Something that waits is never thrown away. */
export async function forget(person?: string): Promise<number> {
    let left = 0;
    for (const o of await owners()) {
        if (person && o.id !== person) continue;
        const waits = await waitingOf(o.id);
        left += waits;
        const keys = waits ? [] : (await tapsOf(o.id)).map((t) => t.key);
        await work(['owners', 'packs', 'taps', 'sheets'], 'readwrite', (s) => { s('packs').delete(o.id); s('sheets').delete(o.id); if (!waits) { s('owners').delete(o.id); keys.forEach((k) => s('taps').delete(k)); } });
    }
    return left;
}

/** The code is lost, so nobody can open it any more. The server writes down that it was there. */
export async function throwAway(person: string, tell: (key: string) => Promise<boolean>): Promise<boolean> {
    for (const t of (await tapsOf(person)).filter((x) => !x.sent)) { if (!(await tell(t.key))) return false; await dropTaps([t.key]); }
    await forget(person);
    return true;
}
