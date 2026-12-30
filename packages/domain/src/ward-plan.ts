type Area = 'centres' | 'money' | 'day' | 'setup' | 'store';
export type WardState = 'live' | 'pilot' | 'date' | 'none';
export type PlanMissing = 'date' | 'early' | 'list' | 'ready' | 'signs';
export interface WardRow { id: string; name: string; state: WardState; /** Went back to the old way. */ back: boolean; goes: string | null; late: boolean; moved: number; done: number; of: number; champions: number; /** Named, and has not said yes. */ asked: number; /** Shifts without a champion. */ gaps: string[]; signs: number; open: number }
export interface ReadyLine { key: string; words: string }
export interface PlanQuestion { id: string; ward: string; words: string; by: string; at: string; answer: { words: string; by: string; at: string } | null }
export interface WardPlanPage { today: string; wards: WardRow[]; list: ReadyLine[]; line: { labels: string[]; wards: number[]; now: number }; questions: PlanQuestion[]; asked: { id: string; ward: string; shift: string }[]; may: { run: boolean; answer: boolean } }
interface Who { id: string; name: string }
export interface WardOnePage {
    today: string; ward: WardRow; missing: PlanMissing[]; print: string; leads: { doctor: string; nurse: string; doctorId: string; nurseId: string } | null; ready: (ReadyLine & { done: { by: string; at: string } | null })[]; facts: { words: string; ok: boolean; note: string }[];
    shifts: { id: string; name: string; hours: string; people: (Who & { yes: boolean; mine: boolean; now: boolean })[] }[]; signs: { kind: 'doctor' | 'nurse'; name: string; words: string; at: string; old: boolean }[];
    story: { kind: 'date' | 'moved' | 'leads' | 'none' | 'live' | 'back'; day: string | null; words: string | null; by: string; at: string }[]; questions: PlanQuestion[]; team: Who[]; doctors: Who[]; nurses: Who[]; may: { run: boolean; answer: boolean; sign: 'doctor' | 'nurse' | null };
}
export interface HospitalRow { id: string; name: string; wards: number; live: number; pilot: number; dated: number; late: number; back: number; open: number; next: string | null; stale: boolean }

export const wardStates: Record<WardState, { words: string; area: Area }> = { live: { words: 'Works with it', area: 'money' }, pilot: { words: 'Tries it', area: 'centres' }, date: { words: 'Has a day', area: 'day' }, none: { words: 'No day yet', area: 'setup' } };
export const planMissing: Record<PlanMissing, string> = {
    date: 'It has no day yet.', early: 'The day has not come yet.', list: 'Your hospital has not written what has to be ready.', ready: 'Something on the list is not ready.', signs: 'Both leads have to look at it and sign.',
};
export const storyWords: Record<WardOnePage['story'][number]['kind'], string> = { date: 'Got a day', moved: 'The day moved', leads: 'New leads', none: 'No day any more', live: 'The ward began', back: 'The ward went back' };

const count = (rows: WardRow[], s: WardState): number => rows.filter((r) => r.state === s).length;
export const wardCounts = (rows: WardRow[]) => ({ live: count(rows, 'live'), pilot: count(rows, 'pilot'), date: count(rows, 'date'), none: count(rows, 'none'), open: rows.reduce((n, r) => n + r.open, 0) });
/** Several wards on one day: people cannot help everywhere at once. It is said, and held by nobody. */
export function sameDay(rows: WardRow[]): { day: string; wards: string[] }[] {
    const days = new Map<string, string[]>();
    for (const r of rows) if (r.goes && r.state !== 'live') days.set(r.goes, [...(days.get(r.goes) ?? []), r.name]);
    return [...days].filter(([, w]) => w.length > 1).map(([day, wards]) => ({ day, wards }));
}
/** What a ward still needs, in short words. Empty: nothing that we know. */
export function wardNeeds(r: WardRow): string[] {
    if (r.state === 'live') return r.gaps.length ? [`No champion: ${r.gaps.join(', ')}`] : [];
    const left = r.of - r.done;
    return [
        ...(r.late ? ['The day has passed'] : []), ...(r.of === 0 ? ['The list is not written'] : left > 0 ? [`${left} of ${r.of} not ready`] : []),
        ...(r.gaps.length ? [`No champion: ${r.gaps.join(', ')}`] : []), ...(r.goes && r.signs < 2 ? [r.signs === 0 ? 'Nobody has signed' : 'One lead has signed'] : []),
    ];
}
export function planHead(p: Pick<WardPlanPage, 'wards'>, spoken: (day: string) => string): { title: string; text: string } {
    const n = wardCounts(p.wards);
    const next = p.wards.filter((w) => w.goes && w.state !== 'live').sort((a, b) => a.goes!.localeCompare(b.goes!))[0];
    if (p.wards.length === 0) return { title: 'No ward is written down yet', text: 'Write your wards under Beds first.' };
    const title = n.live === p.wards.length ? 'Every ward works with it' : `${n.live} of ${p.wards.length} ${p.wards.length === 1 ? 'ward works' : 'wards work'} with it`;
    if (!next) return { title, text: n.live === p.wards.length ? 'Champions stay important: new people come, and pages change.' : 'No other ward has a day yet.' };
    return { title, text: next.late ? `The day of ${next.name} has passed: ${spoken(next.goes!)}. Choose a new one, or begin.` : `Next: ${next.name}, ${spoken(next.goes!)}.` };
}
export function oneHead(p: Pick<WardOnePage, 'ward' | 'missing' | 'today'>, spoken: (day: string) => string): { title: string; text: string } {
    const w = p.ward;
    if (w.state === 'live') return { title: 'This ward works with it', text: w.gaps.length ? `No champion in this shift: ${w.gaps.join(', ')}.` : 'There is a champion in every shift.' };
    if (!w.goes) return { title: w.back ? 'This ward went back to its old way' : 'This ward has no day yet', text: 'The list and the champions can be prepared before.' };
    const title = w.late ? `The day has passed: ${spoken(w.goes)}` : w.goes === p.today ? 'Today is the day' : `The day: ${spoken(w.goes)}`;
    const left = p.missing.filter((m) => m !== 'early');
    return { title, text: left.length ? (left.length === 1 ? 'One thing is still missing.' : `${left.length} things are still missing.`) : p.missing.length ? 'What you wanted is done. Now the day has to come.' : 'What you wanted is done. A person says if it begins.' };
}
/** For HQ. First who needs a call, then by name. Never by how fast somebody is. */
export const hospitalNeeds = (r: HospitalRow): string | null => (r.late ? `${r.late} ${r.late === 1 ? 'day has' : 'days have'} passed` : r.back ? `${r.back} went back` : r.wards > 0 && r.live + r.pilot + r.dated === 0 ? 'No ward has a day' : null);
export const callFirst = (rows: HospitalRow[]): HospitalRow[] => [...rows].sort((a, b) => Number(hospitalNeeds(b) !== null) - Number(hospitalNeeds(a) !== null) || a.name.localeCompare(b.name));
