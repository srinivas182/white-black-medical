import type { Answer, Pack, Tap } from '@bwm/domain/desk';
import type { WardPack } from '@bwm/domain/ward-paper';
import { dropPrint, printsOf } from './box';

/** What came of a try. "gone": no internet. "sign": the server wants a person to sign in first. "closed": this is not for this person any more. */
export type Out<T> = { ok: T } | { no: 'gone' | 'sign' | 'closed'; text: string };

const cookie = (name: string): string => decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith(`${name}=`))?.slice(name.length + 1) ?? '');

async function ask<T>(path: string, body?: unknown): Promise<Out<T>> {
    const stop = new AbortController();
    const timer = setTimeout(() => stop.abort(), 15_000);
    try {
        const r = await fetch(path, { method: body ? 'POST' : 'GET', credentials: 'same-origin', cache: 'no-store', redirect: 'manual', signal: stop.signal, headers: { Accept: 'application/json', ...(body ? { 'Content-Type': 'application/json', 'X-XSRF-TOKEN': cookie('XSRF-TOKEN') } : {}) }, ...(body ? { body: JSON.stringify(body) } : {}) });
        // A way to another page: signed out, the second step, or another place to work.
        if (r.type === 'opaqueredirect' || r.status === 401 || r.status === 419) return { no: 'sign', text: 'Sign in again. Nothing is lost.' };
        const json = r.headers.get('Content-Type')?.includes('application/json') ?? false;
        if (r.status === 429 || r.status >= 500 || !json) return { no: 'gone', text: 'Our server does not answer well now. We try again.' };
        const said = (await r.json()) as T & { message?: string; errors?: Record<string, string[]> };
        if (r.status === 422) return { ok: { state: 'stopped', text: Object.values(said.errors ?? {})[0]?.[0] ?? 'Something is missing.' } as T };
        if (r.status === 409) return { no: 'sign', text: said.message ?? 'Sign in as the person who wrote this.' };
        if (!r.ok) return { no: 'closed', text: 'You may not do this any more. Ask the owner or practice manager.' };
        return { ok: said };
    } catch {
        return { no: 'gone', text: 'No internet.' };
    } finally {
        clearTimeout(timer);
    }
}

export const fetchWards = (): Promise<Out<WardPack>> => ask<WardPack>('/centre/beds/paper/pack');

/** Tells the server what was printed without network. It stays here until the server has it. */
export async function sendPrints(person: string): Promise<void> {
    for (const { person: person_id, ...p } of await printsOf(person)) {
        const got = await ask<{ state: string }>('/centre/beds/paper/printed', { ...p, person_id, way: 'kept' });
        if (!('ok' in got)) return;
        await dropPrint(p.key);
    }
}

export const fetchPack = (): Promise<Out<Pack>> => ask<Pack>('/centre/desk/pack');

export function sendTap(person: string, t: Tap, choice?: { same?: string; not_same?: string[] }): Promise<Out<Answer>> {
    const { seq: _seq, ...rest } = t;
    const who = 'who' in t && t.who ? { who: { ...t.who, file: t.who.file.trim() || null, phone: t.who.phone.trim() || null } } : {};
    // An empty box is nothing, not an empty word.
    const plain = Object.fromEntries(Object.entries({ ...rest, ...who }).filter(([, v]) => v !== '' && v !== null));
    return ask<Answer>('/centre/desk/taps', { ...plain, person_id: person, ...choice });
}

export const sendByHand = (person: string, t: Tap, why: string): Promise<Out<Answer>> => ask<Answer>('/centre/desk/by-hand', { person_id: person, key: t.key, kind: t.kind, at: t.at, why });

export const sendLost = async (person: string, key: string): Promise<boolean> => 'ok' in (await ask<Answer>('/centre/desk/by-hand', { person_id: person, key, kind: 'lost', at: new Date().toISOString(), why: 'The code of this computer was lost. Written down from paper.' }));
