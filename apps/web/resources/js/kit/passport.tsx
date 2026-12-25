import type { Area } from '@bwm/design';
import { byMonth, entryKinds, paperKinds, setsOf, sourceOf, type Entry, type EntryKind, type PaperKind } from '@bwm/domain/passport';
import { numberText, shownValues, trendFrom, trendOf, trends } from '@bwm/domain/vitals';
import { router } from '@inertiajs/react';
import { FileText, HeartPulse, Pill as PillIcon, Stethoscope, Syringe, Trash2, X, type LucideIcon } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { ChartCard, LineChart } from './charts';
import { day } from './money';
import { Button, Card, IconBox, Pill } from './ui';

/** The passport, for the patient and for a doctor who has a yes. Only the patient gets buttons that change something. */
const looks: Record<EntryKind, [Area, LucideIcon]> = { visit: ['centres', Stethoscope], vitals: ['store', HeartPulse], treatment: ['support', Syringe], medicine: ['money', PillIcon], paper: ['control', FileText] };
export const chip = (on: boolean) => `inline-flex min-h-11 items-center rounded-full border-2 px-4 font-semibold ${on ? 'border-k bg-k text-white' : 'border-line hover:border-k-light'}`;
const when = (at: string) => (at.length > 10 ? `${day(at.slice(0, 10))}, ${at.slice(11)}` : day(at));

/** Two taps for what cannot be undone. */
export function Remove({ path, who, name }: { path: string; who: string; name: string }) {
    const [sure, setSure] = useState(false);
    if (!sure) return <button type="button" aria-label={`Delete ${name}`} onClick={() => setSure(true)} className="grid size-11 shrink-0 place-items-center rounded-xl hover:bg-k-tint"><Trash2 size={20} aria-hidden /></button>;
    return <span className="flex flex-wrap items-center gap-2"><Button className="!min-h-11 !px-3.5 !text-base" onClick={() => router.delete(path, { data: { who }, preserveScroll: true })}>Yes, delete</Button><Button quiet icon={X} className="!min-h-11 !px-3" aria-label="Keep it" onClick={() => setSure(false)} /></span>;
}

function Line({ e, who, paperAt }: { e: Entry; who?: string; paperAt: string }) {
    const [area, icon] = looks[e.kind];
    const [open, setOpen] = useState(false);
    const all = e.values ? shownValues(e.values) : [];
    const values = open ? all : all.slice(0, 3);
    let more: ReactNode = null;
    if (e.kind === 'vitals' && e.values) more = <><dl className="mt-1.5 grid gap-x-6 gap-y-1 sm:grid-cols-2 xl:grid-cols-3">{values.map((v) => <div key={v.key} className="flex justify-between gap-3 border-b border-line pb-1"><dt className="text-mute">{v.title}</dt><dd className="font-semibold tabular-nums">{v.text}</dd></div>)}</dl>{all.length > 3 && <Button quiet className="mt-2 !min-h-11 !px-3.5 !text-base" aria-expanded={open} aria-label={`${open ? 'Fewer' : 'All'} values of ${when(e.at)}`} onClick={() => setOpen(!open)}>{open ? 'Show fewer' : `Show all ${all.length} values`}</Button>}</>;
    if (e.kind === 'treatment' && e.items.length) more = <p className="mt-1">Used: {e.items.map((i) => `${i.count} × ${i.name}${i.batch ? `, batch ${i.batch}` : ''}`).join('; ')}</p>;
    if (e.kind === 'visit' && e.text) more = <p className="mt-1">{who ? 'You' : 'The patient'} told the doctor: {e.text}</p>;
    if (e.kind === 'medicine') more = <p className="mt-1">{[e.text, e.ended ? `Stopped on ${day(e.ended)}` : who ? 'You take it now' : 'Taken now'].filter(Boolean).join('. ')}</p>;
    return (
        <li data-area={area} className="flex gap-3 rounded-2xl border-[1.5px] border-line p-3.5">
            <IconBox icon={icon} />
            <div className="min-w-0 flex-1">
                <p className="flex flex-wrap items-center gap-x-2.5 gap-y-1"><b className="font-head text-lg break-words">{e.kind === 'medicine' ? `Started: ${e.title}` : e.title}</b>{e.kind === 'paper' && <Pill area="control">{paperKinds[e.text as PaperKind]}</Pill>}{e.corrected && <Pill area="day">Corrected</Pill>}</p>
                <p className="text-mute">{when(e.at)}. {who || e.centre ? sourceOf(e) : 'Written by the patient'}</p>
                {more}
                {e.visit && <Button quiet className="mt-2 !min-h-11 !px-3.5 !text-base" aria-label={`Open the visit of ${when(e.at)}`} onClick={() => router.visit(`/me/visits/${e.visit!.link}/${e.visit!.id}`)}>Open the visit</Button>}
                {e.kind === 'paper' && <div className="mt-2 flex flex-wrap items-center gap-2"><a href={`${paperAt}/${e.id}`} target="_blank" rel="noreferrer" className="inline-flex min-h-11 items-center rounded-2xl border-[1.5px] border-line bg-white px-3.5 font-head font-bold">Open {e.title}</a>{who && <Remove path={`/me/passport/papers/${e.id}`} who={who} name={e.title} />}</div>}
            </div>
        </li>
    );
}

/** One value over time, from all centres. */
export function Trends({ entries, note }: { entries: Entry[]; note: string }) {
    const [picked, setPicked] = useState('pressure');
    const sets = setsOf(entries);
    const drawable = Object.entries(trends).filter(([, t]) => trendOf(sets, t.keys).labels.length > 1);
    const shown = drawable.find(([k]) => k === picked) ?? drawable[0];
    const trend = shown && trendOf(sets, shown[1].keys);
    const names = shown ? (shown[1].keys.length > 1 ? ['Upper', 'Lower'] : [shown[1].title]) : [];
    if (!shown || !trend) return null;
    return (
        <div className="mt-4 grid min-w-0 gap-3">
                    <div role="group" aria-label="What to draw" className="flex flex-wrap gap-2">{drawable.map(([k, t]) => <button key={k} type="button" aria-pressed={k === shown[0]} onClick={() => setPicked(k)} className={chip(k === shown[0])}>{t.title}</button>)}</div>
                    <ChartCard title={shown[1].title} note={`${shown[1].unit}, from all centres. ${note}`} labels={trend.labels} format={numberText} series={trend.lines.map((values, i) => ({ name: names[i]!, values }))}>
                        <LineChart label={`${shown[1].title} over time`} labels={trend.labels} from={trendFrom(trend.lines)} format={numberText} series={trend.lines.map((values, i) => ({ name: names[i]!, values }))} />
                    </ChartCard>
                </div>
            );
}

/** All lines by month. Without `who` nothing can be changed. */
export function Story({ title, entries, who, paperAt, more }: { title: string; entries: Entry[]; who?: string; paperAt: string; more: string | null }) {
    const [only, setOnly] = useState<EntryKind | ''>('');
    const kinds = (Object.keys(entryKinds) as EntryKind[]).filter((k) => entries.some((e) => e.kind === k));
    const lines = entries.filter((e) => !only || e.kind === only);
    return (
        <Card title={title} note="Newest first, with who wrote it" className="mt-4">
            {kinds.length > 1 && <div role="group" aria-label="Show" className="mb-4 flex flex-wrap gap-2"><button type="button" aria-pressed={!only} onClick={() => setOnly('')} className={chip(!only)}>All</button>{kinds.map((k) => <button key={k} type="button" aria-pressed={only === k} onClick={() => setOnly(k)} className={chip(only === k)}>{entryKinds[k]}</button>)}</div>}
            {lines.length === 0 && <p>Nothing yet.</p>}
            <div className="grid gap-5">{byMonth(lines).map((m) => <section key={m.month}><h3 className="mb-2.5 text-lg">{m.month}</h3><ul className="grid gap-2.5">{m.entries.map((e) => <Line key={e.id} e={e} who={who} paperAt={paperAt} />)}</ul></section>)}</div>
            {more && <p className="mt-3 text-mute">{more}</p>}
        </Card>
    );
}
