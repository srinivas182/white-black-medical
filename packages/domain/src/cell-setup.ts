export interface SetupStep { key: string; who: 'person' | 'program'; title: string; todo: string; state: 'open' | 'done' | 'stopped' | 'failed'; words: string; by: string; at: string | null }
export interface SetupPage {
    cell: { name: string; title: string; own: boolean; address: string | null; test: boolean; state: 'works' | 'trouble' | 'silent' | 'waiting'; setup: boolean | null };
    steps: SetupStep[]; others: { name: string; title: string }[]; run: { at: string; ok: boolean } | null; try: { at: string; ok: boolean; seconds: number; version: string } | null; command: string | null;
}

/** What to do now, in one sentence. A step that broke comes first. */
export function setupHead(steps: SetupStep[]): { title: string; text: string; next: string | null } {
    const bad = steps.find((s) => s.state === 'failed' || s.state === 'stopped');
    if (bad) return { title: `${bad.state === 'failed' ? 'It failed' : 'It stopped'}: ${bad.title}`, text: bad.todo, next: bad.key };
    const open = steps.find((s) => s.state === 'open');
    if (!open) return { title: 'This cell is ready', text: 'All steps are done.', next: null };
    return { title: `Next: ${open.title}`, text: open.todo, next: open.key };
}
export const setupDone = (steps: SetupStep[], who?: SetupStep['who']): [number, number] => {
    const of = steps.filter((s) => !who || s.who === who);
    return [of.filter((s) => s.state === 'done').length, of.length];
};
