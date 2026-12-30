import { formWho, localHead, lookResults, registerSays, waitsForLook, type LocalRulesPage, type LookResult, type RegisterRow } from '@bwm/domain/local-rules';
import { useForm } from '@inertiajs/react';
import { BadgeCheck, ExternalLink, FileCheck2, Lock, Search, UserRoundX } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard } from '@/kit/charts';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

function Look({ r, p, onDone }: { r: RegisterRow; p: LocalRulesPage; onDone: () => void }) {
    const form = useForm({ result: '' as LookResult | '', number: r.number, how: '', words: '', on: p.today, until: '' });
    const id = (k: string) => `${k}-${r.id}`;
    const put = (k: 'number' | 'how' | 'words' | 'on' | 'until', v: string) => { form.setData(k, v); form.clearErrors(k); };
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/local-rules/people/${r.id}`, { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            {p.council.link && <a href={p.council.link} target="_blank" rel="noreferrer" className="inline-flex min-h-11 items-center gap-2 font-semibold underline underline-offset-4">Open the page of the {p.council.name}<ExternalLink size={18} aria-hidden /></a>}
            <Chips label="What stood there?" options={Object.entries(lookResults) as [LookResult, string][]} value={form.data.result} onPick={(v) => { form.setData('result', v); form.clearErrors(); }} error={form.errors.result} />
            {form.data.result !== 'none' && <Field label="Number" unit={`for example ${p.council.example}`} htmlFor={id('n')} error={form.errors.number}><input id={id('n')} maxLength={40} autoComplete="off" value={form.data.number} onChange={(e) => put('number', e.target.value)} /></Field>}
            <Field label="How did you look?" unit="page, phone or letter" htmlFor={id('h')} error={form.errors.how}><input id={id('h')} maxLength={120} autoComplete="off" value={form.data.how} onChange={(e) => put('how', e.target.value)} /></Field>
            {form.data.result !== 'yes' && form.data.result !== '' && <Field label="What stood there, in short?" htmlFor={id('w')} error={form.errors.words}><input id={id('w')} maxLength={300} autoComplete="off" value={form.data.words} onChange={(e) => put('words', e.target.value)} /></Field>}
            <div className="grid gap-3 sm:grid-cols-2"><Field label="Day on which you looked" htmlFor={id('o')} error={form.errors.on}><input id={id('o')} type="date" max={p.today} value={form.data.on} onChange={(e) => put('on', e.target.value)} /></Field>
                <Field label="Counts until (you can leave it empty)" htmlFor={id('u')} error={form.errors.until}><input id={id('u')} type="date" value={form.data.until} onChange={(e) => put('until', e.target.value)} /></Field></div>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="flex-1 sm:flex-none" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

/** What the own country asks for. Nothing of it is a rule of ours. */
export default function LocalRules({ page: p, ...frame }: CentreFrame & { page: LocalRulesPage }) {
    const [open, setOpen] = useState('');
    const [all, setAll] = useState(false);
    const head = localHead(p);
    const people = p.people ?? [];
    const waits = people.filter(waitsForLook).length;
    const shown = all ? people : people.slice(0, 8);
    const states = [{ name: 'In the register', value: people.filter((r) => ['ok', 'soon', 'limits'].includes(r.state)).length }, { name: 'To look up', value: waits }, { name: 'No register for this work', value: people.filter((r) => r.state === 'none').length }];
    return (
        <CentreShell at={p.people ? 'team' : 'patients'} title={`Rules of ${p.country}`} frame={frame}>
            <section data-area={people.some((r) => r.state === 'no') ? 'store' : waits ? 'day' : 'money'} className="hero rounded-3xl p-5 lg:p-7">{p.pilot && <p className="font-semibold">First practice in {p.country}</p>}<h2 className="text-3xl break-words">{head.title}</h2><p className="mt-1 max-w-[62ch] text-lg">{head.text}</p></section>
            <Tiles tiles={[
                { area: waits ? 'day' : 'money', icon: UserRoundX, value: p.people ? String(waits) : 'Not shown', label: 'To look up', note: p.people ? `Of ${people.length} ${people.length === 1 ? 'person' : 'people'}` : 'The practice manager sees it' }, { area: 'support', icon: FileCheck2, value: String(p.forms.length), label: 'Papers to use' },
                { area: 'centres', icon: BadgeCheck, value: String(p.papers), label: 'Papers signed' }, { area: 'store', icon: Lock, value: String(p.shut.length), label: 'Functions closed', note: p.shut.length ? 'Rules are missing' : 'All rules are written' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                <div className="grid min-w-0 gap-4">
                    {p.people && <Card title={`Numbers at the ${p.council.name}`} note="Look there yourself. We have no line to the register, and a colleague looks, not the person">
                        {people.length === 0 ? <p>Nobody here needs a number.</p> : <ul className="grid gap-3">{shown.map((r) => { const s = registerSays[r.state]; return (
                            <li key={r.id} data-testid="register" className={`rounded-2xl border-[1.5px] p-3.5 ${waitsForLook(r) ? 'border-warn bg-[#fffaf0]' : 'border-line'}`}>
                                <div className="flex flex-wrap items-center gap-2"><b className="min-w-0 flex-1 basis-40 font-head text-lg break-words">{r.name}</b><Pill area={s.area}>{s.words}</Pill></div>
                                <p className="text-mute">{r.work}{r.number && `, ${r.number}`}</p>
                                {r.last && <p className="break-words">{lookResults[r.last.result]}{r.last.until && `, until ${day(r.last.until)}`}. {r.last.words && `${r.last.words}. `}<span className="text-mute">{r.last.alone ? 'Typed by the person, because nobody else could look,' : `${r.last.by} looked`} on {day(r.last.on)}, {r.last.how}</span></p>}
                                {r.mine ? <p className="mt-1 text-mute">A colleague has to look up your number.</p> : open === r.id ? <Look r={r} p={p} onDone={() => setOpen('')} /> : <Button quiet={!waitsForLook(r)} icon={Search} className={`${small} mt-2.5`} aria-label={`${r.last ? 'Look again' : 'Look up'}: ${r.name}`} onClick={() => setOpen(r.id)}>{r.last ? 'I have looked again' : 'I have looked'}</Button>}
                            </li>); })}</ul>}
                        {!all && people.length > 8 && <Button quiet className="mt-3 w-full" onClick={() => setAll(true)}>Show all {people.length}</Button>}
                    </Card>}
                    <Card area="support" title={`Papers that ${p.country} asks for`} note="You write them in the file of a patient, under Papers of the country">{p.forms.length === 0 ? <p>None yet. Does your country ask for one? Tell us under Help, with a copy without names.</p> : <ul className="grid gap-3">{p.forms.map((f) => <li key={f.id} className="border-b border-line pb-3 last:border-0 last:pb-0"><b className="font-head text-lg break-words">{f.title}</b><p>Signed by: {formWho[f.who].toLowerCase()}</p><p className="text-mute break-words">{f.source}. Read by a {f.expert}, {day(f.on)}</p></li>)}</ul>}</Card>
                </div>
                <div className="grid min-w-0 gap-4">
                    {p.pilot && <Card area="centres" title="Your first weeks" note="You are the first here. We stand beside you"><dl className="grid gap-2">{([['First visit', p.pilot.visit ? day(p.pilot.visit) : 'Not yet'], ['Visits done', String(p.pilot.visits)], ['Who of us cares', p.pilot.care ?? 'Nobody is named yet'], ['Next talk', p.pilot.next ? day(p.pilot.next) : 'No day yet']] as const).map(([k, v]) => <div key={k} className="flex flex-wrap justify-between gap-x-3 border-b border-line pb-2 last:border-0"><dt className="text-mute">{k}</dt><dd className="font-semibold break-words">{v}</dd></div>)}</dl></Card>}
                    {people.length > 0 && <ChartCard title="Who is in the register" note="As written down here" first="State" labels={states.map((s) => s.name)} series={[{ name: 'People', values: states.map((s) => s.value) }]}><BarList rows={states} /></ChartCard>}
                    <Card area="store" title="Closed in your country" note="Nobody has written the rules of your country for these. Until then, work as you do now">{p.shut.length ? <ul className="grid list-disc gap-1.5 pl-5">{p.shut.map((s) => <li key={s} className="break-words">{s}</li>)}</ul> : <p>None. Everything can be used.</p>}</Card>
                </div>
            </div>
        </CentreShell>
    );
}
