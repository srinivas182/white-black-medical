type Area = 'centres' | 'day' | 'money' | 'support' | 'control' | 'setup' | 'store';
export type PointState = 'empty' | 'said' | 'checked' | 'doubt';
export interface CountryRow { code: string; title: string; test: boolean; /** Its rules stand in the program. */ built: boolean; checked: number; said: number; doubt: number; empty: number; cells: { name: string; place: string; used: number; own: boolean }[] }
export interface CountriesBoard { rows: CountryRow[]; all: number; here: string; works: { name: string; value: number }[]; months: { labels: string[]; checked: number[] } }
interface Told { person: string; source: string; on: string | null; by: string; words: string }
export interface CountryPoint { key: string; group: string; work: string; title: string; ask: string; words: string; built: boolean; mark: string; state: PointState; last: Told | null; before: (Told & { kind: 'said' | 'checked' | 'doubt'; at: string })[] }
export interface CountryFile extends CountryRow { /** Null: not in the program yet. */ extra: { id: string; day: string; title: string; source: string; by: string; checked: string | null; mine: boolean }[] | null; here: boolean; today: string; groups: { key: string; title: string; area: Area }[]; points: CountryPoint[]; works: Record<string, { title: string; one: string }>; free: { day: string; name: string }[]; shut: string[] }
export interface CountryQuestions { code: string; title: string; who: string; day: string; points: CountryPoint[] }
export const pointSays: Record<PointState, { area: Area; words: string }> = { empty: { area: 'store', words: 'No answer yet' }, said: { area: 'day', words: 'Not checked yet' }, checked: { area: 'money', words: 'Checked' }, doubt: { area: 'support', words: 'Something is wrong' } };
/** One sentence about a country. The program never says that it may open. */
export function countrySays(r: Pick<CountryRow, 'checked' | 'said' | 'doubt' | 'empty' | 'test'>): { area: Area; words: string } {
    if (r.test) return { area: 'setup', words: 'Made up, for tests' };
    if (r.doubt) return { area: 'support', words: `${r.doubt} wrong` };
    if (r.empty) return { area: 'store', words: `${r.empty} without an answer` };
    if (r.said) return { area: 'day', words: `${r.said} to check` };
    return { area: 'money', words: 'All is checked' };
}
