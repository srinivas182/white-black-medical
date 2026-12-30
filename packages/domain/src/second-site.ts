import book from '../second-site.json' with { type: 'json' };

export interface SiteLook { key: string; ok: boolean; /** Without it nobody can switch. */ hard: boolean; words: string }
export interface SitePractice { day: string; seconds: number; lost: number | null; ok: boolean; real: boolean; words: string; by: string }
export interface SiteTerm { term: number; site: string; kind: 'first' | 'planned' | 'forced' | 'again'; by: string; why: string; at: string }
export interface SecondSitePage {
    /** Null: there is no second site. */
    pair: { here: string; there: string; heard: string | null; /** Minutes since it answered. */ silent: number | null; behind: number | null; looks: SiteLook[] } | null;
    practices: SitePractice[]; /** Days since somebody practised at the hosting. Null: never. */ realAgo: number | null;
    terms: SiteTerm[]; duty: { first: string | null; second: string | null }; /** Days since a test alarm was answered. */ reachedAgo: number | null; may: boolean;
}

export const aimMinutes = book.aimMinutes;
export const siteSteps: { title: string; text: string; command?: string }[] = book.steps;
export const siteCheck = (key: string): { title: string; todo: string } => book.checks.find((c) => c.key === key) ?? { title: key, todo: '' };
export const practiceDue = (ago: number | null): boolean => ago === null || ago > book.practiceDays;

export function span(seconds: number): string {
    const [m, s] = [Math.floor(seconds / 60), Math.round(seconds % 60)];
    return m === 0 ? `${s} s` : s === 0 ? `${m} min` : `${m} min ${s} s`;
}

/** What stands on top: the worst first. A second site that was never tried is only a hope. */
export function siteHead(p: Pick<SecondSitePage, 'pair' | 'realAgo'>): { title: string; note: string; state: 'bad' | 'look' | 'good' } {
    if (p.pair === null) return { title: 'There is no second site yet', note: 'When this one fails, everybody waits until it is repaired. The hosting has to supply a second place.', state: 'look' };
    if (p.pair.heard === null) return { title: 'The second site has not answered yet', note: 'Nobody can switch to it. Look if it runs, and if both have the same keys.', state: 'bad' };
    if (p.pair.silent !== null && p.pair.silent >= 5) return { title: 'The second site is silent', note: `Last heard ${p.pair.heard}. If this site fails now, nobody can take over.`, state: 'bad' };
    const bad = p.pair.looks.filter((l) => !l.ok);
    const hard = bad.find((l) => l.hard);
    if (hard) return { title: 'The second site cannot take over', note: `${siteCheck(hard.key).title}: no. ${siteCheck(hard.key).todo}`, state: 'bad' };
    if (bad.length > 0) return { title: 'The second site can take over, but look at it', note: `${siteCheck(bad[0]!.key).title}: no. ${siteCheck(bad[0]!.key).todo}`, state: 'look' };
    if (p.realAgo === null) return { title: 'Ready, but never practised at the hosting', note: 'Choose a quiet hour and practise the switch there. Only then we know how long it takes.', state: 'look' };
    if (practiceDue(p.realAgo)) return { title: 'Ready, but practise it again', note: `The last time was ${p.realAgo} days ago.`, state: 'look' };
    return { title: 'The second site is ready', note: 'It follows, it has the same keys, and the switch was practised.', state: 'good' };
}
