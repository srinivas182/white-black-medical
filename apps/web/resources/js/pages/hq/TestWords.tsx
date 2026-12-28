import { betterWords, isBetter, rate, stuckWhys, textStates, whatIsNew, type TextBoard, type TextRow, type TextState } from '@bwm/domain/test-words';
import { share } from '@bwm/domain/words';
import { router, useForm } from '@inertiajs/react';
import { BadgeCheck, CircleHelp, ClipboardPen, Copy, ExternalLink, Hourglass, Pencil, Search, Undo2, UserPlus } from 'lucide-react';
import { useState } from 'react';
import { BarList, ChartCard, LineChart } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { day } from '@/kit/money';
import { chip } from '@/kit/passport';
import { Chips, small, taken, WordsForm, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

const looks = { asked: ['support', ClipboardPen], wait: ['day', Hourglass], signed: ['money', BadgeCheck] } as const;
interface Door { link: string; code: string; name: string }

function Write({ r, most, onDone }: { r: TextRow; most: number; onDone: () => void }) {
    const signed = r.state === 'signed';
    const form = useForm({ about: r.next?.about ?? r.about, why: r.next?.why ?? r.why, mark: r.next?.mark ?? r.mark, old: (signed ? '' : 'stay') as 'stay' | 'wrong' | '' });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/hq/test-words/${r.key}`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            {([['about', 'What does it look at?'], ['why', 'What is it for?']] as const).map(([k, label]) => <Field key={k} label={label} htmlFor={`${k}-${r.key}`} error={form.errors[k]}><textarea id={`${k}-${r.key}`} rows={3} maxLength={most} value={form.data[k]} onChange={(e) => { form.setData(k, e.target.value); form.clearErrors(k); }} /></Field>)}
            {signed && <Chips label="And the old words?" options={[['stay', 'They are right. Patients read them until a doctor signs the new ones'], ['wrong', 'They are wrong. Take them away now']]} value={form.data.old} onPick={(old) => { form.setData('old', old); form.clearErrors('old'); }} error={form.errors.old} />}
            <p className="text-mute">No range, no illness of the reader and no advice. A doctor signs new words, and native speakers read them again in each language.</p>
            <div className="flex flex-wrap gap-2.5"><Button type="submit" disabled={form.processing}>Save as a draft</Button><Button quiet onClick={onDone}>Back</Button></div>
        </form>
    );
}

const Fresher = ({ old, now }: { old: string; now: string }) => <>{whatIsNew(old, now).map((p, i) => (p.fresh ? <mark key={i} className="rounded bg-[#d9f5e4] px-1">{p.text} </mark> : <span key={i}>{p.text} </span>))}</>;

/** Did the new words help? With few readers nobody knows, and we say so. */
function Before({ c, enough }: { c: NonNullable<TextRow['compare']>; enough: number }) {
    const say = isBetter(c.now, c.before, enough);
    return <div className="mt-3 rounded-2xl bg-k-tint p-3"><p><b>{betterWords[say]}</b></p><p className="text-mute">{say === 'few' ? `${c.now.opened} people opened a result with these words, ${c.before.opened} with the ones before. We compare from ${enough} each.` : `Not understood: ${rate(c.now)} of 100 now, ${rate(c.before)} of 100 before.`}</p></div>;
}

function Text({ r, b }: { r: TextRow; b: TextBoard }) {
    const [open, setOpen] = useState<'write' | 'back' | null>(null);
    const [area, icon] = looks[r.state];
    return (
        <li className="rounded-2xl border-[1.5px] border-line p-3.5" data-testid="text">
            <div className="flex flex-wrap items-start justify-between gap-2"><h3 className="min-w-0 text-xl break-words">{r.title}</h3><Pill area={area} icon={icon}>{textStates[r.state]}</Pill></div>
            {r.also.length > 0 && <p className="text-mute">Also called {r.also.join(', ')}</p>}
            <p className="mt-2 text-lg break-words">{r.about}</p><p className="mt-1 break-words">{r.why}</p>
            {r.asked && <p className="mt-2 rounded-xl bg-[#fdecef] p-3 break-words"><b>{r.by} asks: </b>{r.asked}</p>}
            {r.next && <div data-testid="next" className="mt-3 rounded-2xl border-[1.5px] border-dashed border-k p-3.5 break-words"><b>New words, not signed yet</b><p className="mt-1 text-lg"><Fresher old={r.about} now={r.next.about} /></p><p className="mt-1"><Fresher old={r.why} now={r.next.why} /></p>{r.next.asked && <p className="mt-2 rounded-xl bg-[#fdecef] p-3"><b>A doctor asks: </b>{r.next.asked}</p>}<p className="mt-2 text-mute">Patients read the words above until a doctor has signed these.</p></div>}
            {r.compare && <Before c={r.compare} enough={b.enough} />}
            {r.state === 'signed' && <p className="mt-2 text-mute">Signed by {r.by}, {r.number}, {day(r.at!)}</p>}
            {r.stuck > 0 && <p className="mt-2 flex items-start gap-2 font-semibold"><CircleHelp size={20} aria-hidden className="mt-0.5 shrink-0" />{r.stuck} did not understand it: {Object.entries(r.stuckWhy).map(([why, n]) => `${why.toLowerCase()} (${n})`).join(', ')}</p>}
            {open === 'write' ? <Write r={r} most={b.most} onDone={() => setOpen(null)} /> : open === 'back' ? <WordsForm path={`/hq/test-words/${r.key}/back`} label="What is wrong?" button="Take it back" more={{ mark: r.mark }} onDone={() => setOpen(null)} /> : (
                <div className="mt-2.5 flex flex-wrap items-center gap-2.5"><Button quiet icon={Pencil} className={small} aria-label={`Change ${r.title}`} onClick={() => setOpen('write')}>Change</Button>{r.state === 'signed' && <Button quiet icon={Undo2} className={small} aria-label={`Take back ${r.title}`} onClick={() => setOpen('back')}>Take back</Button>}
                    <a href={r.source} target="_blank" rel="noreferrer" aria-label={`Source of ${r.title}`} className="inline-flex min-h-11 items-center gap-1.5 font-semibold underline underline-offset-4">Source<ExternalLink size={16} aria-hidden /></a></div>
            )}
        </li>
    );
}

function Fresh({ d }: { d: Door }) {
    const [copied, setCopied] = useState(false);
    return (
        <section role="region" aria-label="Link and code" className="mb-4 rounded-3xl border-2 border-k bg-white p-4"><p className="text-lg"><b>For {d.name}. We show this once.</b></p>
            <ol className="mt-3 grid gap-3"><li><b>1. Send the link.</b><span className="mt-1 block rounded-2xl bg-k-tint p-3 break-all">{d.link}</span><Button quiet icon={Copy} className={`mt-2 ${small}`} onClick={() => void navigator.clipboard?.writeText(d.link).then(() => setCopied(true))}>{copied ? 'Copied' : 'Copy the link'}</Button></li><li><b>2. Say the code on the phone.</b> Never in the same message.<span className="num mt-1 block font-head text-3xl font-bold tracking-wider">{d.code}</span></li></ol></section>
    );
}

function Invite({ b }: { b: TextBoard }) {
    const form = useForm({ kind: 'doctor' as 'doctor' | 'speaker', name: '', number: '', looked: false, lang: b.choices[0]?.key ?? '' });
    const { data, errors } = form;
    const set = <K extends keyof typeof data>(k: K, v: (typeof data)[K]) => { form.setData((d) => ({ ...d, [k]: v })); form.clearErrors(k); };
    return (
        <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post('/hq/test-words/readers', { onSuccess: (p) => { if (taken(p)) form.reset(); } }); }}>
            <Chips label="Who reads?" options={[['doctor', 'A doctor'], ['speaker', 'A native speaker']]} value={data.kind} onPick={(k) => set('kind', k)} error={errors.kind} />
            <Field label="First and last name" htmlFor="i-name" error={errors.name}><input id="i-name" maxLength={80} autoComplete="off" value={data.name} onChange={(e) => set('name', e.target.value)} /></Field>
            {data.kind === 'doctor' ? <>
                <Field label="Registration number" htmlFor="i-number" error={errors.number}><input id="i-number" maxLength={30} autoComplete="off" value={data.number} onChange={(e) => set('number', e.target.value)} /></Field>
                <div><label className="flex min-h-12 cursor-pointer items-center gap-3"><input type="checkbox" className="!min-h-0 !size-6 shrink-0" checked={data.looked} onChange={(e) => set('looked', e.target.checked)} />I found this doctor in the public register today</label>{wrong(errors.looked)}</div>
            </> : <Field label="Language" htmlFor="i-lang" error={errors.lang}><select id="i-lang" value={data.lang} onChange={(e) => set('lang', e.target.value)}>{b.choices.map((c) => <option key={c.key} value={c.key}>{c.title}</option>)}</select></Field>}
            <Button type="submit" icon={UserPlus} disabled={form.processing}>Make a link and a code</Button>
        </form>
    );
}

/** What common tests look at: written by us, signed by a doctor, read by native speakers, made better by patients. */
export default function TestWords({ page: b, invited, ...frame }: HqFrame & { page: TextBoard; invited: Door | null }) {
    const [state, setState] = useState<TextState | 'stuck' | ''>('');
    const [find, setFind] = useState(() => new URLSearchParams(typeof window === 'undefined' ? '' : window.location.search).get('find') ?? '');
    const [group, setGroup] = useState('');
    const [most, setMost] = useState(12);
    const words = find.trim().toLowerCase();
    const rows = b.rows.filter((r) => (state === '' || (state === 'stuck' ? r.stuck > 0 : r.state === state)) && (group === '' || r.group === group) && (words === '' || [r.title, ...r.also].some((x) => x.toLowerCase().includes(words))));
    const n = b.numbers;
    const pick = (s: typeof state) => { setState(s); setMost(12); };
    const stuck = [...b.rows].filter((r) => r.stuck > 0).sort((x, y) => y.stuck - x.stuck).slice(0, 6);
    return (
        <HqShell at="tests" title="Words about tests" frame={frame}>
            {invited && <Fresh d={invited} />}
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{n.signed === n.all ? 'A doctor has signed all of them' : `A doctor has signed ${n.signed} of ${n.all}`}</h2><p className="mt-1 max-w-[62ch] text-lg">{b.test ? 'This is a test system: patients in it see drafts too, and the page says so. A yes that is given here does not count on the live system.' : 'Patients see only what a registered doctor has signed, word for word.'}</p></section>
            <Tiles tiles={[
                { area: 'money', icon: BadgeCheck, value: `${n.signed}`, label: 'Signed', note: `${share(n.signed, n.all)}% of ${n.all}` }, { area: 'day', icon: Hourglass, value: `${n.wait}`, label: 'Wait for a doctor', note: 'New or changed' },
                { area: 'support', icon: ClipboardPen, value: `${n.asked}`, label: 'Write again', note: 'A doctor said no' }, { area: 'store', icon: CircleHelp, value: `${n.stuck}`, label: 'Not understood', note: 'Taps of patients on these words' },
            ]} />
            <div className="mt-4 grid items-start gap-4 xl:grid-cols-[1.6fr_1fr]">
                <Card title="Texts" note={`${rows.length} of ${n.all}`}>
                    <div className="relative mb-3"><label htmlFor="t-find" className="sr-only">Find a test</label><Search size={20} aria-hidden className="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-mute" /><input id="t-find" type="search" className="!pl-11" placeholder="Find a test" value={find} onChange={(e) => { setFind(e.target.value); setMost(12); }} /></div>
                    <div role="group" aria-label="Which ones" className="mb-3 flex flex-wrap gap-2">{([['', 'All'], ['asked', 'Write again'], ['wait', 'Wait'], ['signed', 'Signed'], ['stuck', 'Not understood']] as [typeof state, string][]).map(([k, t]) => <button key={k} type="button" aria-pressed={state === k} className={chip(state === k)} onClick={() => pick(k)}>{t}</button>)}</div>
                    <div className="mb-4"><label htmlFor="t-group" className="mb-1 block font-semibold">About</label><select id="t-group" value={group} onChange={(e) => { setGroup(e.target.value); setMost(12); }}><option value="">Everything</option>{Object.entries(b.groups).map(([k, t]) => <option key={k} value={k}>{t}</option>)}</select></div>
                    {rows.length ? <ul className="grid gap-3">{rows.slice(0, most).map((r) => <Text key={`${r.key}${r.mark}${r.state}`} r={r} b={b} />)}</ul> : <p>Nothing here.</p>}
                    {rows.length > most && <Button quiet className="mt-3 w-full" onClick={() => setMost(most + 12)}>Show {Math.min(12, rows.length - most)} more</Button>}
                </Card>
                <div className="grid gap-4">
                    <Card title="Ask somebody to read" note="No account. A link, and a code that goes another way"><Invite b={b} />
                        {b.readers.length > 0 && <ul className="mt-4 grid gap-2">{b.readers.map((r) => <li key={r.id} className="flex items-start justify-between gap-3 border-t border-line pt-2"><span className="min-w-0 break-words"><b>{r.name}</b><span className="block text-mute">{r.kind === 'doctor' ? r.number : r.lang}, {r.read} read{r.open ? `, open until ${day(r.until)}` : ', closed'}</span></span>{r.open && <Button quiet className={small} aria-label={`Close the page of ${r.name}`} onClick={() => router.post(`/hq/test-words/readers/${r.id}/stop`, {}, { preserveScroll: true })}>Close</Button>}</li>)}</ul>}
                    </Card>
                    <Card title="In each language" note="Checked by two native speakers. The rest stays English"><BarList max={100} format={(x) => `${x}%`} rows={b.langs.map((l) => ({ name: l.title, value: share(l.checked, l.all), note: `${l.checked} of ${l.all}` }))} /></Card>
                    <Card title="Not understood most" note={`Patients tap one of ${Object.keys(stuckWhys).length} reasons. No names`}>{stuck.length ? <BarList rows={stuck.map((r) => ({ name: r.title, value: r.stuck }))} /> : <p>Nobody has said so.</p>}</Card>
                    <ChartCard title="Per week" note="Last 8 weeks" first="Week from" labels={b.weeks.labels} series={[{ name: 'Signed', values: b.weeks.signed }, { name: 'Not understood', values: b.weeks.stuck }]}><LineChart label="Signed and not understood per week" labels={b.weeks.labels} series={[{ name: 'Signed', values: b.weeks.signed }, { name: 'Not understood', values: b.weeks.stuck }]} /></ChartCard>
                    <Card title="Where they come from"><p>Our own words, after reading {b.sourceName} on {day(b.readOn)}. We copied no text, and that library has not checked ours.</p><p className="mt-2">Not written yet: {b.missing.join(', ')}.</p></Card>
                </div>
            </div>
        </HqShell>
    );
}
