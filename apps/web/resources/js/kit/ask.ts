import type { Message } from './ui';

const token = (): string => decodeURIComponent(/XSRF-TOKEN=([^;]+)/.exec(document.cookie)?.[1] ?? '');

export type Answer<T> = { ok: true; data: T } | { ok: false; message: Message; errors: Record<string, string>; gone: boolean };
const failed: Message = { kind: 'failed', title: 'No connection', text: 'Look at your internet. Nothing is lost, try it again.' };

/** Asks our own server without leaving the page. For pages with a call: a new page would cut the line. */
export async function ask<T>(method: 'GET' | 'POST' | 'PUT' | 'DELETE', path: string, body?: Record<string, unknown> | FormData): Promise<Answer<T>> {
    try {
        const form = body instanceof FormData;
        const answer = await fetch(path, { method, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': token(), ...(body && !form ? { 'Content-Type': 'application/json' } : {}) }, body: form ? body : body && JSON.stringify(body) });
        const data = answer.status === 204 ? null : await answer.json().catch(() => null);
        if (answer.ok) return { ok: true, data: data as T };
        const errors = Object.fromEntries(Object.entries((data?.errors ?? {}) as Record<string, string[]>).map(([k, v]) => [k, v[0] ?? '']));
        const signedOut = answer.status === 401 || answer.status === 419;
        const message: Message = typeof data?.message === 'object' && data.message ? data.message
            : signedOut ? { kind: 'stopped', title: 'Sign in again', text: 'Open another tab, sign in there, and go on here.' }
                : answer.status === 422 ? { kind: 'stopped', title: 'Check one thing', text: Object.values(errors)[0] ?? 'Something is missing.' }
                    : answer.status === 429 ? { kind: 'stopped', title: 'A moment, please', text: 'That was very fast. Wait a few seconds.' }
                        : { ...failed, title: 'That did not work' };
        return { ok: false, message, errors, gone: answer.status === 404 || answer.status === 403 };
    } catch {
        return { ok: false, message: failed, errors: {}, gone: false };
    }
}
