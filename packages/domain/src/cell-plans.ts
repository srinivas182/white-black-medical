type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export interface Growth {
    to: number; steps: number[]; full: number; /** So many centres go into one cell. */ fits: number; now: { cells: number; centres: number }; perWeek: number;
    /** Null: nothing was measured yet, or no price is typed. */ aim: { cells: number; month: number | null; perCentre: number | null }; missing: string[]; /** Counted from so many centres. */ measured: number; income: number | null; chart: number[] | null;
    cells: { name: string; title: string; used: number; room: number; test: boolean; bill: number | null; perCentre: number | null }[];
}
export type PlanState = 'asks' | 'code' | 'old' | 'taken';
export interface CellPlan { id: string; name: string; title: string; address: string; country: string; place: string; test: boolean; person: string; by: string; on: string; mine: boolean; yes: { by: string; on: string } | null; taken: string | null; state: PlanState; until: string | null }
export const planLooks: Record<PlanState, { area: Area; words: string }> = {
    asks: { area: 'day', words: 'Somebody else has to allow it' }, code: { area: 'store', words: 'Waits for the new server' }, old: { area: 'support', words: 'The code is too old' }, taken: { area: 'centres', words: 'The new server has fetched it' },
};
export const planNext = (p: Pick<CellPlan, 'state' | 'mine' | 'until'>): string => ({
    asks: p.mine ? 'You prepared it, so another super admin allows it.' : 'Read every line, then allow it.', code: `Start the one command on the new server, until ${p.until ?? ''}.`,
    old: 'Make a new code when the server is there.', taken: 'Look at its steps. A stopped setup is started again with the same command.',
})[p.state];

const spaced = (n: number): string => String(n).replace(/\B(?=(\d{3})+$)/g, '\u00a0');
export function growthHead(g: Pick<Growth, 'to' | 'aim' | 'now'>): string {
    const more = g.aim.cells - g.now.cells;
    return `${spaced(g.to)} centres need ${g.aim.cells} ${g.aim.cells === 1 ? 'cell' : 'cells'}${more > 0 ? `, ${more} more than today` : ''}`;
}
/** At the pace of this cell. Null: nobody knows. */
export function growthYears(g: Pick<Growth, 'to' | 'now' | 'perWeek'>): string | null {
    const left = g.to - g.now.centres;
    if (left <= 0) return 'Reached';
    if (g.perWeek <= 0) return null;
    const weeks = Math.ceil(left / g.perWeek);
    return weeks < 104 ? `${weeks} weeks` : weeks > 5200 ? 'More than 100 years' : `${Math.round(weeks / 52)} years`;
}
