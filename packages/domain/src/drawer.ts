export const drawerStates = { open: 'Open', counted: 'Needs a reason', waiting: 'Waiting for a yes', agreed: 'Finished' } as const;
export type DrawerState = keyof typeof drawerStates;

/** Adds up a count while somebody types. Null: one of the numbers is not a whole number. The server adds up again. */
export function countTotal(pieces: Record<string, string>): number | null {
    let sum = 0;
    for (const [cents, typed] of Object.entries(pieces)) {
        const text = typed.trim();
        if (text === '') continue;
        if (!/^\d{1,4}$/.test(text)) return null;
        sum += Number(cents) * Number(text);
    }
    return sum;
}

/** What is sent: only the notes and coins that are there. */
export const piecesOf = (typed: Record<string, string>): Record<string, number> => Object.fromEntries(Object.entries(typed).filter(([, n]) => Number(n) > 0).map(([c, n]) => [c, Number(n)]));
