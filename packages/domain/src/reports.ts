export type ReportUnit = 'count' | 'percent' | 'minutes' | 'money' | 'things';
export interface ReportQuestion { measure: string; split: string; period: string; filters: Record<string, string> }
export interface ReportRow { name: string; now: number | null; before: number | null; /** Too few patients to show. */ hidden: boolean; hiddenBefore: boolean }
export interface ReportAnswer {
    measure: string; title: string; about: string; unit: ReportUnit; area: string; split: string; splitTitle: string; /** Days and ages keep their order. Services stand by size. */ ordered: boolean;
    from: string; to: string; beforeFrom: string; beforeTo: string; total: number | null; before: number | null; rows: ReportRow[]; /** Groups that are left out, without their names. */ small: number; made: string;
}
export interface ReportMeasure { key: string; title: string; about: string; unit: ReportUnit; area: string; splits: string[] }
export interface ReportSplit { key: string; title: string; personal: boolean; periods?: string[] }
export interface ReportPeriod { key: string; title: string; done: boolean }
export interface ReportBlocks { measures: ReportMeasure[]; splits: ReportSplit[]; periods: ReportPeriod[]; filters: Record<string, { value: string; name: string }[]>; every: { key: string; title: string }[] }
export interface ReadyReport { key: string; title: string; measure: string; split: string; period: string; area: string; about: string }
export interface SavedReport { id: string; name: string; about: string; by: string; who: string; every: 'never' | 'week' | 'month' }

/** Only the days that fit. A question about who the patients are counts finished weeks and months. */
export function periodsFor(q: Pick<ReportQuestion, 'split' | 'filters'>, blocks: Pick<ReportBlocks, 'splits' | 'periods'>): ReportPeriod[] {
    const split = blocks.splits.find((s) => s.key === q.split);
    const personal = split?.personal === true || Object.keys(q.filters).length > 0;
    return blocks.periods.filter((p) => (!split?.periods || split.periods.includes(p.key)) && (p.done || !personal));
}

/** Filters that fit: not the split itself, and only what this measure knows. */
export function filtersFor(q: ReportQuestion, blocks: ReportBlocks): string[] {
    const measure = blocks.measures.find((m) => m.key === q.measure);
    return Object.keys(blocks.filters).filter((f) => f !== q.split && measure?.splits.includes(f) && (blocks.filters[f]?.length ?? 0) > 0);
}

/** After one choice the others may not fit any more. They move to the nearest that does, so nobody ever sees an error for a click. */
export function repair(q: ReportQuestion, blocks: ReportBlocks): ReportQuestion {
    const measure = blocks.measures.find((m) => m.key === q.measure) ?? blocks.measures[0]!;
    const split = measure.splits.includes(q.split) ? q.split : measure.splits.includes('month') ? 'month' : measure.splits[0]!;
    const next = { ...q, measure: measure.key, split };
    const allowed = filtersFor(next, blocks);
    next.filters = Object.fromEntries(Object.entries(q.filters).filter(([k, v]) => v !== '' && allowed.includes(k)).slice(0, 2));
    const periods = periodsFor(next, blocks);
    next.period = periods.some((p) => p.key === q.period) ? q.period : (periods.at(-1)?.key ?? 'quarter');
    return next;
}

/** More, less or the same, in words. Null: one of the two is not shown. */
export function change(now: number | null, before: number | null): { way: 'more' | 'less' | 'same'; percent: number | null } | null {
    if (now === null || before === null) return null;
    return { way: now === before ? 'same' : now > before ? 'more' : 'less', percent: before > 0 ? Math.round((100 * Math.abs(now - before)) / before) : null };
}

/** The address of an answer. Holds keys only, never a name. */
export function reportPath(q: ReportQuestion, to: 'show' | 'file' = 'show', id?: string): string {
    const parts = [['measure', q.measure], ['split', q.split], ['period', q.period], ...Object.entries(q.filters).map(([k, v]) => [`filters[${k}]`, v]), ...(id ? [['id', id]] : [])];
    return `/centre/reports/${to}?${parts.map(([k, v]) => `${encodeURIComponent(k!)}=${encodeURIComponent(v!)}`).join('&')}`;
}

/** Under a column there is little room, above all on a phone. The table has the full words. */
export function shortName(name: string, split: string): string {
    if (split === 'weekday' || split === 'month') return name.slice(0, 3);
    if (split === 'hour') return name.slice(0, 2);
    if (split === 'age') return name === 'Under 5' ? '0–4' : name.replace(' to ', '–').replace(' and older', '+');
    return name;
}
