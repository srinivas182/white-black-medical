import { askWords, byGroup, cameWords, casesFirst, stepOf, type TrialCase, type TrialPage } from '@bwm/domain/claim-trial';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, BadgeCheck, CircleCheckBig, CircleX, ClipboardCheck, Landmark, Play, Printer, Timer } from 'lucide-react';
import { useState } from 'react';
import { BarList } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { when } from '@/kit/lab';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import { Chips, small, taken, WordsForm, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

const box = '!size-6 !min-h-0 shrink-0';
const heads = {
    run: ['Run the trial first', 'Each case goes to the switch, and we write down what comes back.'], repair: ['Some cases did not pass', 'They stand first below. Repair them, and run the trial again.'],
    ask: ['Every case passed', 'Now the switch has to say yes. Print the paper for them.'], open: ['The switch said yes', 'Now open the medical aids, one by one.'], on: ['Claims can go', 'Only to the medical aids that are open below.'],
} as const;

/** One case: what we want, what came, and the messages word for word. */
function Case({ c }: { c: TrialCase }) {
    return (
        <li className={`rounded-2xl border-[1.5px] p-3.5 ${c.good ? 'border-line' : 'border-bad bg-[#fff5f6]'}`}>
            <div className="flex items-start gap-3">{c.good ? <CircleCheckBig size={24} aria-hidden className="mt-0.5 shrink-0 text-good" /> : <CircleX size={24} aria-hidden className="mt-0.5 shrink-0 text-bad" />}
                <div className="min-w-0 flex-1"><b className="font-head text-lg break-words">{c.title}</b><span className="block text-mute">{c.good ? 'Passed' : 'Did not pass'}. {c.wants}.</span>{c.why && <span className="block font-semibold">{c.why}</span>}</div></div>
            <details className="mt-1"><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">Messages: {c.title}</summary>
                <ol className="grid gap-3">{c.steps.map((s, i) => <li key={i} className="min-w-0"><b>{i + 1}. {askWords(s.ask)}</b><span className="block break-words">{cameWords(s.came)}</span>
                    <pre tabIndex={0} aria-label={`Message ${i + 1} of ${c.title}`} className="mt-1 max-h-60 overflow-auto rounded-xl bg-k-tint p-3 text-sm">{JSON.stringify({ sent: s.sent, came: s.came }, null, 1)}</pre></li>)}</ol></details>
        </li>
    );
}

function CertificateForm({ p }: { p: TrialPage }) {
    const form = useForm({ service: p.service, person: '', number: '', day: '', until: '', seen: false });
    const put = <K extends keyof typeof form.data>(k: K, v: (typeof form.data)[K]) => { form.setData((d) => ({ ...d, [k]: v })); form.clearErrors(k); };
    return (
        <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post('/hq/switch-trial/certificates', { preserveScroll: true }); }}>
            <div className="grid gap-3 sm:grid-cols-2"><Field label="Who said yes at the switch?" htmlFor="cert-person" error={form.errors.person}><input id="cert-person" maxLength={80} autoComplete="off" value={form.data.person} onChange={(e) => put('person', e.target.value)} /></Field>
                <Field label="Number of the certificate" htmlFor="cert-number" error={form.errors.number}><input id="cert-number" maxLength={60} autoComplete="off" value={form.data.number} onChange={(e) => put('number', e.target.value)} /></Field>
                <Field label="Day on it" htmlFor="cert-day" error={form.errors.day}><input id="cert-day" type="date" max={p.today} value={form.data.day} onChange={(e) => put('day', e.target.value)} /></Field>
                <Field label="It counts until" unit="if it ends" htmlFor="cert-until" error={form.errors.until}><input id="cert-until" type="date" value={form.data.until} onChange={(e) => put('until', e.target.value)} /></Field></div>
            <div><label className="flex min-h-11 items-center gap-3"><input type="checkbox" className={box} checked={form.data.seen} onChange={(e) => put('seen', e.target.checked)} /><span>I hold the certificate in my hand</span></label>{wrong(form.errors.seen)}</div>
            <Button type="submit" className="min-h-14 sm:justify-self-start" disabled={form.processing}>Write it down</Button>
        </form>
    );
}

function Aids({ p }: { p: TrialPage }) {
    const form = useForm({ service: p.service, scheme: '' });
    const [shut, setShut] = useState('');
    return (
        <Card area="centres" title="Open medical aids" note="Each one is opened by a person, after it was tried side by side" className="mt-4">
            {p.aids.length === 0 ? <p>None. Centres send every claim by hand, as before.</p> : <ul className="grid gap-2.5 lg:grid-cols-2">{p.aids.map((a) => <li key={a.id} className="rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-center justify-between gap-3"><span className="min-w-0"><b className="font-head text-lg break-words">{a.scheme}</b><span className="block text-mute">Since {when(a.at)}, by {a.by}</span></span>{p.decides && shut !== a.id && <Button quiet className={small} aria-label={`Close ${a.scheme}`} onClick={() => setShut(a.id)}>Close</Button>}</div>
                {shut === a.id && <WordsForm path={`/hq/switch-trial/aids/${a.id}/stop`} label="Why do you close it?" button="Close it" onDone={() => setShut('')} />}</li>)}</ul>}
            {p.decides && p.certificate && <form noValidate className="mt-3 flex flex-wrap items-end gap-3" onSubmit={(e) => { e.preventDefault(); form.post('/hq/switch-trial/aids', { preserveScroll: true, onSuccess: (x) => { if (taken(x)) form.setData('scheme', ''); } }); }}>
                <div className="min-w-56 flex-1"><Field label="Name of the medical aid" unit="as centres write it" htmlFor="aid-name" error={form.errors.scheme}><input id="aid-name" maxLength={80} autoComplete="off" value={form.data.scheme} onChange={(e) => { form.setData('scheme', e.target.value); form.clearErrors(); }} /></Field></div><Button type="submit" quiet className="max-sm:w-full" disabled={form.processing}>Open it</Button></form>}
        </Card>
    );
}

/** From the first trial to the first real claim. We cannot give ourselves a certificate, and this page says so. */
export default function SwitchTrial({ page: p, ...frame }: HqFrame & { page: TrialPage }) {
    const [busy, setBusy] = useState(false);
    const [stop, setStop] = useState(false);
    const [only, setOnly] = useState('all');
    const step = stepOf(p);
    const [title, text] = !p.real && step === 'ask' ? ['Every case passed here', 'This is our own test switch. It proves our program, and it is no certificate. No real switch is chosen yet.'] : heads[step];
    const groups = p.last ? byGroup(p.last.cases) : [];
    const cases = p.last ? casesFirst(p.last.cases).filter((c) => only === 'all' || c.group === only) : [];
    const c = p.certificate;
    return (
        <HqShell at="links" title="Trial of the switch" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/hq/claims-links')}>Claims links</Button></div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{p.service ? title : 'No switch is chosen yet'}</h2><p className="mt-1 text-lg">{p.service ? text : 'The owner needs a contract with a switch first. Then its cases run here.'}</p></div>
                {p.service && <Button icon={Play} className="min-h-14 max-sm:w-full" disabled={busy} onClick={() => router.post('/hq/switch-trial', { service: p.service }, { onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>{busy ? 'It runs' : 'Run every case'}</Button>}
            </section>
            {p.services.length > 1 && <div className="mt-4"><Chips label="Which switch?" options={p.services.map((s) => [s.key, s.title])} value={p.service} onPick={(k) => router.get('/hq/switch-trial', { switch: k })} /></div>}
            <Tiles tiles={[{ area: 'money', icon: ClipboardCheck, value: p.last ? `${p.last.good} of ${p.last.cases.length}` : '0', label: 'Cases passed' }, { area: 'control', icon: BadgeCheck, value: c ? 'Yes' : 'No', label: 'Certificate', note: c ? c.number : p.real ? 'The switch gives it' : 'No real switch yet' }, { area: 'centres', icon: Landmark, value: String(p.aids.length), label: 'Open medical aids' }, { area: 'day', icon: Timer, value: p.last ? day(p.last.at.slice(0, 10)) : 'Never', label: 'Last trial', note: p.last ? `By ${p.last.by}` : undefined }]} />
            {p.last && <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.6fr_1fr]">
                <Card title="Every case" note="Only made-up people. Open one to see the messages">
                    <div className="mb-3"><Chips label="Which ones" options={[['all', 'All'], ...groups.map((g): [string, string] => [g.name, g.name])]} value={only} onPick={setOnly} /></div>
                    <ul aria-label="Cases" className="grid gap-2.5">{cases.map((x) => <Case key={x.key} c={x} />)}</ul>
                </Card>
                <div className="grid min-w-0 gap-4">
                    <Card title="Passed, by kind"><BarList max={100} format={(v) => `${v}%`} rows={groups.map((g) => ({ name: g.name, value: Math.round((g.good / g.many) * 100), note: `${g.good} of ${g.many}` }))} /></Card>
                    <Card area="control" title="Paper for the switch" note="Each case with its messages"><Button quiet icon={Printer} className="max-sm:w-full" onClick={() => router.visit(`/hq/switch-trial/${p.last?.id}/paper`)}>Open the paper</Button></Card>
                </div>
            </div>}
            <Card area={c ? 'money' : 'day'} title="Certificate" note="Only the switch can give it. We only copy it" className="mt-4">
                {c ? <><p className="text-lg break-words"><b>{c.number}</b>, {day(c.day)}{c.until && `, until ${day(c.until)}`}. {c.person} said yes. Written down by {c.by}.</p>{p.decides && (stop ? <WordsForm path={`/hq/switch-trial/certificates/${c.id}/stop`} label="Why does it end? Nothing goes to this switch after that" button="End it now" onDone={() => setStop(false)} /> : <Button quiet className={`mt-3 ${small}`} onClick={() => setStop(true)}>End it</Button>)}</>
                    : !p.real ? <p>There is none, and our own test switch can never give one. When the owner has chosen a switch, its people try our program and give a day and a number. Until then no claim of a real patient can leave.</p>
                        : !p.decides ? <p>None yet. A super admin writes it down.</p> : step === 'ask' ? <CertificateForm p={p} /> : <p>First every case has to pass.</p>}
                {p.old.length > 0 && <ul aria-label="Certificates before" className="mt-3 grid gap-2">{p.old.map((o) => <li key={o.id} className="border-t border-line pt-2 break-words"><b>{o.number}</b>, {day(o.day)}. {o.stopped ? `Ended ${when(o.stopped)} by ${o.stoppedBy}: ${o.why}` : 'Its time is over.'}</li>)}</ul>}
            </Card>
            {p.real && <Aids p={p} />}
            <Card title="Trials before" note="Nobody can change them" className="mt-4"><List rows={p.before} id={(r) => r.id} caption="Trials before" empty="None yet." columns={[
                { title: 'Day', cell: (r) => <b>{when(r.at)}</b> }, { title: 'Passed', cell: (r) => <Pill area={r.good === r.cases ? 'money' : 'support'}>{r.good} of {r.cases}</Pill> }, { title: 'By', cell: (r) => r.by }, { title: 'Program', cell: (r) => r.version },
                { title: '', right: true, cell: (r) => <Button quiet className={small} aria-label={`Paper of ${when(r.at)}`} onClick={() => router.visit(`/hq/switch-trial/${r.id}/paper`)}>Paper</Button> },
            ]} /></Card>
        </HqShell>
    );
}
