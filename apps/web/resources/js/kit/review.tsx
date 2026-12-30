import { newKey } from '@bwm/domain/bill';
import { dangersShown, lineSays, reviewAreas, reviewKinds, reviewSays, reviewWeights, weightLook, type Danger, type DangerFilter, type DangerSum, type ReviewArea, type ReviewKind, type ReviewPoint, type ReviewWeight } from '@bwm/domain/safety-review';
import { useForm } from '@inertiajs/react';
import { Check, PenLine, Search, X } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { when } from './lab';
import { day } from './money';
import { chip } from './passport';
import { Chips, small, taken, wrong } from './special';
import { Button, Card, Choice, Field, Pill } from './ui';

/** Writes down one thing that is not safe enough. The same for us and for the person from outside. */
export function PointForm({ path, kind, threat, onDone }: { path: string; /** Left out: the person chooses. */ kind?: ReviewKind; threat?: Danger | null; onDone: () => void }) {
    const form = useForm({ kind: kind ?? ('' as ReviewKind | ''), area: '' as ReviewArea | '', weight: '' as ReviewWeight | '', title: '', words: '', threat: threat ? String(threat.number) : '', key: newKey() });
    const e = form.errors;
    const set = <K extends keyof typeof form.data>(k: K, v: (typeof form.data)[K]) => { form.setData((d) => ({ ...d, [k]: v })); form.clearErrors(k); };
    return (
        <Card area="support" title="What is not safe enough?" note="Nobody can change it or take it away later" className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(x) => { x.preventDefault(); form.transform((d) => ({ ...d, threat: d.threat || null } as never)); form.post(path, { preserveScroll: true, onSuccess: (r) => { if (taken(r)) onDone(); } }); }}>
                {threat && <p className="rounded-2xl bg-k-tint p-3.5 break-words"><b>Danger {threat.number}:</b> {threat.danger}</p>}
                {!kind && <Chips label="What is it about?" options={(Object.keys(reviewKinds) as ReviewKind[]).map((k) => [k, reviewKinds[k].title])} value={form.data.kind} onPick={(v) => set('kind', v)} error={e.kind} />}
                <Field label="Title" htmlFor="p-title" error={e.title}><input id="p-title" maxLength={160} autoComplete="off" value={form.data.title} onChange={(x) => set('title', x.target.value)} /></Field>
                <Field label="What can happen, and how have you seen it?" unit="no names of patients" htmlFor="p-words" error={e.words}><textarea id="p-words" rows={4} maxLength={3000} value={form.data.words} onChange={(x) => set('words', x.target.value)} /></Field>
                <fieldset><legend className="mb-1.5 font-semibold">How bad is it?</legend><div className="grid gap-2.5 sm:grid-cols-3">{(Object.keys(reviewWeights) as ReviewWeight[]).map((w) => <Choice key={w} on={form.data.weight === w} title={reviewWeights[w].title} note={reviewWeights[w].note} onPick={() => set('weight', w)} />)}</div>{wrong(e.weight)}</fieldset>
                <Chips label="Where?" options={Object.entries(reviewAreas) as [ReviewArea, string][]} value={form.data.area} onPick={(v) => set('area', v)} error={e.area} />
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={PenLine} className="min-h-14 max-sm:flex-1" disabled={form.processing}>Write it down</Button></div>
            </form>
        </Card>
    );
}

/** Somebody else than the one who repaired it says if it is good. */
export function Judge({ path, onDone }: { path: string; onDone: () => void }) {
    const form = useForm({ good: null as boolean | null, words: '', key: newKey() });
    const send = (good: boolean) => { form.transform((d) => ({ ...d, good })); form.post(path, { preserveScroll: true, onSuccess: (r) => { if (taken(r)) onDone(); } }); };
    return (
        <div className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5"><Field label="What have you looked at, and what did you see?" htmlFor="j-words" error={form.errors.words}><textarea id="j-words" rows={3} maxLength={2000} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button quiet icon={X} disabled={form.processing} onClick={() => send(false)}>Not good yet</Button><Button icon={Check} disabled={form.processing} onClick={() => send(true)}>It is good now</Button></div></div>
    );
}

/** One point with everything that happened to it. */
export function Point({ p, children }: { p: ReviewPoint; children?: ReactNode }) {
    const says = reviewSays[p.state];
    return (
        <li aria-label={`Point ${p.number}`} data-area={weightLook[p.weight]} className="rounded-3xl border-[1.5px] border-line bg-white p-4 sm:p-5">
            <div className="flex flex-wrap items-start justify-between gap-2.5"><h3 className="min-w-52 flex-1 text-xl font-bold break-words">{p.number}. {p.title}</h3><span className="flex flex-wrap gap-2"><Pill area={weightLook[p.weight]}>{reviewWeights[p.weight].title}</Pill><Pill area={says.area}>{says.words}</Pill></span></div>
            <p className="mt-1 text-mute">{reviewAreas[p.area]}. Found by {p.by}{p.outside && ', from outside'}, {when(p.at)}{p.until && `. Until ${day(p.until)}`}</p>
            <p className="mt-2 break-words whitespace-pre-line">{p.words}</p>
            {p.threat && <p className="mt-2 break-words text-mute">Danger {p.threat.number} in our list: {p.threat.danger}</p>}
            {p.lines.length > 0 && <ol className="mt-3 grid gap-2">{p.lines.map((l) => <li key={l.id} className="rounded-2xl bg-k-tint p-3.5 break-words"><b>{lineSays[l.kind]}</b>{l.until && ` until ${day(l.until)}`}<p>{l.words}</p>{l.proof && <p><b>What shows it:</b> {l.proof}</p>}<p className="text-mute">{l.by}{l.outside && ', from outside'}, {when(l.at)}</p></li>)}</ol>}
            {children}
        </li>
    );
}

export function Tick({ on, onChange, error, children }: { on: boolean; onChange: (on: boolean) => void; error?: string; children: ReactNode }) {
    return <div><label className="flex min-h-11 items-start gap-3"><input type="checkbox" className="mt-0.5 !size-6 !min-h-0 shrink-0" checked={on} onChange={(e) => onChange(e.target.checked)} /><span>{children}</span></label>{wrong(error)}</div>;
}

/** The first few, and the others with one tap. */
export function Few<T>({ all, most, what, grid, children }: { all: T[]; most: number; what: string; /** Side by side on a large screen. */ grid?: boolean; children: (x: T) => ReactNode }) {
    const [many, setMany] = useState(most);
    return <><ul className={`grid gap-3 ${grid ? 'items-start md:grid-cols-2 xl:grid-cols-3' : ''}`}>{all.slice(0, many).map(children)}</ul>{all.length > many && <Button quiet className="mt-3" onClick={() => setMany(many + 10)}>Show more {what} ({all.length - many})</Button>}</>;
}

const SHOWN = 8;
/** Our own list of what can go wrong. The weak places are said first, not hidden. */
export function Dangers({ all, sum, onPick }: { all: Danger[]; sum: DangerSum; onPick: (d: Danger) => void }) {
    const [only, setOnly] = useState<DangerFilter>('open');
    const [words, setWords] = useState('');
    const [many, setMany] = useState(SHOWN);
    const found = dangersShown(all, only, words);
    const filters: [DangerFilter, string][] = [['open', `Not finished (${sum.open})`], ['untested', `Without a test (${sum.all - sum.tested})`], ['all', `All (${sum.all})`]];
    return (
        <Card area="control" title="What can go wrong, as we see it" note="Our own list. Is something missing? That is the best thing you can find" className="mt-4">
            {all.length === 0 ? <p>The list did not come along to this server. Ask the person who sent the link.</p> : <>
                <div className="flex flex-wrap gap-2">{filters.map(([k, w]) => <button key={k} type="button" aria-pressed={only === k} className={chip(only === k)} onClick={() => { setOnly(k); setMany(SHOWN); }}>{w}</button>)}</div>
                <div className="mt-3"><Field label="Find" unit="a word or a number" htmlFor="d-find"><span className="relative block"><Search size={20} aria-hidden className="absolute top-1/2 left-3.5 -translate-y-1/2 text-mute" /><input id="d-find" type="search" maxLength={60} autoComplete="off" className="!pl-11" value={words} onChange={(e) => { setWords(e.target.value); setMany(SHOWN); }} /></span></Field></div>
                <p aria-live="polite" className="mt-2 text-mute">{found.length} found</p>
                <ul className="mt-2 grid gap-2.5">{found.slice(0, many).map((d) => <li key={d.number} className="rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-start justify-between gap-2"><b className="min-w-52 flex-1 break-words">{d.number}. {d.danger}</b><Pill area={d.open ? 'store' : d.tested ? 'money' : 'day'}>{d.open ? 'Not finished' : d.tested ? 'Tested by us' : 'No test'}</Pill></div><p className="mt-1 break-words">{d.answer}</p><p className="mt-1 break-words text-mute">{d.state}</p><Button quiet className={`mt-2 ${small}`} aria-label={`Not safe enough: danger ${d.number}`} onClick={() => onPick(d)}>Not safe enough</Button></li>)}</ul>
                {found.length > many && <Button quiet className="mt-3" onClick={() => setMany(many + SHOWN)}>Show more</Button>}</>}
        </Card>
    );
}
