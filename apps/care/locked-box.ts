import { AESEncryptionKey, AESSealedData, aesDecryptAsync, aesEncryptAsync } from 'expo-crypto';
import { File, Paths } from 'expo-file-system';
import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';

/**
 * What this phone keeps for work without internet. Locked with a key that lies in the safe of the phone and never leaves it.
 * The file alone, copied from the phone, says nothing. The browser preview has no safe: there it is only for tests.
 */
const web = Platform.OS === 'web';

/** name: of the file. empty: when nothing is kept. isEmpty: then the file goes. */
export function lockedBox<Box>(name: string, empty: Box, isEmpty: (box: Box) => boolean) {
    const file = () => new File(Paths.document, `bwm-${name}.lock`);
    const safe = {
        read: async () => (web ? localStorage.getItem(`bwm-${name}-key`) : SecureStore.getItemAsync(`${name}-key`)),
        write: async (k: string) => { if (web) localStorage.setItem(`bwm-${name}-key`, k); else await SecureStore.setItemAsync(`${name}-key`, k, { keychainAccessible: SecureStore.WHEN_UNLOCKED_THIS_DEVICE_ONLY }); },
    };
    const key = async (): Promise<AESEncryptionKey> => {
        const saved = await safe.read();
        if (saved) return AESEncryptionKey.import(saved, 'base64');
        const fresh = await AESEncryptionKey.generate();
        await safe.write(await fresh.encoded('base64'));
        return fresh;
    };
    /** One after the other: a slow write must not put an old list over a new one. */
    let line: Promise<unknown> = Promise.resolve();
    const inLine = <T>(work: () => Promise<T>): Promise<T> => { const next = line.then(work, work); line = next.catch(() => undefined); return next; };
    const open = async (): Promise<Box> => {
        try {
            const locked = web ? localStorage.getItem(`bwm-${name}`) : file().exists ? file().textSync() : null;
            if (!locked) return empty;
            const plain = await aesDecryptAsync(AESSealedData.fromCombined(locked), await key());
            return JSON.parse(new TextDecoder().decode(plain as Uint8Array)) as Box;
        } catch { return empty; }
    };
    const shut = async (box: Box): Promise<boolean> => {
        try {
            if (isEmpty(box)) { if (web) localStorage.removeItem(`bwm-${name}`); else if (file().exists) file().delete(); return true; }
            const locked = await (await aesEncryptAsync(new TextEncoder().encode(JSON.stringify(box)), await key())).combined('base64');
            if (web) localStorage.setItem(`bwm-${name}`, locked); else file().write(locked);
            return true;
        } catch { return false; }
    };
    return {
        read: (): Promise<Box> => inLine(open),
        /** False: the phone is full or does not let us. Then nothing may be shown as kept. */
        write: (box: Box): Promise<boolean> => inLine(() => shut(box)),
        change: (how: (box: Box) => Box): Promise<boolean> => inLine(async () => shut(how(await open()))),
    };
}
