import book from '../country-cell.json';

type Area = 'money' | 'day' | 'store' | 'support' | 'setup' | 'control' | 'centres';
export type PlaceRule = keyof typeof book.rules;
export type FlowState = 'open' | 'stays' | 'leaves' | 'against' | 'none';
export interface PlaceLine { id: string; answer: string; words: string; source: string; by: string; checked: string | null; mine: boolean }
export interface PlaceFlow { key: string; state: FlowState; now: PlaceLine | null; waits: PlaceLine | null }
export type PackState = 'new' | 'same' | 'other' | 'late' | 'update';
export interface PackKind { key: string; title: string; rows: { title: string; more: string; state: PackState }[] }
export interface CountryCellPage {
    code: string; title: string; test: boolean; /** This cell works in this country. */ own: boolean; here: string; checked: number; points: number;
    steps: { key: string; title: string; next: string; todo: string; done: boolean; words: string }[];
    rule: { now: PlaceLine | null; waits: PlaceLine | null }; /** Null: another cell knows it. */ flows: PlaceFlow[] | null;
    cells: { name: string; title: string; own: boolean; place: string | null; version: string | null; state: 'works' | 'trouble' | 'silent' | 'waiting'; same: boolean | null; places: boolean | null; open: boolean | null }[];
    pack: { id: string; cell: string; by: string; mine: boolean; kinds: PackKind[] } | null; last: { cell: string; by: string; checked: string; on: string; taken: number } | null;
    others: { name: string; title: string; same: boolean }[];
}

export const placeRules = book.rules as Record<PlaceRule, string>;
export const holds = book.holds as Record<string, string>;
export const flows = Object.fromEntries(book.flows.map((f) => [f.key, f])) as Record<string, { title: string; what: string; holds: string; kind: string | null }>;
export const flowSays: Record<FlowState, [string, Area]> = { open: ['Not written', 'day'], stays: ['In the country', 'money'], leaves: ['In another country', 'centres'], against: ['Against the rule', 'support'], none: ['Not used', 'setup'] };
export const packSays: Record<PackState, [string, Area]> = { new: ['Comes in', 'money'], same: ['The same here', 'setup'], other: ['Other here, stays', 'day'], late: ['Its day is over', 'store'], update: ['Needs an update', 'support'] };

/** Two letters in words, as far as the browser knows them. */
export function placeName(answer: string): string {
    if (answer === 'many') return 'Several countries';
    if (answer === 'none') return 'Not used';
    try { return new Intl.DisplayNames(['en'], { type: 'region' }).of(answer) ?? answer; } catch { return answer; }
}

export const packNew = (kinds: PackKind[]): number => kinds.reduce((n, k) => n + k.rows.filter((r) => r.state === 'new').length, 0);

/** The one thing to do now. What is against the rule comes before everything else. */
export function cellHero(p: CountryCellPage): { title: string; text: string } {
    const bad = (p.flows ?? []).filter((f) => f.state === 'against');
    if (bad.length) return { title: `${flows[bad[0]!.key]!.title}: against the rule`, text: p.rule.now?.answer === 'stay' && bad[0]!.now?.answer !== 'none' ? 'The rule says that everything stays in the country, and this does not. Change the service, or do not use it.' : 'It is written down as not used, and it is switched on. Correct one of the two.' };
    if (p.pack && !p.pack.mine) return { title: `Compare what cell ${p.pack.cell} knows`, text: 'Read it below. When it is right, say yes, and it counts here too.' };
    const next = p.steps.find((s) => !s.done);
    return next ? { title: next.next, text: next.todo } : { title: 'Everything is ready', text: 'This page has opened nothing. The first centre is opened by people.' };
}
