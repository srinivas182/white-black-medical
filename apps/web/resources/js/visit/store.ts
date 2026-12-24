import { useSyncExternalStore } from 'react';
import { firstVisits } from './sample';
import type { Result, Visit } from './visit';

/** One shared test day in the browser: what the patient books, reception sees. Nothing leaves the device. */
const key = 'bwm-test-day';
const listeners = new Set<() => void>();
let memory: Visit[] = read();

function read(): Visit[] {
    try {
        const saved = localStorage.getItem(key);
        return saved ? (JSON.parse(saved) as Visit[]) : firstVisits;
    } catch {
        return firstVisits;
    }
}

function write(visits: Visit[]): void {
    memory = visits;
    try {
        localStorage.setItem(key, JSON.stringify(visits));
    } catch {
        // Storage can be blocked; the test day then lives until the page closes.
    }
    listeners.forEach((l) => l());
}

window.addEventListener('storage', (e) => {
    if (e.key !== key) return;
    memory = read();
    listeners.forEach((l) => l());
});

export function useVisits(): Visit[] {
    return useSyncExternalStore((l) => {
        listeners.add(l);
        return () => listeners.delete(l);
    }, () => memory);
}

/** Runs one step on the newest list and keeps the list only when the step was allowed. */
export function step(action: (visits: Visit[]) => Result): Result {
    const result = action(memory);
    if (result.ok) write(result.visits);
    return result;
}

export const startAgain = (): void => write(firstVisits);
