import type { AskColumns } from '@bwm/domain/matching';
import { wrong } from './special';

/** A file with names that nobody here has seen before. A person says once which column is what. */
export function ColumnPick({ ask, titles, value, onChange, error }: { ask: AskColumns; titles: Record<string, string>; value: Record<string, string>; onChange: (v: Record<string, string>) => void; error?: string }) {
    const example = (i: number) => ask.examples.map((r) => r[i]).filter(Boolean).join(', ');
    return (
        <fieldset className="rounded-2xl bg-[#fff1cf] p-4"><legend className="sr-only">Which column is what?</legend><p className="font-semibold">This list is new to us. Which column is what? We ask only once.</p>{wrong(error)}
            <div className="mt-3 grid gap-3 sm:grid-cols-2">{Object.entries(titles).map(([k, title]) => <label key={k} className="grid gap-1"><span className="font-semibold">{title}</span><select value={value[k] ?? ''} onChange={(e) => onChange({ ...value, [k]: e.target.value })}><option value="">Not in this list</option>{ask.names.map((n, i) => n !== '' && <option key={i} value={i}>{n}{example(i) && `: ${example(i)}`}</option>)}</select></label>)}</div>
        </fieldset>
    );
}
