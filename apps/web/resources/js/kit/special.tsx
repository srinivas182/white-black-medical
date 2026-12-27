import { t } from '@bwm/domain/words';
import type { Area } from '@bwm/design';
import type { HistoryLine, SpecialBoard, SpecialPatient, SpecialRow } from '@bwm/domain/specialists';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Search } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { BarList, ChartCard, LineChart } from './charts';
import { List } from './List';
import { day } from './money';
import { chip } from './passport';
import { Tiles, type Tile } from './Tiles';
import { Button, Card, Field, Pill } from './ui';

export const small = '!min-h-11 !px-3.5 !text-base';
export const wrong = (text?: string) => text && <p role="alert" className="mt-1.5 font-semibold text-bad">{text}</p>;
/** The day at the centre, also when the clock of this computer lives in another country. Sprint 17 part 4 gives each country its own zone. */
export const todayHere = (): string => new Intl.DateTimeFormat('en-CA', { timeZone: 'Africa/Johannesburg', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
/** Did the server take it? A refusal comes back as a page too. */
export const taken = (page: { props: Record<string, unknown> }): boolean => (page.props.message as { kind?: string } | null)?.kind === 'done';

/** Buttons to choose one of a few. */
export function Chips<K extends string>({ label, options, value, onPick, error, about }: { label: string; options: [K, string][]; value: K | '' | null; onPick: (k: K) => void; error?: string; /** Read aloud in front of each button. */ about?: string }) {
    return (
        <fieldset><legend className="mb-1.5 font-semibold">{label}</legend><div className="flex flex-wrap gap-2">{options.map(([k, t]) => <button key={k} type="button" aria-label={about ? `${about}: ${t}` : undefined} aria-pressed={value === k} className={chip(value === k)} onClick={() => onPick(k)}>{t}</button>)}</div>{wrong(error)}</fieldset>
    );
}

/** 0 to 10, each big enough for a finger. */
export function PainRow({ label, value, onPick, error }: { label: string; value: number | null; onPick: (n: number | null) => void; error?: string }) {
    return (
        <fieldset><legend className="mb-1.5 font-semibold">{label} <span className="font-normal text-mute">{t`(0 is none, 10 is the worst)`}</span></legend>
            <div className="flex flex-wrap gap-2">{Array.from({ length: 11 }, (_, n) => <button key={n} type="button" aria-label={t`Pain ${n}`} aria-pressed={value === n} onClick={() => onPick(value === n ? null : n)} className={`size-12 rounded-xl border-2 font-bold ${value === n ? 'border-k bg-k text-white' : 'border-line'}`}>{n}</button>)}</div>{wrong(error)}</fieldset>
    );
}

/** Asks for a few words before something goes back or ends. */
export function WordsForm({ path, name = 'why', label, button, more, onDone, extra }: { path: string; name?: string; label: string; button: string; more?: Record<string, string | boolean | number>; onDone: () => void; extra?: ReactNode }) {
    const form = useForm<Record<string, string | boolean | number>>({ [name]: '' });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, ...more })); form.post(path, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            {extra}
            <Field label={label} htmlFor="few-words" error={form.errors[name]}><input id="few-words" maxLength={200} autoComplete="off" value={String(form.data[name])} onChange={(e) => { form.setData(name, e.target.value); form.clearErrors(); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>{button}</Button></div>
        </form>
    );
}

export function PatientHero({ p, text, children }: { p: SpecialPatient; text: string; children?: ReactNode }) {
    return (
        <>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/patients/${p.id}`)}>File of the patient</Button></div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{p.name}</h2><p className="mt-1">Born {day(p.birthDate)}, {p.age} years old, file {p.number}</p><p className="mt-2 text-lg">{text}</p></div>
                {children}
            </section>
        </>
    );
}

export function History({ lines }: { lines: HistoryLine[] }) {
    return <Card title="What happened" note="Nobody can change these lines">{lines.length ? <ul className="grid gap-2">{lines.map((l) => <li key={l.id} className="border-b border-line pb-2 break-words last:border-0">{l.words}<span className="block text-mute">{day(l.at.slice(0, 10))}, {l.at.slice(11)}, {l.by}</span></li>)}</ul> : <p>Nothing yet.</p>}</Card>;
}

interface BoardProps { board: SpecialBoard; title: string; text: string; tiles: Tile[]; filters: [string, string][]; caption: string; empty: string; open: (r: SpecialRow) => string; done: { title: string; a: string; b: string }; kinds: { title: string; note: string } }

/** The page of one profession: what waits, four numbers, and how it goes. */
export function Board({ board: b, title, text, tiles, filters, caption, empty, open, done, kinds }: BoardProps) {
    const [only, setOnly] = useState('all');
    const rows = b.rows.filter((r) => only === 'all' || r.state === only);
    const series = [{ name: done.a, values: b.months.a }, { name: done.b, values: b.months.b }];
    return (
        <>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{title}</h2><p className="mt-1 text-lg">{text}</p></div>
                <Button icon={Search} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/centre/patients')}>Find a patient</Button>
            </section>
            <Tiles tiles={tiles} />
            <Card title={caption} className="mt-4">
                <div role="group" aria-label="Which ones" className="mb-3 flex flex-wrap gap-2">{([['all', 'All'], ...filters] as [string, string][]).map(([k, t]) => <button key={k} type="button" aria-pressed={only === k} onClick={() => setOnly(k)} className={chip(only === k)}>{t}</button>)}</div>
                <List rows={rows} id={(r) => r.id} caption={caption} empty={b.rows.length ? 'Nobody here. Good.' : empty} columns={[
                    { title: 'Patient', cell: (r) => <span><b className="font-head text-lg break-words">{r.patient}</b><span className="block break-words text-mute">{r.what}</span></span> },
                    { title: 'State', cell: (r) => <Pill area={r.area}>{r.words}</Pill> },
                    { title: 'Day', cell: (r) => (r.day ? day(r.day) : <span className="text-mute">None</span>) },
                    { title: '', right: true, cell: (r) => <Button quiet className={small} aria-label={`Open ${r.patient}`} onClick={() => router.visit(open(r))}>Open</Button> },
                ]} />
            </Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title={done.title} note="Last 6 months" first="Month" labels={b.months.labels} series={series}><LineChart label={done.title} labels={b.months.labels} series={series} /></ChartCard>
                <Card title={kinds.title} note={kinds.note}>{b.kinds.length ? <BarList rows={b.kinds} /> : <p>Nothing yet.</p>}</Card>
            </div>
        </>
    );
}

export const cardLooks: Record<string, Area> = { teeth: 'centres', eyes: 'setup', therapy: 'money', lab: 'setup', imaging: 'control', counsel: 'support', births: 'day', rounds: 'control' };
