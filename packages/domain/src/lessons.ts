type Kind = 'way' | 'list' | 'report' | 'lesson';
export type Known = 'counted' | 'felt';
export interface SetItem { id: string; kind: Kind; title: string; /** We have a copy already. */ have: boolean; /** This person may take it. */ may: boolean }
export interface OfferedSet { id: string; title: string; about: string; items: SetItem[] }
export interface Shelf { topics: Record<string, { title: string; care: boolean }>; known: Record<Known, string>; weeks: number[]; sets: OfferedSet[] }
export interface Choice { key: string; title: string; unit: 'minutes' | 'hours' | 'days' | 'yes'; /** What the program is set to at the start. */ first: number | null; path: string; own: number | null; values: { value: number; centres: number }[]; /** There are others, too few to show. */ rest: boolean }
export interface TopicRow { key: string; title: string; out: number; counted: number; waits: number; tried: number | null; answers: number | null; yes: number }
export interface HqSet { id: string; title: string; about: string; packages: string[]; items: { title: string; there: boolean }[]; state: 'asks' | 'out' | 'off'; by: string; yes: string | null; on: string; mine: boolean; why: string | null; taken: number }
export interface LessonsDesk {
    least: number; most: number; country: string; countries: { code: string; title: string }[]; today: string; topics: TopicRow[]; items: { id: string; kind: Kind; title: string }[]; sets: HqSet[];
    choices: { package: string; rows: Choice[] }[]; counted: string | null; months: { labels: string[]; told: number[]; tried: number[] };
}

export function valueWords(c: Pick<Choice, 'unit'>, v: number): string {
    if (c.unit === 'yes') return v === 1 ? 'Yes' : 'No';
    return `${v} ${v === 1 ? c.unit.slice(0, -1) : c.unit}`;
}
/** Two values that lead together are no answer. */
export function most(c: Pick<Choice, 'values'>): number | null {
    const top = [...c.values].sort((a, b) => b.centres - a.centres);
    return top[0] && top[0].centres !== top[1]?.centres ? top[0].value : null;
}
/** What a person reads first. Often chosen is not the same as good, so it never says what to do. */
export function choiceSays(c: Choice): string {
    if (!c.values.length) return 'Too few centres to show';
    const top = most(c);
    if (top === null) return 'Others do not agree';
    if (c.own === null) return `Most often: ${valueWords(c, top)}`;
    return c.own === top ? 'You have what is chosen most' : `You: ${valueWords(c, c.own)}. Most often: ${valueWords(c, top)}`;
}
/** Many never touch a setting. Then the number only says what we have set. */
export const isOurs = (c: Choice): boolean => c.first !== null && most(c) === c.first;
export const differs = (c: Choice): boolean => { const top = most(c); return c.own !== null && top !== null && top !== c.own; };
export const topicSays = (t: TopicRow, least: number): string => (t.answers === null ? (t.tried === null ? (t.out ? `Fewer than ${least} have tried one` : 'None yet') : `${t.tried} tried one. Too few answers yet`) : `${t.yes} of ${t.answers} say it helps`);
/** What is ticked at the beginning: not what we have. */
export const firstTicks = (s: OfferedSet): string[] => s.items.filter((i) => i.may && !i.have).map((i) => i.id);
