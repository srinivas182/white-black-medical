import list from '../vitals.json';

export type MeasureKey = 'systolic' | 'diastolic' | 'pulse' | 'breaths' | 'temperature' | 'oxygen' | 'sugar' | 'pain' | 'weight' | 'height';
export interface Measure { key: MeasureKey; title: string; short: string; unit: string; min: number; max: number; decimals: number }
export type Awake = 'alert' | 'confused' | 'voice' | 'pain' | 'none';

export const measures = list.measures as Measure[];
export const awakeWords = list.awake as Record<Awake, string>;

/** What was measured at one moment. Only what somebody really measured is in it. */
export type Values = Partial<Record<MeasureKey, number>> & { awake?: Awake; pregnant?: 'yes' | 'no'; /** Air of the room, or extra oxygen. Only on a ward. */ air?: 'room' | 'extra' };
export type Points = Partial<Record<MeasureKey | 'awake' | 'air', number>>;
export interface VitalSet { id: string; at: string; by: string; values: Values; note: string | null; points: Points; why: string | null; corrects: string | null; /** Another line stands in its place. */ old: boolean; /** Was never true. */ gone: boolean }
export interface TreatmentLine { id: string; at: string; by: string; what: string; items: { name: string; count: number; batch: string }[]; undone: string | null }

export const numberText = (n: number): string => String(n).replace('.', ',');

export interface Shown { key: string; title: string; text: string; points: number }

/** One line per thing, with its unit. The two numbers of the blood pressure stand together. */
export function shownValues(values: Values, points: Points = {}): Shown[] {
    const out: Shown[] = [];
    if (values.systolic !== undefined && values.diastolic !== undefined) out.push({ key: 'pressure', title: 'Blood pressure', text: `${values.systolic}/${values.diastolic} mmHg`, points: points.systolic ?? 0 });
    for (const m of measures) {
        const v = values[m.key];
        if (v === undefined || m.key === 'systolic' || m.key === 'diastolic') continue;
        out.push({ key: m.key, title: m.title, text: m.key === 'pain' ? `${v} of 10` : `${numberText(v)}${m.unit === '%' ? '' : ' '}${m.unit}`, points: points[m.key] ?? 0 });
    }
    if (values.awake) out.push({ key: 'awake', title: 'Awake?', text: awakeWords[values.awake], points: points.awake ?? 0 });
    if (values.air) out.push({ key: 'air', title: 'Air or oxygen', text: values.air === 'extra' ? 'Extra oxygen' : 'Air of the room', points: points.air ?? 0 });
    if (values.pregnant === 'yes') out.push({ key: 'pregnant', title: 'Pregnant', text: 'Yes', points: 0 });
    return out;
}

/** The newest value that still counts, and when it was measured. Sets are newest first. */
export function newest(sets: VitalSet[], key: MeasureKey): { set: VitalSet; value: number } | null {
    for (const set of sets) {
        const value = set.values[key];
        if (!set.old && value !== undefined) return { set, value };
    }
    return null;
}

/** What can be drawn as a line. */
export const trends: Record<string, { title: string; keys: MeasureKey[]; unit: string }> = {
    pressure: { title: 'Blood pressure', keys: ['systolic', 'diastolic'], unit: 'mmHg' },
    ...Object.fromEntries(measures.filter((m) => !['systolic', 'diastolic', 'height'].includes(m.key)).map((m) => [m.key, { title: m.title, keys: [m.key], unit: m.unit }])),
};

/** Oldest first, only the sets that count and have this value. The newest 20 fit on a phone. */
export function trendOf(sets: VitalSet[], keys: MeasureKey[]): { labels: string[]; lines: number[][] } {
    const good = sets.filter((s) => !s.old && keys.every((k) => s.values[k] !== undefined)).slice(0, 20).reverse();
    const day = (at: string) => new Date(`${at.slice(0, 10)}T12:00:00Z`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', timeZone: 'UTC' });
    const labels = good.map((s, i) => { const d = day(s.at); return good.some((o, j) => j !== i && day(o.at) === d) ? `${d} ${s.at.slice(11)}${good.slice(0, i).some((o) => o.at === s.at) ? ` (${i})` : ''}` : d; });
    return { labels, lines: keys.map((k) => good.map((s) => s.values[k]!)) };
}

/** A calm and round bottom for the scale, so a small change can be seen. */
export function trendFrom(lines: number[][]): number {
    const low = Math.min(...lines.flat());
    const span = Math.max(...lines.flat()) - low;
    const step = span >= 20 ? 10 : span >= 5 ? 5 : 1;
    return Math.max(0, Math.floor((low - Math.max(1, span * 0.3)) / step) * step);
}

/**
 * What was far outside on the day of the newest measurement, in words. Only when levels were on.
 * A pulse of ten minutes ago still counts when only the temperature was measured after it.
 */
export function farOutside(sets: VitalSet[]): string | null {
    const good = sets.filter((s) => !s.old && !s.gone);
    const seen = new Set<string>();
    const far: string[] = [];
    for (const s of good.filter((g) => g.at.slice(0, 10) === good[0]!.at.slice(0, 10))) {
        for (const v of shownValues(s.values, s.points)) {
            if (seen.has(v.key)) continue;
            seen.add(v.key);
            if (v.points >= 3) far.push(`${v.title} ${v.text}`);
        }
    }
    return far.length ? far.join(', ') : null;
}
