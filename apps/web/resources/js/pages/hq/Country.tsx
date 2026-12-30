import { pointSays, type CountryFile, type CountryPoint } from '@bwm/domain/country-kit';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, CircleCheck, CircleHelp, CircleSlash, FileText, History, Landmark, Pencil, Server, TriangleAlert, TestTubes } from 'lucide-react';
import { useState } from 'react';
import { BarList } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { day } from '@/kit/money';
import { chip } from '@/kit/passport';
import { small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { ReadyBar } from './Countries';

type Kind = 'said' | 'checked' | 'doubt';
const asks: Record<Kind, { button: string; done: string }> = { said: { button: 'Write the answer', done: 'Save the answer' }, checked: { button: 'It is checked', done: 'It is right' }, doubt: { button: 'Something is wrong', done: 'Write it down' } };

function Say({ p, code, kind, one, today, onDone }: { p: CountryPoint; code: string; kind: Kind; one: string; today: string; onDone: () => void }) {
    const form = useForm({ kind, mark: p.mark, words: kind === 'said' ? p.words : '', person: '', source: '', on: today });
    const id = (k: string) => `${p.key}-${k}`;
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post(`/hq/countries/${code}/${p.key}`, { preserveScroll: true, onSuccess: (r) => { if (taken(r)) onDone(); } }); }}>
            {kind !== 'checked' && <Field label={kind === 'said' ? 'The answer' : 'What is wrong?'} htmlFor={id('words')} error={form.errors.words}><textarea id={id('words')} rows={3} maxLength={1000} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>}
            {kind !== 'said' && <div className="grid gap-3 sm:grid-cols-[2fr_1fr]"><Field label="Who has said so?" unit={one} htmlFor={id('person')} error={form.errors.person}><input id={id('person')} autoComplete="off" maxLength={120} value={form.data.person} onChange={(e) => { form.setData('person', e.target.value); form.clearErrors('person'); }} /></Field>
                <Field label="On which day?" htmlFor={id('on')} error={form.errors.on}><input id={id('on')} type="date" max={today} value={form.data.on} onChange={(e) => { form.setData('on', e.target.value); form.clearErrors('on'); }} /></Field></div>}
            <Field label="Where does it stand?" unit="law, page or letter" htmlFor={id('source')} error={form.errors.source}><input id={id('source')} autoComplete="off" maxLength={300} value={form.data.source} onChange={(e) => { form.setData('source', e.target.value); form.clearErrors('source'); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>{asks[kind].done}</Button></div>
        </form>
    );
}

function Point({ p, file }: { p: CountryPoint; file: CountryFile }) {
    const [open, setOpen] = useState<Kind | 'before' | ''>('');
    const s = pointSays[p.state];
    const ways: Kind[] = [...(p.words ? (['checked', 'doubt'] as const) : []), ...(p.built ? [] : (['said'] as const))];
    const one = file.works[p.work]!;
    return (
        <li data-testid="point" className="border-b border-line pb-4 last:border-0 last:pb-0">
            <div className="flex flex-wrap items-center gap-2"><h3 className="min-w-40 flex-1 text-lg">{p.title}</h3><Pill area={s.area}>{s.words}</Pill></div>
            <p className="text-mute">{p.ask}</p>
            {p.words && <p className="mt-1.5 break-words whitespace-pre-line"><b>{p.words}</b>{p.built && <span className="text-mute"> (in the program)</span>}</p>}
            {p.last ? <p className="mt-1 break-words">{p.state === 'checked' ? 'Checked by' : 'Wrong, says'} {p.last.person}, {day(p.last.on!)}. {p.last.words && `${p.last.words}. `}<span className="text-mute">{p.last.source}</span></p> : <p className="mt-1 text-mute">Ask {one.one}.</p>}
            {open === '' ? <div className="mt-2 flex flex-wrap gap-2">{ways.map((k, i) => <Button key={k} quiet={i > 0 || p.state === 'checked'} icon={{ checked: Check, doubt: TriangleAlert, said: Pencil }[k]} className={small} aria-label={`${asks[k].button}: ${p.title}`} onClick={() => setOpen(k)}>{k === 'said' && p.words ? 'Change the answer' : asks[k].button}</Button>)}{p.before.length > 0 && <Button quiet icon={History} className={small} aria-label={`Before: ${p.title}`} onClick={() => setOpen('before')}>Before</Button>}</div>
                : open === 'before' ? <><ul className="mt-3 grid gap-2 rounded-2xl bg-k-tint p-4">{p.before.map((b) => <li key={`${b.at}${b.kind}${b.words}`} className="break-words"><b>{{ said: 'Answer', checked: 'Checked', doubt: 'Wrong' }[b.kind]}</b>{b.words && `: ${b.words}`}<span className="block text-mute">{[b.person, b.source, `written by ${b.by}, ${b.at}`].filter(Boolean).join(', ')}</span></li>)}</ul><Button quiet className={`${small} mt-2`} onClick={() => setOpen('')}>Close</Button></>
                : <Say p={p} code={file.code} kind={open} one={one.title} today={file.today} onDone={() => setOpen('')} />}
        </li>
    );
}

/** An election, a day of mourning, or a feast that follows the moon. */
function ExtraDays({ p }: { p: CountryFile }) {
    const [adds, setAdds] = useState(false);
    const [busy, setBusy] = useState(false);
    const form = useForm({ day: '', title: '', source: '' });
    const step = (id: string, what: 'check' | 'off') => router.post(`/hq/countries/${p.code}/free-days/${id}/${what}`, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    return (
        <Card area="day" title="Free days that are not each year" note="An election, or a feast that follows the moon. A day counts when a second person has looked at the source">
            {(p.extra ?? []).length ? <ul className="grid gap-3">{p.extra!.map((d) => <li key={d.id} className="border-b border-line pb-3 last:border-0"><div className="flex flex-wrap items-center gap-2"><b className="min-w-0 flex-1 break-words">{day(d.day)}: {d.title}</b><Pill area={d.checked ? 'money' : 'day'}>{d.checked ? 'Counts' : 'Waits'}</Pill></div><p className="text-mute break-words">{d.source}. Typed by {d.by}{d.checked && `, checked by ${d.checked}`}</p>
                <div className="mt-2 flex flex-wrap gap-2">{!d.checked && !d.mine && <Button icon={Check} className={small} disabled={busy} aria-label={`The source says so: ${d.title}`} onClick={() => step(d.id, 'check')}>The source says so</Button>}<Button quiet className={small} disabled={busy} aria-label={`Take out ${d.title}`} onClick={() => step(d.id, 'off')}>Take out</Button></div></li>)}</ul> : <p>None.</p>}
            {adds ? <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post(`/hq/countries/${p.code}/free-days`, { preserveScroll: true, onSuccess: (r) => { if (taken(r)) { form.reset(); setAdds(false); } } }); }}>
                <Field label="Day" htmlFor="f-day" error={form.errors.day}><input id="f-day" type="date" min={p.today} value={form.data.day} onChange={(e) => { form.setData('day', e.target.value); form.clearErrors('day'); }} /></Field>
                <Field label="Name of the day" htmlFor="f-title" error={form.errors.title}><input id="f-title" maxLength={80} autoComplete="off" value={form.data.title} onChange={(e) => { form.setData('title', e.target.value); form.clearErrors('title'); }} /></Field>
                <Field label="Where does the day stand?" unit="law, page or letter" htmlFor="f-source" error={form.errors.source}><input id="f-source" maxLength={300} autoComplete="off" value={form.data.source} onChange={(e) => { form.setData('source', e.target.value); form.clearErrors('source'); }} /></Field>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setAdds(false)}>Back</Button><Button type="submit" disabled={form.processing}>Write the day down</Button></div></form> : <Button quiet className={`${small} mt-3`} onClick={() => setAdds(true)}>Add a day</Button>}
        </Card>
    );
}

/** One country: what is known, who has checked it, and what is missing. */
export default function Country({ page: p, ...frame }: HqFrame & { page: CountryFile }) {
    const [only, setOnly] = useState('');
    const left = Object.entries(p.works).map(([key, w]) => ({ key, name: w.title, value: p.points.filter((x) => x.work === key && x.state !== 'checked').length })).filter((w) => w.value > 0);
    const shown = p.points.filter((x) => only === '' || x.work === only);
    const open = p.said + p.doubt + p.empty;
    return (
        <HqShell at="countries" title={p.title} frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/hq/countries')}>All countries</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{p.test ? 'Made up, for our tests' : open ? `Not ready: ${open} of ${p.points.length} points are open` : 'All points are checked'}</h2>
                <p className="mt-1 text-lg">{p.test ? 'Everything is different here than in South Africa. When a page works here too, no rule of one country is hidden in the program.' : open ? 'No centre with real patients before all of them are checked.' : 'Now the owners decide. The program opens no country by itself.'}</p>{!p.test && <div className="mt-4 rounded-2xl bg-white p-4"><ReadyBar r={p} /></div>}</section>
            <Tiles tiles={[{ area: 'money', icon: CircleCheck, value: String(p.checked), label: 'Checked', note: `Of ${p.points.length}` }, { area: 'day', icon: CircleHelp, value: String(p.said), label: 'Not checked yet' }, { area: 'support', icon: TriangleAlert, value: String(p.doubt), label: 'Something is wrong' }, { area: 'store', icon: CircleSlash, value: String(p.empty), label: 'No answer yet' }]} />
            <div className="mt-4 flex flex-wrap gap-2" role="group" aria-label="Whose points?"><button type="button" aria-pressed={only === ''} className={chip(only === '')} onClick={() => setOnly('')}>All</button>{Object.entries(p.works).map(([k, w]) => p.points.some((x) => x.work === k) && <button key={k} type="button" aria-pressed={only === k} className={chip(only === k)} onClick={() => setOnly(k)}>{w.title}</button>)}</div>
            <div className="mt-4 grid items-start gap-4 xl:grid-cols-[1.6fr_1fr]">
                <div className="grid min-w-0 gap-4">{p.groups.map((g) => { const mine = shown.filter((x) => x.group === g.key); return mine.length > 0 && <Card key={g.key} area={g.area} title={g.title} note={`${mine.filter((x) => x.state === 'checked').length} of ${mine.length} checked`}><ul className="grid gap-4">{mine.map((x) => <Point key={x.key + x.mark} p={x} file={p} />)}</ul></Card>; })}</div>
                <div className="grid min-w-0 gap-4">
                    {left.length > 0 && <Card area="day" title="Papers with questions" note="One for each person, to send or to print"><BarList rows={left} /><div className="mt-3 flex flex-wrap gap-2">{left.map((w) => <Button key={w.key} quiet icon={FileText} className={small} onClick={() => router.visit(`/hq/countries/${p.code}/questions/${w.key}`)}>{w.name}</Button>)}</div></Card>}
                    <Card area="control" title="Where the data stands">{p.cells.length ? <ul className="grid gap-2">{p.cells.map((c) => <li key={c.name} className="border-b border-line pb-2 break-words last:border-0"><b>{c.name}</b>{c.own && ' (you are here)'}<span className="block">{c.place || 'Nobody wrote down where. Set PLATFORM_DATA_PLACE on that server'}</span><span className="text-mute">{c.used} {c.used === 1 ? 'centre' : 'centres'}</span></li>)}</ul> : <p>There is no cell for this country yet. Each country gets its own cell, with its own database, papers and backups.</p>}</Card>
                    {p.shut.length > 0 && <Card area="store" title="Closed until somebody writes the rules" note="These functions hold rules of a country">{p.shut.join(', ')}</Card>}
                    <Card area="support" title="Papers, and the first practice" note="What the country asks a clinic to write, and where we begin"><Button icon={FileText} onClick={() => router.visit(`/hq/countries/${p.code}/forms`)}>Open the papers</Button></Card>
                    <Card area="control" title="Its own cell" note="What is ready, where data stands, and what other cells know"><Button icon={Server} onClick={() => router.visit(`/hq/countries/${p.code}/cell`)}>Open the way</Button></Card>
                    <Card area="money" title="Money, and the first vendor" note="A tax that changes, how people pay there, and who sells first"><Button icon={Landmark} onClick={() => router.visit(`/hq/countries/${p.code}/money`)}>Open the money</Button></Card>
                    <Card area="centres" title="Names of blood tests" note="What people there call a test, so doctors find it"><Button icon={TestTubes} onClick={() => router.visit(`/hq/countries/${p.code}/tests`)}>Open the names</Button></Card>
                    {p.extra !== null && <ExtraDays p={p} />}
                    {p.free.length > 0 && <Card title="Free days in the next 12 months" note="Not counted as working days"><ul className="grid gap-1.5">{p.free.map((f) => <li key={f.day} className="flex flex-wrap justify-between gap-x-3 border-b border-line pb-1.5 last:border-0"><span>{f.name}</span><b>{day(f.day)}</b></li>)}</ul></Card>}
                </div>
            </div>
        </HqShell>
    );
}
