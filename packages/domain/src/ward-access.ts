/** Who opens patients of which ward. The rule is the hospital's own. */
export interface AccessRule { on: boolean; before: number; after: number; open: number; always: string[]; words: string; by: string; at: string }
export interface AccessRole { key: string; title: string; people: number; /** Of them, planned in the next 7 days. */ planned: number }
export interface OpeningRow { id: string; who: string; mine: boolean; patient: string; ward: string | null; why: string; at: string; look: { right: boolean; words: string | null; by: string; at: string } | null }
export interface AccessPage {
    rule: AccessRule | null; roles: AccessRole[]; people: { name: string; roles: string[]; planned: boolean }[]; rows: OpeningRow[];
    chart: { labels: string[]; right: number[]; wrong: number[]; waits: number[] }; can: { set: boolean; check: boolean; setup: boolean };
}
export interface ClosedDoor { patient: string; ward: string | null; mine: string[]; minutes: number }
export interface BandSize { kind: 'sheet' | 'roll'; width: number; length: number; margin: number; code: 'bars' | 'square'; turned: boolean }

/** Whom the rule would leave without any ward: no role that sees all, and no shift in the next days. */
export const leftOut = (people: AccessPage['people'], always: string[]): string[] => people.filter((p) => !p.planned && !p.roles.some((r) => always.includes(r))).map((p) => p.name);

export const waitsForLook = (rows: OpeningRow[]): OpeningRow[] => rows.filter((r) => !r.look);

/** Minutes in words: 90 is "1 hour 30 minutes". */
export function longWords(minutes: number): string {
    const [h, m] = [Math.floor(minutes / 60), minutes % 60];
    const part = (n: number, one: string) => `${n} ${one}${n === 1 ? '' : 's'}`;
    return [h ? part(h, 'hour') : '', m || !h ? part(m, 'minute') : ''].filter(Boolean).join(' ');
}

/** The share of "I need it now" that somebody looked at. Null: there was none. */
export const lookedShare = (rows: OpeningRow[]): number | null => (rows.length ? Math.floor((100 * (rows.length - waitsForLook(rows).length)) / rows.length) : null);
