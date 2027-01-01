import type { Message } from './ui';
import { ask } from './ask';

/** Fingerprint, face or the lock of the device. The server speaks base64url, the browser wants bytes. */
const bytes = (text: string): Uint8Array<ArrayBuffer> => Uint8Array.from(atob(text.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));
const text = (raw: ArrayBuffer | null): string | null => (raw ? btoa(String.fromCharCode(...new Uint8Array(raw))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '') : null);

interface Known { id: string; type: 'public-key'; transports?: AuthenticatorTransport[] }
interface Sent { challenge: string; user?: { id: string; name: string; displayName: string }; excludeCredentials?: Known[]; allowCredentials?: Known[] }
const known = (list?: Known[]) => list?.map((k) => ({ ...k, id: bytes(k.id) }));

export const canPasskey = (): boolean => typeof window !== 'undefined' && window.isSecureContext && 'PublicKeyCredential' in window;

const stopped = (e: unknown): Message => (e instanceof DOMException && e.name === 'InvalidStateError'
    ? { kind: 'stopped', title: 'This device is ready already', text: 'Your fingerprint or face works here. There is nothing to add.' }
    : { kind: 'stopped', title: 'Nothing was changed', text: 'The fingerprint or face was not read. Try again, or use your password or a code.' });

type Done = { answer: string } | { message: Message };

/** Makes a new key on this device. */
export async function makeKey(path: string): Promise<Done> {
    const sent = await ask<Sent>('POST', path);
    if (!sent.ok) return { message: sent.message };
    try {
        const o = sent.data;
        const made = await navigator.credentials.create({ publicKey: { ...o, challenge: bytes(o.challenge), user: { ...o.user!, id: bytes(o.user!.id) }, excludeCredentials: known(o.excludeCredentials) } as unknown as PublicKeyCredentialCreationOptions }) as PublicKeyCredential;
        const r = made.response as AuthenticatorAttestationResponse;
        return { answer: JSON.stringify({ id: made.id, rawId: text(made.rawId), type: made.type, response: { clientDataJSON: text(r.clientDataJSON), attestationObject: text(r.attestationObject), transports: r.getTransports?.() ?? [] } }) };
    } catch (e) { return { message: stopped(e) }; }
}

/** Asks for a key that is there. */
export async function showKey(path: string): Promise<Done> {
    const sent = await ask<Sent>('POST', path);
    if (!sent.ok) return { message: sent.message };
    try {
        const o = sent.data;
        const found = await navigator.credentials.get({ publicKey: { ...o, challenge: bytes(o.challenge), allowCredentials: known(o.allowCredentials) } as unknown as PublicKeyCredentialRequestOptions }) as PublicKeyCredential;
        const r = found.response as AuthenticatorAssertionResponse;
        return { answer: JSON.stringify({ id: found.id, rawId: text(found.rawId), type: found.type, response: { clientDataJSON: text(r.clientDataJSON), authenticatorData: text(r.authenticatorData), signature: text(r.signature), userHandle: text(r.userHandle) } }) };
    } catch (e) { return { message: stopped(e) }; }
}
