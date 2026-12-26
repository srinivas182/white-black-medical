import { describe, expect, it } from 'vitest';
import { ApiError, createApi } from './index';

const server = (status: number, body: unknown, seen: { url?: string; init?: RequestInit } = {}) =>
    createApi({ address: 'https://x', token: () => 'secret', send: (async (url: string, init: RequestInit) => { Object.assign(seen, { url, init }); return new Response(body === null ? null : JSON.stringify(body), { status }); }) as typeof fetch });
const error = async (work: Promise<unknown>): Promise<ApiError> => work.then(() => { throw new Error('should fail'); }, (e: unknown) => e as ApiError);

describe('api', () => {
    it('sends the token and reads the answer', async () => {
        const seen: { url?: string; init?: RequestInit } = {};
        expect(await server(200, { people: [] }, seen).people()).toEqual({ people: [] });
        expect(seen.url).toBe('https://x/api/v1/me/people');
        expect(seen.init?.headers).toMatchObject({ Authorization: 'Bearer secret' });
    });

    it('puts each problem in words', async () => {
        expect((await error(server(422, { errors: { phone: ['Type your phone number.'] } }).sendCode(''))).fields).toEqual({ phone: 'Type your phone number.' });
        expect((await error(server(401, { message: 'Unauthenticated.' }).people())).signedOut).toBe(true);
        expect((await error(server(403, { code: 'second_step', message: { kind: 'stopped', title: 'One more step', text: '' } }).home('1'))).needsSecondStep).toBe(true);
        expect((await error(server(409, { message: { kind: 'stopped', title: 'Not done yet', text: 'Twice' } }).people())).shown.text).toBe('Twice');
        expect((await error(server(500, { message: 'Server Error' }).people())).shown).toMatchObject({ kind: 'failed', title: 'Something went wrong on our side' });
    });

    it('says so when there is no connection or no answer in time', async () => {
        const off = createApi({ address: 'https://x', token: () => null, send: (() => Promise.reject(new TypeError('offline'))) as typeof fetch });
        expect((await error(off.people())).shown.title).toBe('No connection');
        const slow = createApi({ address: 'https://x', token: () => null, patience: 5, send: ((_: string, init: RequestInit) => new Promise((_ok, no) => init.signal?.addEventListener('abort', () => no(new Error('stopped'))))) as typeof fetch });
        expect((await error(slow.people())).shown.title).toBe('No connection');
    });

    it('says which app it is, and hears when it is too old', async () => {
        const seen: { init?: RequestInit } = {};
        let store = '';
        const old = createApi({ address: 'https://x', token: () => null, app: 'patient/1.0.0', onOld: (s) => { store = s.ios; }, send: (async (_: string, init: RequestInit) => { seen.init = init; return new Response(JSON.stringify({ code: 'update', store: { ios: 'https://apps.apple.com/a', android: '' }, message: { kind: 'stopped', title: 'This app is too old', text: '' } }), { status: 426 }); }) as typeof fetch });
        expect((await error(old.people())).tooOld).toBe(true);
        expect(store).toBe('https://apps.apple.com/a');
        expect(seen.init?.headers).toMatchObject({ 'X-App': 'patient/1.0.0' });
    });

    it('accepts an empty answer', async () => {
        expect(await server(204, null).signOut()).toBeUndefined();
    });
});
