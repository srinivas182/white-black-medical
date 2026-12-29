import type { BedState } from './wards.ts';

export interface Mark { id: string; name: string }
export interface LiveBed {
    id: string; name: string; ward: string; wardId: string; state: BedState | 'taken'; marks: string[];
    /** Waits for somebody on a planned day. */ held: { day: string; /** From now on, not only on that day. */ counts: boolean; mine: boolean } | null;
    /** Who lies there may go, or goes most likely on this day. */ soon: { ready: boolean; day: string | null } | null; /** Somebody cleans it now. */ cleaner: boolean;
}
export interface LiveBoard { at: string; marks: Mark[]; beds: Record<string, LiveBed>; /** Null: not for this person. */ soon: number | null; aim: number | null; charts: { labels: string[]; clean: number[]; waited: number[] | null } }
export interface StayFind { marks: Mark[]; wishes: string[]; ward: string | null; likely: string | null; today: string; beds: LiveBed[]; can: { wish: boolean; likely: boolean } }
export interface PlanBed { marks: Mark[]; wishes: string[]; ward: string | null; beds: LiveBed[]; hold: { place: string; atOnce: boolean } | null; can: { wish: boolean; hold: boolean } }
export interface CleanRow { id: string; name: string; ward: string; minutes: number; first: boolean; words: string; late: boolean; /** Somebody comes for it today. */ today: boolean; by: string | null; mine: boolean; began: number | null }
export interface CleanPage {
    at: string; rows: CleanRow[]; aim: number | null; /** People who wait for a bed. */ waits: number; done: { all: number; mine: number; middle: number | null };
    labels: string[]; chart: number[]; can: { first: boolean; aim: boolean; setup: boolean };
}

/** fits: free, and with everything. free: can be used, but something is missing. soon: not yet. */
export type Fit = 'fits' | 'free' | 'soon';

/** Short, for a small tile: 29 Dec. */
export const dayOf = (iso: string): string => new Date(`${iso}T00:00:00Z`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', timeZone: 'UTC' });

/** What stands against this bed for this person, in words. Nobody is sent away by it: a person decides. */
export function bedLooks(b: LiveBed, marks: Mark[], wishes: string[], ward: string | null): { fit: Fit; why: string[] } {
    const why = marks.filter((m) => wishes.includes(m.id) && !b.marks.includes(m.id)).map((m) => `No ${m.name.charAt(0).toLowerCase()}${m.name.slice(1)}`);
    if (ward !== null && b.wardId !== ward) why.push('Another ward than asked for');
    if (b.held && !b.held.mine) why.push(b.held.counts ? `Held for ${dayOf(b.held.day)}` : `Free until ${dayOf(b.held.day)}, then held`);
    if (b.state === 'open') return { fit: why.length ? 'free' : 'fits', why };
    if (b.state === 'cleaning') why.unshift(b.cleaner ? 'Somebody cleans it now' : 'Has to be cleaned');
    else if (b.soon) why.unshift(b.soon.ready ? 'Who lies there may go' : `Free most likely on ${dayOf(b.soon.day!)}`);
    return { fit: 'soon', why };
}

/** Best first: what fits, then with the least against it. The order of the wards stays. */
export function sortBeds(beds: LiveBed[], marks: Mark[], wishes: string[], ward: string | null): { bed: LiveBed; fit: Fit; why: string[] }[] {
    const rank = { fits: 0, free: 1, soon: 2 };
    return beds.map((bed, i) => ({ bed, i, ...bedLooks(bed, marks, wishes, ward) })).sort((a, b) => rank[a.fit] - rank[b.fit] || a.why.length - b.why.length || a.i - b.i).map(({ bed, fit, why }) => ({ bed, fit, why }));
}

/** 95 is "1 h 35 min". */
export const shortTime = (minutes: number): string => (minutes < 60 ? `${minutes} min` : `${Math.floor(minutes / 60)} h${minutes % 60 ? ` ${minutes % 60} min` : ''}`);
