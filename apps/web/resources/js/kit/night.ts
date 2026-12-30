import { useLayoutEffect, useSyncExternalStore } from 'react';

/** The dark page for the night, chosen by a person, kept in this browser only. It never turns on by itself: a ward can be bright at night, and dark by day. */
const key = 'bwm-night';
const listeners = new Set<() => void>();
let on: boolean | null = null;
const read = (): boolean => { if (on === null) try { on = localStorage.getItem(key) === '1'; } catch { on = false; } return on; };
export const useNight = (): boolean => useSyncExternalStore((l) => { listeners.add(l); return () => listeners.delete(l); }, read, () => false);
export function setNight(x: boolean): void {
    on = x;
    try { localStorage.setItem(key, x ? '1' : '0'); } catch { /* storage is blocked: the choice lasts for this page */ }
    listeners.forEach((l) => l());
}

/** Only pages that were looked at in the dark become dark. The colours stand in css/app.css and kit/theme.ts. Paper stays white. */
export function useNightPage(here: boolean): void {
    const dark = useNight() && here;
    useLayoutEffect(() => {
        if (!dark) return;
        document.documentElement.dataset.look = 'night';
        return () => { delete document.documentElement.dataset.look; };
    }, [dark]);
}
