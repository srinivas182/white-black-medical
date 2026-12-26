import { File, Paths } from 'expo-file-system';
import { Platform } from 'react-native';

/**
 * What the phone keeps for a home without internet: the list of who helps, and taps that wait.
 * Only in the own space of this app, never in a backup of the phone. The preview in a browser uses the browser.
 */
const web = Platform.OS === 'web';
const file = (name: string) => new File(Paths.document, `bwm-${name}.json`);

export function read<T>(name: string): T | null {
    try {
        const text = web ? localStorage.getItem(`bwm-${name}`) : file(name).exists ? file(name).textSync() : null;
        return text ? (JSON.parse(text) as T) : null;
    } catch { return null; }
}

/** False: the phone is full or does not let us. Then a step may not be shown as kept. */
export function write(name: string, value: unknown): boolean {
    try {
        const text = JSON.stringify(value);
        if (web) localStorage.setItem(`bwm-${name}`, text); else file(name).write(text);
        return true;
    } catch { return false; }
}

export function forget(name: string): void {
    try { if (web) localStorage.removeItem(`bwm-${name}`); else if (file(name).exists) file(name).delete(); } catch { /* Nothing is there. */ }
}
