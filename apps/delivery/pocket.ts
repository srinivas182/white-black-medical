import { Directory, File, Paths } from 'expo-file-system';
import { Platform } from 'react-native';

/**
 * What the phone keeps for a road without internet: the day of the driver, and steps that wait.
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

/** A photo lies in a place that the phone empties. Here it stays until it is sent. */
export async function keepPhoto(uri: string, key: string): Promise<string> {
    if (web) {
        const blob = await (await fetch(uri)).blob();
        return new Promise((done, failed) => { const r = new FileReader(); r.onload = () => done(String(r.result)); r.onerror = () => failed(r.error); r.readAsDataURL(blob); });
    }
    const home = new Directory(Paths.document, 'photos');
    if (!home.exists) home.create();
    const to = new File(home, `${key}.jpg`);
    await new File(uri).copy(to);
    return to.uri;
}
export function dropPhoto(uri: string): void {
    if (!web) try { new File(uri).delete(); } catch { /* It is gone already. */ }
}
