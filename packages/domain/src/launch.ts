import rules from '../launch.json' with { type: 'json' };

export type DoorKey = 'pilot' | 'web' | 'apps';
export type Trouble = keyof typeof rules.trouble;
export interface LaunchCheck { key: string; door: DoorKey; auto: boolean; title: string; note: string; done: boolean; by: string | null }
export interface LaunchDoor {
    key: DoorKey; title: string; note: string; open: boolean; /** Since when. */ since: string | null; /** What it means now. */ says: string; done: number; of: number;
    /** Who said yes since the last stop. */ yes: { name: string; at: string }[]; needs: number; stopped: { by: string; at: string; words: string } | null; /** Why nobody can say yes now. */ waits: string | null; mine: boolean; /** Open, and something on its list is not true any more. */ fell: string[];
}
export interface DayRow {
    id: string; name: string; opened: string; troubles: Trouble[]; /** Last 7 days, people and visits. */ looked: number; free: number; none: number; booked: number; refused: number; failed: number; came: number; missed: number; unsent: number;
}
export interface FirstDays { rows: DayRow[]; more: number; numbers: { centres: number; looked: number; booked: number; troubles: number }; way: { name: string; value: number; note?: string }[]; days: { labels: string[]; looked: number[]; booked: number[] } }
export interface LaunchPage { checks: LaunchCheck[]; doors: LaunchDoor[]; first: FirstDays; maySign: boolean }

export const troubles = rules.trouble as Record<Trouble, { title: string; todo: string }>;

/** The sentence on top of the page. */
export function launchHead(doors: LaunchDoor[]): { title: string; note: string; area: 'support' | 'day' | 'money' } {
    const fell = doors.find((d) => d.open && d.fell.length > 0);
    if (fell) return { title: `${fell.title}: something is not right any more`, note: `${fell.fell.length === 1 ? 'One point' : `${fell.fell.length} points`} on its list ${fell.fell.length === 1 ? 'is' : 'are'} not true now. Repair ${fell.fell.length === 1 ? 'it' : 'them'}, or stop this door.`, area: 'support' };
    const next = doors.find((d) => !d.open);
    if (!next) return { title: 'Everything is open', note: 'Now the first days count. Look at them each morning.', area: 'money' };
    const left = next.of - next.done;
    if (left > 0) return { title: `${next.title}: ${left} ${left === 1 ? 'step' : 'steps'} to go`, note: next.says, area: 'day' };
    const yes = next.needs - next.yes.length;
    return { title: `${next.title}: ready for a yes`, note: `${yes === 1 ? 'One more person has' : `${yes} people have`} to say yes. Nobody opens it alone.`, area: 'money' };
}
/** "3 of 10", or nothing to divide. */
export const share = (part: number, all: number): string => (all === 0 ? 'Nobody looked yet' : `${Math.round((100 * part) / all)} of 100 who looked`);
