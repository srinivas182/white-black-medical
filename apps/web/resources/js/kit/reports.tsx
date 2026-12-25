import { change, shortName, type ReportAnswer, type ReportUnit } from '@bwm/domain/reports';
import { ArrowDownRight, ArrowUpRight, ChartColumn, EyeOff, Minus, Table2 } from 'lucide-react';
import { useState } from 'react';
import { BarList, ColumnChart } from './charts';
import { day, money } from './money';
import { Button, Card } from './ui';

export const say = (v: number | null, unit: ReportUnit): string => (v === null ? 'Too few' : unit === 'money' ? money(v) : unit === 'percent' ? `${v}%` : unit === 'minutes' ? `${v} min` : String(v));
export const span = (from: string, to: string): string => (from === to ? day(from) : `${day(from)} to ${day(to)}`);

/** Words, an arrow and a number: never only a colour. */
export function Changed({ now, before, unit }: { now: number | null; before: number | null; unit: ReportUnit }) {
    const c = change(now, before);
    if (!c) return <span>Not enough patients to compare</span>;
    const Icon = c.way === 'same' ? Minus : c.way === 'more' ? ArrowUpRight : ArrowDownRight;
    const by = unit === 'percent' || unit === 'minutes' ? say(Math.abs((now ?? 0) - (before ?? 0)), unit) : c.percent === null ? '' : `${c.percent}%`;
    return <span className="inline-flex flex-wrap items-center gap-x-1.5"><Icon size={20} aria-hidden className="shrink-0" />{c.way === 'same' ? 'The same as before' : `${by} ${c.way} than before`} ({say(before, unit)})</span>;
}

/** A chart with its table. A group that is too small is named as such, never drawn as nothing. */
export function ReportChart({ a, title, className = '' }: { a: ReportAnswer; title?: string; className?: string }) {
    const [table, setTable] = useState(false);
    const words = (v: number) => say(v, a.unit);
    const hidden = a.rows.filter((r) => r.hidden);
    const shown = a.rows.filter((r) => !r.hidden);
    const empty = shown.every((r) => !r.now);
    const scale = (v: number | null) => (a.unit === 'money' ? (v ?? 0) / 100 : (v ?? 0));
    const inAxis = (v: number) => (a.unit === 'money' ? money(Math.round(v * 100)) : words(v));
    return (
        <Card title={title ?? `${a.title} by ${a.splitTitle.toLowerCase()}`} note={span(a.from, a.to)} className={`print:border-0 print:p-0 ${className}`} action={<Button quiet icon={table ? ChartColumn : Table2} className="!min-h-11 !px-3 !text-base print:hidden" aria-label={`${title ?? a.title}: show ${table ? 'chart' : 'table'}`} onClick={() => setTable(!table)}>{table ? 'Chart' : 'Table'}</Button>}>
            <div className={table ? 'hidden' : 'print:hidden'}>
                {empty ? <p className="rounded-2xl bg-k-tint p-4">{hidden.length || a.small ? 'All groups are too small to show. Choose longer days or another split.' : 'Nothing in these days.'}</p>
                    : a.ordered ? <ColumnChart label={`${a.title} by ${a.splitTitle.toLowerCase()}`} labels={a.rows.map((r) => shortName(r.name, a.split))} series={[{ name: a.title, values: a.rows.map((r) => scale(r.now)) }]} format={inAxis} />
                        : <BarList rows={shown.map((r) => ({ name: r.name, value: r.now ?? 0, note: `before: ${r.hiddenBefore ? 'too few' : say(r.before, a.unit)}` }))} format={words} />}
            </div>
            <table className={`w-full tabular-nums ${table ? '' : 'hidden print:table'}`}>
                <caption className="sr-only">{a.title} by {a.splitTitle.toLowerCase()}, next to the time before</caption>
                <thead><tr className="border-b-[1.5px] border-line text-left"><th scope="col" className="py-2 pr-2">{a.splitTitle}</th><th scope="col" className="py-2 text-right">Now</th><th scope="col" className="py-2 pl-3 text-right">Before</th></tr></thead>
                <tbody>
                    {a.rows.map((r) => <tr key={r.name} className="border-b border-line"><th scope="row" className="py-1.5 pr-2 text-left font-normal break-words">{r.name}</th><td className="text-right font-semibold">{r.hidden ? 'Too few' : r.now === null ? 'None' : words(r.now)}</td><td className="pl-3 text-right">{r.hiddenBefore ? 'Too few' : r.before === null ? 'None' : words(r.before)}</td></tr>)}
                    <tr className="border-t-[1.5px] border-line font-bold"><th scope="row" className="py-2 text-left">All</th><td className="text-right">{say(a.total, a.unit)}</td><td className="pl-3 text-right">{say(a.before, a.unit)}</td></tr>
                </tbody>
            </table>
            {!empty && !table && a.ordered && hidden.length > 0 && <p className="mt-3 flex items-start gap-2 rounded-2xl bg-k-tint p-3 print:hidden"><EyeOff size={20} aria-hidden className="mt-0.5 shrink-0" /><span>Too few patients to show: {hidden.map((r) => r.name).join(', ')}.</span></p>}
            {a.small > 0 && <p className="mt-3 flex items-start gap-2 rounded-2xl bg-k-tint p-3"><EyeOff size={20} aria-hidden className="mt-0.5 shrink-0" /><span>{a.small === 1 ? 'One group has' : `${a.small} groups have`} too few patients and {a.small === 1 ? 'is' : 'are'} left out.</span></p>}
        </Card>
    );
}
