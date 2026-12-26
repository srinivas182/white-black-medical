import { deskRules } from '@bwm/domain/desk';

/**
 * Locks what lies on the computer. Every page can put something in, because that needs only the open half of the key.
 * To read it, somebody types the own code: it opens the other half. The code itself is never kept.
 */
export interface Sealed { key: ArrayBuffer; iv: Uint8Array<ArrayBuffer>; data: ArrayBuffer }
export interface Safe { open: JsonWebKey; salt: Uint8Array<ArrayBuffer>; iv: Uint8Array<ArrayBuffer>; closed: ArrayBuffer; rounds: number }

const pair = { name: 'RSA-OAEP', hash: 'SHA-256' } as const;
const some = (n: number): Uint8Array<ArrayBuffer> => crypto.getRandomValues(new Uint8Array(n));

async function fromCode(code: string, salt: Uint8Array<ArrayBuffer>, rounds: number, use: 'encrypt' | 'decrypt'): Promise<CryptoKey> {
    const raw = await crypto.subtle.importKey('raw', new TextEncoder().encode(code.normalize('NFKC')), 'PBKDF2', false, ['deriveKey']);
    return crypto.subtle.deriveKey({ name: 'PBKDF2', hash: 'SHA-256', salt, iterations: rounds }, raw, { name: 'AES-GCM', length: 256 }, false, [use]);
}

export async function makeSafe(code: string, rounds: number = deskRules.rounds): Promise<Safe> {
    const keys = await crypto.subtle.generateKey({ ...pair, modulusLength: 3072, publicExponent: new Uint8Array([1, 0, 1]) }, true, ['wrapKey', 'unwrapKey']);
    const [salt, iv] = [some(16), some(12)];
    const inner = await crypto.subtle.exportKey('pkcs8', keys.privateKey);
    return { open: await crypto.subtle.exportKey('jwk', keys.publicKey), salt, iv, rounds, closed: await crypto.subtle.encrypt({ name: 'AES-GCM', iv }, await fromCode(code, salt, rounds, 'encrypt'), inner) };
}

/** Null: the code is wrong. The key that comes out cannot be taken out of the browser. */
export async function openSafe(safe: Safe, code: string): Promise<CryptoKey | null> {
    try {
        const inner = await crypto.subtle.decrypt({ name: 'AES-GCM', iv: safe.iv }, await fromCode(code, safe.salt, safe.rounds, 'decrypt'), safe.closed);
        return await crypto.subtle.importKey('pkcs8', inner, pair, false, ['unwrapKey']);
    } catch {
        return null;
    }
}

export async function seal(safe: Safe, what: unknown): Promise<Sealed> {
    const out = await crypto.subtle.importKey('jwk', safe.open, pair, false, ['wrapKey']);
    const once = await crypto.subtle.generateKey({ name: 'AES-GCM', length: 256 }, true, ['encrypt']);
    const iv = some(12);
    return { iv, key: await crypto.subtle.wrapKey('raw', once, out, pair), data: await crypto.subtle.encrypt({ name: 'AES-GCM', iv }, once, new TextEncoder().encode(JSON.stringify(what))) };
}

export async function unseal<T>(key: CryptoKey, s: Sealed): Promise<T> {
    const once = await crypto.subtle.unwrapKey('raw', s.key, key, pair, { name: 'AES-GCM' }, false, ['decrypt']);
    return JSON.parse(new TextDecoder().decode(await crypto.subtle.decrypt({ name: 'AES-GCM', iv: s.iv }, once, s.data))) as T;
}
