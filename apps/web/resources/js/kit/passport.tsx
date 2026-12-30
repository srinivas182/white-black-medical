import { say as sayIt, t } from '@bwm/domain/words';
import type { Area } from '@bwm/design';
import { findInStory } from '@bwm/domain/note';
import { byMonth, entryKinds, paperKinds, setsOf, sourceOf, type Entry, type EntryKind, type PaperKind } from '@bwm/domain/passport';
import { numberText, shownValues, trendFrom, trendOf, trends } from '@bwm/domain/vitals';
import { router } from '@inertiajs/react';
import { FileText, HeartPulse, MessagesSquare, NotebookPen, Search, Pill as PillIcon, ScrollText, Stethoscope, Syringe, Trash2, X, type LucideIcon, TestTubes, ScanLine, Siren } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { ChartCard, LineChart } from './charts';
import { day } from './money';
import { Button, Card, IconBox, Pill } from './ui';

/** The passport, for the patient and for a doctor who has a yes. Only the patient gets buttons that change something. */
const looks: Record<EntryKind, [Area, LucideIcon]> = { visit: ['centres', Stethoscope], vitals: ['store', HeartPulse], treatment: ['support', Syringe], note: ['day', NotebookPen], medicine: ['money', PillIcon], script: ['money', ScrollText], advice: ['support', MessagesSquare], trip: ['store', Siren], paper: ['control', FileText], test: ['setup', TestTubes], picture: ['control', ScanLine] };
export const chip = (on: boolean) => `inline-flex min-h-11 items-center rounded-full border-2 px-4 font-semibold ${on ? 'border-k bg-k text-white' : 'border-line hover:border-k-light'}`;
const when = (at: string) => (at.length > 10 ? `${day(at.slice(0, 10))}, ${at.slice(11)}` : day(at));

/** Two taps for what cannot be undone. */
export function Remove({ path, who, name }: { path: string; who: string; name: string }) {
    const [sure, setSure] = useState(false);
    if (!sure) return <button type="button" aria-label={t`Delete ${name}`} onClick={() => setSure(true)} className="grid size-11 shrink-0 place-items-center rounded-xl hover:bg-k-tint"><Trash2 size={20} aria-hidden /></button>;
    return <span className="flex flex-wrap items-center gap-2"><Button className="!min-h-11 !px-3.5 !text-base" onClick={() => router.delete(path, { data: { who }, preserveScroll: true })}>{t`Yes, delete`}</Button><Button quiet icon={X} className="!min-h-11 !px-3" aria-label={t`Keep it`} onClick={() => setSure(false)} /></span>;
}

/** The parts of a note, each with its heading. */
export function Parts({ parts, crossed }: { parts: NonNullable<Entry['parts']>; crossed?: boolean }) {
    return <dl className={`mt-2 grid gap-2.5 ${crossed ? 'text-mute line-through' : ''}`}>{parts.map((p) => <div key={p.key} className={p.key === 'advice' ? 'rounded-2xl bg-k-tint p-3' : ''}><dt className="font-semibold">{p.title}</dt><dd className="break-words whitespace-pre-line">{p.text}</dd></div>)}</dl>;
}

function Line({ e, who, paperAt, actions }: { e: Entry; who?: string; paperAt: string; actions?: (e: Entry) => ReactNode }) {
    const [area, icon] = looks[e.kind];
    const [open, setOpen] = useState(false);
    const all = e.values ? shownValues(e.values) : [];
    const values = open ? all : all.slice(0, 3);
    let more: ReactNode = null;
    if (e.kind === 'vitals' && e.values) more = <><dl className="mt-1.5 grid gap-x-6 gap-y-1 sm:grid-cols-2 xl:grid-cols-3">{values.map((v) => <div key={v.key} className="flex justify-between gap-3 border-b border-line pb-1"><dt className="text-mute">{v.title}</dt><dd className="font-semibold tabular-nums">{v.text}</dd></div>)}</dl>{all.length > 3 && <Button quiet className="mt-2 !min-h-11 !px-3.5 !text-base" aria-expanded={open} aria-label={`${open ? t`Show fewer` : t`Show all ${all.length} values`}: ${when(e.at)}`} onClick={() => setOpen(!open)}>{open ? t`Show fewer` : t`Show all ${all.length} values`}</Button>}</>;
    if (e.kind === 'treatment' && e.items.length) more = <p className="mt-1">{t`Used:`}{' '}{e.items.map((i) => `${i.count} × ${i.name}${i.batch ? t`, batch ${i.batch}` : ''}`).join('; ')}</p>;
    if (e.kind === 'visit' && e.text) more = <p className="mt-1">{t`${who ? t`You` : t`The patient`} told the doctor: ${e.text}`}</p>;
    if (e.kind === 'note') more = e.note?.locked ? <p className="mt-1">{t`A private note. Only ${e.by} can read it.`}</p> : <><Parts parts={e.parts ?? []} />{e.helped && <p className="mt-1.5 text-mute">{t`A computer wrote the first draft. ${e.by} checked and signed it.`}</p>}</>;
    if (e.kind === 'advice') more = e.parts ? <Parts parts={e.parts} /> : <p className="mt-1 break-words">{e.text}</p>;
    if ((e.kind === 'trip' || e.kind === 'test' || e.kind === 'picture') && e.text) more = <p className="mt-1 break-words">{e.text}</p>;
    if (e.kind === 'medicine') more = <p className="mt-1">{[e.text, e.ended ? t`Stopped on ${day(e.ended)}` : who ? t`You take it now` : t`Taken now`].filter(Boolean).join('. ')}</p>;
    if (e.kind === 'script') more = <p className="mt-1 break-words">{e.text}.{e.ended && t` Stopped on ${day(e.ended)}.`}</p>;
    return (
        <li data-area={area} className="flex gap-3 rounded-2xl border-[1.5px] border-line p-3.5">
            <IconBox icon={icon} />
            <div className="min-w-0 flex-1">
                <p className="flex flex-wrap items-center gap-x-2.5 gap-y-1"><b className="font-head text-lg break-words">{e.kind === 'medicine' ? t`Started: ${e.title}` : e.title}</b>{e.kind === 'paper' && <Pill area="control">{sayIt(paperKinds[e.text as PaperKind])}</Pill>}{e.corrected && <Pill area="day">{t`Corrected`}</Pill>}</p>
                <p className="text-mute">{when(e.at)}. {who || e.centre ? sourceOf(e) : t`Written by the patient`}</p>
                {more}
                {e.visit && <Button quiet className="mt-2 !min-h-11 !px-3.5 !text-base" aria-label={t`Open the visit of ${when(e.at)}`} onClick={() => router.visit(`/me/visits/${e.visit!.link}/${e.visit!.id}`)}>{t`Open the visit`}</Button>}
                {e.kind === 'paper' && <div className="mt-2 flex flex-wrap items-center gap-2"><a href={`${paperAt}/${e.id}`} target="_blank" rel="noreferrer" className="inline-flex min-h-11 items-center rounded-2xl border-[1.5px] border-line bg-white px-3.5 font-head font-bold">{t`Open ${e.title}`}</a>{who && <Remove path={`/me/passport/papers/${e.id}`} who={who} name={e.title} />}</div>}
                {actions?.(e)}
            </div>
        </li>
    );
}

/** One value over time, from all centres. */
export function Trends({ entries, note, from = t`from all centres` }: { entries: Entry[]; note: string; from?: string }) {
    const [picked, setPicked] = useState('pressure');
    const sets = setsOf(entries);
    const drawable = Object.entries(trends).filter(([, t]) => trendOf(sets, t.keys).labels.length > 1);
    const shown = drawable.find(([k]) => k === picked) ?? drawable[0];
    const trend = shown && trendOf(sets, shown[1].keys);
    const names = shown ? (shown[1].keys.length > 1 ? [t`Upper`, t`Lower`] : [shown[1].title]) : [];
    if (!shown || !trend) return null;
    return (
        <div className="mt-4 grid min-w-0 gap-3">
                    <div role="group" aria-label={t`What to draw`} className="flex flex-wrap gap-2">{drawable.map(([k, t]) => <button key={k} type="button" aria-pressed={k === shown[0]} onClick={() => setPicked(k)} className={chip(k === shown[0])}>{t.title}</button>)}</div>
                    <ChartCard title={shown[1].title} note={`${shown[1].unit}, ${from}. ${note}`} labels={trend.labels} format={numberText} series={trend.lines.map((values, i) => ({ name: names[i]!, values }))}>
                        <LineChart label={t`${shown[1].title} over time`} labels={trend.labels} from={trendFrom(trend.lines)} format={numberText} series={trend.lines.map((values, i) => ({ name: names[i]!, values }))} />
                    </ChartCard>
                </div>
            );
}

/** All lines by month. Without `who` nothing can be changed. */
export function Story({ title, entries: all, who, paperAt, more, find, actions }: { title: string; entries: Entry[]; who?: string; paperAt: string; more: string | null; /** With a search. */ find?: boolean; /** Below a line. */ actions?: (e: Entry) => ReactNode }) {
    const [only, setOnly] = useState<EntryKind | ''>('');
    const [typed, setTyped] = useState('');
    const entries = find ? findInStory(all, typed) : all;
    const kinds = (Object.keys(entryKinds) as EntryKind[]).filter((k) => entries.some((e) => e.kind === k));
    const lines = entries.filter((e) => !only || e.kind === only);
    return (
        <Card title={title} note={t`Newest first, with who wrote it`} className="mt-4">
            {find && <div className="relative mb-4 max-w-xl"><Search size={20} aria-hidden className="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-mute" /><input type="search" aria-label={t`Find in the story`} autoComplete="off" maxLength={60} placeholder={t`Find a word, a name or a centre`} className="!pl-11" value={typed} onChange={(e) => setTyped(e.target.value)} /></div>}
            {kinds.length > 1 && <div role="group" aria-label={t`Show`} className="mb-4 flex flex-wrap gap-2"><button type="button" aria-pressed={!only} onClick={() => setOnly('')} className={chip(!only)}>{t`All`}</button>{kinds.map((k) => <button key={k} type="button" aria-pressed={only === k} onClick={() => setOnly(k)} className={chip(only === k)}>{sayIt(entryKinds[k])}</button>)}</div>}
            {lines.length === 0 && <p>{typed ? t`Nothing found. Try a shorter word.` : t`Nothing yet.`}</p>}
            <div className="grid gap-5">{byMonth(lines).map((m) => <section key={m.month}><h3 className="mb-2.5 text-lg">{m.month}</h3><ul className="grid gap-2.5">{m.entries.map((e) => <Line key={e.id} e={e} who={who} paperAt={paperAt} actions={actions} />)}</ul></section>)}</div>
            {more && <p className="mt-3 text-mute">{more}</p>}
        </Card>
    );
}
