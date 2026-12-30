type Area = 'centres' | 'day' | 'money' | 'support' | 'control' | 'setup' | 'store';
/** The one in the middle, and what nine of ten did not wait longer than. In minutes. */
export interface Wait { middle: number; nine: number }
export interface HospitalRow { /** Too few patients. */ few: boolean; people: number | null; nights: number | null; /** Percent. Null: no night was counted. */ beds: number | null; /** Nights in which the beds were counted. */ counted: number; bed: Wait | null; going: Wait | null; stay: number | null; unplanned: number | null; older: number | null; infections: number | null; /** For 1000 nights. */ rate: number | null; chance: 'more' | 'less' | 'same' | null }
export interface HospitalBefore { few: boolean; beds: number | null; bed: Wait | null; going: Wait | null; stay: number | null }
export interface HospitalWard { id: string; name: string; kind: string; now: HospitalRow; before: HospitalBefore }
export interface HospitalMonth { month: string; beds: number | null; counted: number; days: number; bed: number | null; going: number | null; infections: number | null }
export type HospitalPeriod = 'month' | 'quarter' | 'year';
export interface HospitalPage {
    period: HospitalPeriod; from: string; to: string; beforeFrom: string; beforeTo: string; nights: number; made: string; all: HospitalRow; before: HospitalBefore; wards: HospitalWard[]; /** Somebody writes infections down. */ writes: boolean;
    /** Null: a few. */ unknown: number | null; outside: number | null; emergency: { now: Wait | null; before: Wait | null } | null; months: HospitalMonth[]; goals: { bed: number | null; going: number | null }; safe: number;
}
/** Many hospitals together. Null: too few of them. */
export interface TogetherMonth { month: string; hospitals: number; beds: number | null; stay: number | null; bed: number | null; unplanned: number | null; older: number | null; few: number | null; writes: number | null }
export interface TogetherPage { taking: number; least: number; most: number; safe: number; round: number; months: TogetherMonth[]; shut: number }

export const hospitalPeriods: [HospitalPeriod, string][] = [['month', 'Last month'], ['quarter', 'Last 3 months'], ['year', 'Last 12 months']];

/** 95 becomes "1 h 35 min". */
export function long(minutes: number): string {
    if (minutes < 60) return `${minutes} min`;
    if (minutes < 2880) return minutes % 60 === 0 ? `${minutes / 60} h` : `${Math.floor(minutes / 60)} h ${minutes % 60} min`;
    return `${Math.round(minutes / 1440)} days`;
}

/** Next to the time before, in words. */
export function against(now: number | null, before: number | null, say: (n: number) => string): string {
    if (now === null) return '';
    if (before === null) return 'No number from the time before';
    return now === before ? 'Same as before' : `Before: ${say(before)}`;
}

/** What makes a ward different from the whole hospital. Ten percent or more. Whoever compares reads this first. */
export function differs(w: HospitalRow, all: HospitalRow): string[] {
    if (w.few || w.unplanned === null || all.unplanned === null) return [];
    const words: string[] = [];
    if (Math.abs(w.unplanned - all.unplanned) >= 10) words.push(`${w.unplanned > all.unplanned ? 'More' : 'Fewer'} people without a plan: ${w.unplanned}%, whole hospital ${all.unplanned}%`);
    if (w.older !== null && all.older !== null && Math.abs(w.older - all.older) >= 10) words.push(`${w.older > all.older ? 'More' : 'Fewer'} people over 65: ${w.older}%, whole hospital ${all.older}%`);
    if (w.stay !== null && all.stay !== null && w.stay !== all.stay) words.push(`They stay ${w.stay > all.stay ? 'longer' : 'shorter'}: ${nightWords(w.stay)}, whole hospital ${nightWords(all.stay)}`);
    return words;
}
export const nightWords = (n: number): string => (n === 1 ? '1 night' : `${n} nights`);

/** What luck alone can do is not called a difference. */
export const chanceWords: Record<'more' | 'less' | 'same', { words: string; area: Area }> = {
    more: { words: 'More than luck explains. Look closer', area: 'store' }, less: { words: 'Fewer than luck explains. Is everything written down?', area: 'centres' }, same: { words: 'The difference can be luck', area: 'control' },
};

/** Everything that this report does not know. Read before the numbers. */
export function gaps(p: HospitalPage): string[] {
    const list: string[] = [];
    if (p.all.counted < p.nights) list.push(p.all.counted === 0 ? 'The number of beds was not written down in these days. It is, each night, since this page is on.' : `The beds were counted in ${p.all.counted} of ${p.nights} nights. How full they are is known only for these.`);
    if (!p.writes) list.push('Nobody writes infections down in this program yet. That does not mean that there are none.');
    else {
        if (p.unknown !== 0) list.push(`${p.unknown ?? 'A few'} infections: nobody knows where they began. They are not counted.`);
        if (p.outside !== 0) list.push(`${p.outside ?? 'A few'} infections began here in somebody who lay in no bed on that day. They are not counted.`);
    }
    const few = p.wards.filter((w) => w.now.few && w.now.counted > 0).length;
    if (few > 0) list.push(`${few === 1 ? '1 ward is' : `${few} wards are`} without details, so that nobody can be found: too few patients, or it could be worked out from the others.`);
    const months = p.months.filter((m) => m.bed === null).map((m) => m.month);
    if (months.length > 0) list.push(`Too few patients, or nothing written down, in ${months.length === 12 ? 'all 12 months' : months.join(', ')}.`);
    return list;
}

/** Only months with a number. A month without one is left out and named, it is never drawn as zero. */
export function known<K extends 'beds' | 'bed' | 'going' | 'infections'>(months: HospitalMonth[], k: K): { labels: string[]; values: number[]; missing: string[] } {
    const on = months.filter((m) => m[k] !== null);
    return { labels: on.map((m) => m.month.slice(0, 3)), values: on.map((m) => m[k] as number), missing: months.filter((m) => m[k] === null).map((m) => m.month) };
}

export function hospitalHead(p: HospitalPage): { title: string; text: string } {
    if (p.all.few) return { title: 'Too few patients to count', text: `A report needs ${p.safe} patients or more, so that nobody can be found in it.` };
    const over = (w: Wait | null, goal: number | null) => w !== null && goal !== null && w.middle > goal;
    const late = [over(p.all.bed, p.goals.bed) ? 'for a bed' : '', over(p.all.going, p.goals.going) ? 'to go home' : ''].filter(Boolean);
    if (late.length > 0) return { title: `People wait longer than your goal ${late.join(' and ')}`, text: 'The middle of all waits. Below you see each ward, with what is different about it.' };
    const has = p.goals.bed !== null || p.goals.going !== null;
    return { title: `${p.all.people ?? 0} patients, ${p.all.nights ?? 0} nights`, text: has ? 'The waits are inside your goals, as far as they are known.' : 'Your hospital has not written a goal yet. We propose none.' };
}
