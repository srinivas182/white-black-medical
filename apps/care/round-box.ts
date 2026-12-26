import type { RoundAnswer, RoundPack } from '@bwm/domain/people-care';
import { packIsOver } from '@bwm/domain/people-care';
import { AESEncryptionKey, AESSealedData, aesDecryptAsync, aesEncryptAsync } from 'expo-crypto';
import { File, Paths } from 'expo-file-system';
import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';

/**
 * What this phone keeps for a home without internet. Locked with a key that lies in the safe of the phone and never leaves it.
 * The file alone, copied from the phone, says nothing. The browser preview has no safe: there it is only for tests.
 */
export type Kept = RoundAnswer & { key: string; at: string; centre: string; /** Who tapped it. */ by: string; /** Why the server did not take it. */ no: string | null };
export interface Box { pack: RoundPack | null; waiting: Kept[] }

const web = Platform.OS === 'web';
const empty: Box = { pack: null, waiting: [] };
const file = () => new File(Paths.document, 'bwm-round.lock');
const safe = {
    read: async () => (web ? localStorage.getItem('bwm-round-key') : SecureStore.getItemAsync('round-key')),
    write: async (k: string) => { if (web) localStorage.setItem('bwm-round-key', k); else await SecureStore.setItemAsync('round-key', k, { keychainAccessible: SecureStore.WHEN_UNLOCKED_THIS_DEVICE_ONLY }); },
};

async function key(): Promise<AESEncryptionKey> {
    const saved = await safe.read();
    if (saved) return AESEncryptionKey.import(saved, 'base64');
    const fresh = await AESEncryptionKey.generate();
    await safe.write(await fresh.encoded('base64'));
    return fresh;
}

/** One after the other: a slow write must not put an old list over a new one. */
let line: Promise<unknown> = Promise.resolve();
const inLine = <T>(work: () => Promise<T>): Promise<T> => { const next = line.then(work, work); line = next.catch(() => undefined); return next; };

async function open(): Promise<Box> {
    try {
        const locked = web ? localStorage.getItem('bwm-round') : file().exists ? file().textSync() : null;
        if (!locked) return empty;
        const plain = await aesDecryptAsync(AESSealedData.fromCombined(locked), await key());
        const box = JSON.parse(new TextDecoder().decode(plain as Uint8Array)) as Box;
        // The day is over: the list goes, what waits stays.
        return box.pack && packIsOver(box.pack, new Date()) ? { ...box, pack: null } : box;
    } catch { return empty; }
}

async function shut(box: Box): Promise<boolean> {
    try {
        if (!box.pack && !box.waiting.length) { if (web) localStorage.removeItem('bwm-round'); else if (file().exists) file().delete(); return true; }
        const locked = await (await aesEncryptAsync(new TextEncoder().encode(JSON.stringify(box)), await key())).combined('base64');
        if (web) localStorage.setItem('bwm-round', locked); else file().write(locked);
        return true;
    } catch { return false; }
}

export const readBox = (): Promise<Box> => inLine(open);
/** False: the phone is full or does not let us. Then nothing may be shown as kept. */
export const writeBox = (box: Box): Promise<boolean> => inLine(() => shut(box));
/** Signed out: names and addresses go. What was not sent yet stays locked, for the same person only. */
export const forgetList = (): Promise<boolean> => inLine(async () => shut({ ...(await open()), pack: null }));
