import { newKey } from '@bwm/domain/bill';
import { money } from '@bwm/domain/place';
import { askWays, firstNow, givenLook, untilEnd, type AskWay, type CaseAskRow, type CaseFile, type CaseMake, type CaseSaid } from '@bwm/domain/stay-cases';
import { estimateSum, stayUnits } from '@bwm/domain/stay-prices';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Coins, FileText, MessagesSquare, Printer, Send, Stethoscope } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { at, Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { day, daysIn } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken, WordsForm, wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

type Does = '' | 'ask' | 'need' | 'paper' | 'costs' | 'talk';
const ways = Object.entries(askWays) as [AskWay, string][];
const states = { asked: 'Asked', yes: 'Yes', part: 'Yes, for a part', no: 'No' } as const;

function Ask({ f, onDone }: { f: CaseFile; onDone: () => void }) {
    const form = useForm<{ way: AskWay | ''; until: string; who: string; number: string; words: string; key: string }>({ way: '', until: '', who: '', number: '', words: '', key: newKey() });
    const text = (k: 'who' | 'number', label: string, unit: string, most: number) => <Field label={label} unit={unit} htmlFor={`ask-${k}`} error={form.errors[k]}><input id={`ask-${k}`} maxLength={most} autoComplete="off" value={form.data[k]} onChange={(e) => { form.setData(k, e.target.value); form.clearErrors(k); }} /></Field>;
    return (
        <Card area="centres" title="I have asked for more days" note="The program sends nothing. Write down what you did" className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/stays/${f.id}/case/asks`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
                <Chips label="How did you ask?" options={ways} value={form.data.way} onPick={(v) => { form.setData('way', v); form.clearErrors('way'); }} error={form.errors.way} />
                <div className="grid gap-4 sm:grid-cols-3"><Field label="Until which day?" htmlFor="ask-until" error={form.errors.until}><input id="ask-until" type="date" min={f.today} value={form.data.until} onChange={(e) => { form.setData('until', e.target.value); form.clearErrors('until'); }} /></Field>{text('who', 'With whom?', 'can stay empty', 80)}{text('number', 'Number of the call or message', 'can stay empty', 40)}</div>
                <Field label="Why are more days needed?" unit="as the doctor said it" htmlFor="ask-words" error={form.errors.words}><textarea id="ask-words" rows={2} maxLength={500} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
            </form>
        </Card>
    );
}

function Answer({ f, a, onDone }: { f: CaseFile; a: CaseAskRow; onDone: () => void }) {
    const form = useForm<{ state: 'yes' | 'part' | 'no' | ''; until: string; days: string; number: string; who: string; words: string; place: string; next: string; nextDay: string; key: string }>({ state: '', until: '', days: '', number: '', who: a.who ?? '', words: '', place: '', next: '', nextDay: '', key: newKey() });
    const d = form.data;
    const field = (k: 'days' | 'number' | 'who' | 'place' | 'next', label: string, unit: string, most: number) => <Field label={label} unit={unit} htmlFor={`ans-${k}`} error={form.errors[k]}><input id={`ans-${k}`} inputMode={k === 'days' ? 'numeric' : undefined} maxLength={most} autoComplete="off" value={d[k]} onChange={(e) => { form.setData(k, e.target.value); form.clearErrors(k); }} /></Field>;
    const date = (k: 'until' | 'nextDay', label: string) => <Field label={label} htmlFor={`ans-${k}`} error={form.errors[k]}><input id={`ans-${k}`} type="date" value={d[k]} onChange={(e) => { form.setData(k, e.target.value); form.clearErrors(k); }} /></Field>;
    return (
        <form noValidate className="grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.transform((x) => ({ ...x, until: x.until || null, days: x.days || null, nextDay: x.nextDay || null })); form.post(`/centre/stays/${f.id}/case/asks/${a.id}/answer`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Chips label="What did the medical aid say?" options={[['yes', 'Yes'], ['part', 'Yes, for a part'], ['no', 'No']] as ['yes' | 'part' | 'no', string][]} value={d.state} onPick={(v) => { form.setData('state', v); form.clearErrors(); }} error={form.errors.state} />
            {(d.state === 'yes' || d.state === 'part') && <><div className="grid gap-4 sm:grid-cols-3">{date('until', 'Given until which day?')}{field('days', 'Or: how many days in all?', 'from the first day on', 3)}{field('place', 'For which kind of ward?', 'can stay empty', 80)}</div><p className="text-mute">Each medical aid counts days in its own way. Ask which day is the last one.</p></>}
            {d.state === 'no' && <><p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>The patient stays as long as the doctors say.</b> A no is about money, not about care.</p><div className="grid gap-4 sm:grid-cols-[2fr_1fr]">{field('next', 'What happens now?', 'for example: our doctor calls their doctor', 300)}{date('nextDay', 'Until when?')}</div></>}
            {d.state !== '' && <><div className="grid gap-4 sm:grid-cols-2">{field('number', 'Number of the answer', 'so it can be proved', 40)}{field('who', 'Who said it?', 'name at the medical aid', 80)}</div>
                <Field label="Their words" unit={d.state === 'no' ? 'the reason that they gave' : 'can stay empty'} htmlFor="ans-words" error={form.errors.words}><textarea id="ans-words" rows={2} maxLength={500} value={d.words} onChange={(e) => form.setData('words', e.target.value)} /></Field></>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write down the answer</Button></div>
        </form>
    );
}

function Need({ f, onDone }: { f: CaseFile; onDone: () => void }) {
    const form = useForm({ doctor: '', words: '', due: f.today, key: newKey() });
    return (
        <Card area="support" title="Ask a doctor" note="It stands under Follow-up of this doctor. The answer comes back here" className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/stays/${f.id}/case/needs`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
                <Chips label="Which doctor?" options={(f.doctors ?? []).map((x) => [x.id, x.name] as [string, string])} value={form.data.doctor} onPick={(v) => { form.setData('doctor', v); form.clearErrors('doctor'); }} error={form.errors.doctor} />
                <div className="grid gap-4 sm:grid-cols-[2fr_1fr]"><Field label="What do you need?" unit="for example: why three more days" htmlFor="need-words" error={form.errors.words}><input id="need-words" maxLength={160} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field><Field label="Until which day?" htmlFor="need-due" error={form.errors.due}><input id="need-due" type="date" min={f.today} value={form.data.due} onChange={(e) => { form.setData('due', e.target.value); form.clearErrors('due'); }} /></Field></div>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Ask this doctor</Button></div>
            </form>
        </Card>
    );
}

function Paper({ f, onDone }: { f: CaseFile; onDone: () => void }) {
    const form = useForm<{ ticked: string[]; words: string; may: boolean; key: string }>({ ticked: [], words: '', may: false, key: newKey() });
    const flip = (k: string) => { form.setData('ticked', form.data.ticked.includes(k) ? form.data.ticked.filter((x) => x !== k) : [...form.data.ticked, k]); form.clearErrors('ticked'); };
    const list = (care: boolean) => f.facts.filter((x) => x.care === care).map((x) => <Tick key={x.key} on={form.data.ticked.includes(x.key)} onFlip={() => flip(x.key)}><span className="block text-mute">{x.label}</span><span className="font-semibold">{daysIn(x.text)}</span></Tick>);
    return (
        <Card area="setup" title="Summary for the medical aid" note="Tick only what they need. Nothing is ticked before" className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/stays/${f.id}/case/papers`); }}>
                <div className="grid gap-2 sm:grid-cols-2">{list(false)}</div>
                {f.facts.some((x) => x.care) && <fieldset><legend className="mb-1.5 font-semibold">About health</legend><div className="grid gap-2">{list(true)}</div></fieldset>}
                {wrong(form.errors.ticked)}
                <Field label="More words" unit="can stay empty. Write no codes that you do not know for sure" htmlFor="paper-words" error={form.errors.words}><textarea id="paper-words" rows={2} maxLength={1000} value={form.data.words} onChange={(e) => form.setData('words', e.target.value)} /></Field>
                <Tick on={form.data.may} onFlip={() => { form.setData('may', !form.data.may); form.clearErrors('may'); }}>The patient knows it, and the medical aid may read this</Tick>{wrong(form.errors.may)}
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={FileText} disabled={form.processing}>Make the paper</Button></div>
            </form>
        </Card>
    );
}

const typed = (cents: number) => String(cents / 100);

function Costs({ f, m, onDone }: { f: CaseFile; m: CaseMake; onDone: () => void }) {
    const first = firstNow(m);
    const [end, setEnd] = useState(f.likely && f.likely >= f.today ? f.likely : '');
    const [now, setNow] = useState(first);
    const [then, setThen] = useState<Record<string, string>>(() => (f.likely && f.likely >= f.today ? untilEnd(m, first, f.today, f.likely) : {}));
    const own = f.aid === null;
    const form = useForm<{ list: string; least: string; most: string; words: string; key: string }>({ list: m.fits ?? '', least: f.costs?.told ? typed(f.costs.told.least) : '', most: f.costs?.told ? typed(f.costs.told.most) : '', words: f.costs?.told?.words ?? 'Doctors who send their own bill.', key: newKey() });
    const [mine, setMine] = useState(!!f.costs?.told);
    const errors = form.errors as Record<string, string | undefined>;
    const list = m.lists.find((l) => l.id === form.data.list);
    const [a, z] = [estimateSum(now, list?.prices ?? {}), estimateSum(end ? then : now, list?.prices ?? {})];
    // Whoever pays alone pays the whole sum. For a medical aid the program does not guess.
    const pays = (k: 'least' | 'most') => (!mine && own && z.total !== null ? typed(z.total) : form.data[k]);
    const clean = (c: Record<string, string>) => Object.fromEntries(Object.entries(c).filter(([, n]) => n.trim() !== '' && n.trim() !== '0'));
    const pickEnd = (v: string) => { setEnd(v); setThen(v && v >= f.today ? untilEnd(m, now, f.today, v) : {}); form.clearErrors(); };
    const put = (id: string, v: string, late: boolean) => {
        const n = v.replace(/\D/g, '');
        if (late) setThen({ ...then, [id]: n }); else { const x = { ...now, [id]: n }; setNow(x); if (end) setThen({ ...untilEnd(m, x, f.today, end) }); }
        form.clearErrors();
    };
    const items = m.items.filter((i) => list?.prices[i.id] !== undefined || Number(now[i.id]) > 0 || Number(then[i.id]) > 0);
    const hole = [...new Set([...a.missing, ...z.missing])].map((id) => m.items.find((i) => i.id === id)?.name);
    return (
        <Card area="money" title="Count the costs" note={list ? `Prices: ${list.name}, from ${day(list.from)}` : undefined} className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.transform((x) => ({ ...x, end: end || null, now: clean(now), then: end ? clean(then) : {}, least: pays('least'), most: pays('most') })); form.post(`/centre/stays/${f.id}/case/costs`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
                {m.fits === null && <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>There is no price list for {f.aid?.scheme || 'people who pay themselves'}.</b> {m.lists.length ? 'You can count with another list. Say so in the words for the patient.' : 'Write one first, under "Prices of a stay".'}</p>}
                <div className="grid gap-4 sm:grid-cols-2">{(m.fits === null || m.lists.length > 1) && m.lists.length > 0 && <Field label="Price list" htmlFor="cost-list" error={errors.list}><select id="cost-list" value={form.data.list} onChange={(e) => { form.setData('list', e.target.value); form.clearErrors(); }}><option value="">Choose</option>{m.lists.map((l) => <option key={l.id} value={l.id}>{l.name}{l.id === m.fits ? ' (fits this patient)' : ''}</option>)}</select></Field>}
                    <Field label="Goes home most likely on" unit="empty: nobody can say" htmlFor="cost-end" error={errors.end}><input id="cost-end" type="date" min={f.today} value={end} onChange={(e) => pickEnd(e.target.value)} /></Field></div>
                {list && <div><div aria-hidden className="grid grid-cols-[1fr_5.5rem_5.5rem] gap-3 px-3 pb-1 font-semibold"><span /><span className="text-right">Until now</span><span className="text-right">{end ? 'Until home' : ''}</span></div>
                    <ul className="grid gap-2">{items.map((i) => <li key={i.id} className={`grid grid-cols-[1fr_5.5rem_5.5rem] items-center gap-3 rounded-2xl border-[1.5px] p-3 ${Number(now[i.id]) || Number(then[i.id]) ? 'border-k bg-k-tint' : 'border-line'}`}><span className="min-w-0 break-words"><b>{i.name}</b><span className="block text-mute">{list.prices[i.id] === undefined ? 'No price in this list' : `${money(list.prices[i.id]!)} for each ${i.unit === 'once' ? 'time' : stayUnits[i.unit].toLowerCase()}`}</span></span>
                        <input aria-label={`${i.name}, until now`} inputMode="numeric" maxLength={5} autoComplete="off" placeholder="0" className="text-right" value={now[i.id] ?? ''} onChange={(e) => put(i.id, e.target.value, false)} />{end ? <input aria-label={`${i.name}, until home`} inputMode="numeric" maxLength={5} autoComplete="off" placeholder="0" className="text-right" value={then[i.id] ?? ''} onChange={(e) => put(i.id, e.target.value, true)} /> : <span />}</li>)}</ul>
                    <p className="mt-2 text-mute">Nights and days come from the bed board: a night belongs to the ward where the patient lies at midnight. Look if your list counts the same way.{m.used !== null && ' Single things come from the cupboards of the wards, where a price belongs to them.'}</p></div>}
                {wrong(errors.now ?? errors.then ?? Object.entries(errors).find(([k]) => k.startsWith('now.') || k.startsWith('then.'))?.[1])}
                <dl className="grid gap-3 rounded-2xl bg-k-tint p-4 sm:grid-cols-2" aria-live="polite"><div><dt>Until now</dt><dd className="num text-2xl font-bold">{a.none ? money(0) : a.total === null ? 'A price is missing' : money(a.total)}</dd></div>{end && <div><dt>Until home, most likely</dt><dd className="num text-2xl font-bold">{z.none ? money(0) : z.total === null ? 'A price is missing' : money(z.total)}</dd></div>}</dl>
                {hole.length > 0 && <p role="alert" className="rounded-2xl bg-[#fff1cf] p-3.5"><b>No price for {hole.join(', ')}.</b> There is no sum with a hole in it.</p>}
                {!own && <p>The program does not guess what the medical aid pays. Write what you know from them.</p>}
                <div className="grid gap-4 sm:grid-cols-2">{([['least', 'Patient pays at least'], ['most', 'Patient pays at most']] as const).map(([k, label]) => <Field key={k} label={label} htmlFor={`cost-${k}`} error={errors[k]}><input id={`cost-${k}`} inputMode="decimal" maxLength={15} autoComplete="off" value={pays(k)} onChange={(e) => { form.setData((x) => ({ ...x, least: pays('least'), most: pays('most'), [k]: e.target.value })); setMine(true); form.clearErrors(); }} /></Field>)}</div>
                <Field label="What is not in it?" unit="the patient reads it" htmlFor="cost-words" error={errors.words}><textarea id="cost-words" rows={2} maxLength={300} value={form.data.words} onChange={(e) => form.setData('words', e.target.value)} /></Field>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Send} disabled={form.processing || a.none || a.total === null || z.total === null}>Show it to the patient</Button></div>
                <p className="text-mute">It is called an estimate, never a promise.</p>
            </form>
        </Card>
    );
}

function Talk({ f, onDone }: { f: CaseFile; onDone: () => void }) {
    const form = useForm({ who: '', words: '', key: newKey() });
    return (
        <Card area="support" title="I have explained the costs" className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/stays/${f.id}/case/talks`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
                <Field label="With whom did you talk?" unit="for example: the patient and her son" htmlFor="talk-who" error={form.errors.who}><input id="talk-who" maxLength={80} autoComplete="off" value={form.data.who} onChange={(e) => { form.setData('who', e.target.value); form.clearErrors('who'); }} /></Field>
                <Field label="What was said?" unit="also what they asked" htmlFor="talk-words" error={form.errors.words}><textarea id="talk-words" rows={3} maxLength={500} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
                <p className="text-mute">Somebody of the family hears it only when the patient wants that.</p>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write down the talk</Button></div>
            </form>
        </Card>
    );
}

const Said = ({ s, children }: { s: CaseSaid; children?: ReactNode }) => (
    <div className="grid gap-1 break-words"><p className="flex flex-wrap items-center gap-1.5"><Pill area={s.state === 'no' ? 'support' : s.state === 'asked' ? 'day' : 'money'}>{states[s.state]}</Pill><b>{[s.until && `until ${day(s.until)}`, s.days && `${s.days} days in all`, s.place].filter(Boolean).join(', ')}</b></p>
        {s.words && <p>{s.words}</p>}{children}<p className="text-mute">{[s.number && `Number ${s.number}`, s.who].filter(Boolean).join(', ')}{(s.number || s.who) && '. '}Written by {s.by}, {at(s.at)}</p></div>
);

/** One stay for a case manager: days, questions, and money. */
export default function Case({ file: f, ...frame }: CentreFrame & { file: CaseFile }) {
    const [does, setDoes] = useState<Does>('');
    const [answers, setAnswers] = useState('');
    const [drops, setDrops] = useState('');
    const look = givenLook(f.aid ? f.given : { ...f.given, state: 'own' });
    const open = f.asks.find((a) => !a.answer && !a.off);
    const told = f.costs?.told;
    const back = () => setDoes('');
    const begin = (x: Does) => { setDoes(x); setAnswers(''); };
    return (
        <CentreShell at="beds" title={`Case, stay ${f.number}`} frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/beds/cases')}>All cases</Button><Button quiet onClick={() => router.visit(`/centre/stays/${f.id}`)}>Bed and stay</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7">
                <p className="flex flex-wrap gap-1.5"><Pill area={look.area}>{look.words}</Pill>{open && <Pill area="centres">Waits for an answer</Pill>}{!f.open && <Pill area="control">Has gone</Pill>}</p>
                <h2 className="mt-2 text-3xl break-words">{f.patient.name}</h2>
                <p className="mt-1 font-head text-xl font-bold">{[f.place, f.day !== null && `day ${f.day}${f.given.all ? ` of ${f.given.all}` : ''}`].filter(Boolean).join(', ')}</p>
                <p className="break-words">{f.aid ? [f.aid.scheme, f.aid.plan, f.aid.member && `number ${f.aid.member}`].filter(Boolean).join(', ') : 'Pays without a medical aid'}</p>
                {f.given.until && <p>Given until <b>{day(f.given.until)}</b>{f.given.number && `, number ${f.given.number}`}{f.given.place && `, for ${f.given.place}`}</p>}
                {f.open && <div className="mt-4 flex flex-wrap gap-2.5">
                    {f.can.ask && f.aid && !open && does !== 'ask' && <Button className="min-h-14 max-sm:w-full" onClick={() => begin('ask')}>I have asked for more days</Button>}
                    {open && f.can.ask && answers !== open.id && <Button className="min-h-14 max-sm:w-full" onClick={() => { setAnswers(open.id); back(); }}>Write down the answer</Button>}
                    {f.costs?.make && does !== 'costs' && <Button quiet icon={Coins} className="min-h-14 max-sm:w-full" onClick={() => begin('costs')}>Count the costs</Button>}
                    {f.can.ask && f.doctors && does !== 'need' && <Button quiet icon={Stethoscope} className="min-h-14 max-sm:w-full" onClick={() => begin('need')}>Ask a doctor</Button>}
                    {f.can.ask && f.aid && does !== 'paper' && <Button quiet icon={FileText} className="min-h-14 max-sm:w-full" onClick={() => begin('paper')}>Summary for the medical aid</Button>}
                    {does !== 'talk' && <Button quiet icon={MessagesSquare} className="min-h-14 max-sm:w-full" onClick={() => begin('talk')}>I have explained the costs</Button>}
                </div>}
            </section>
            {does === 'ask' && <Ask f={f} onDone={back} />}{does === 'need' && <Need f={f} onDone={back} />}{does === 'paper' && <Paper f={f} onDone={back} />}{does === 'costs' && f.costs?.make && <Costs f={f} m={f.costs.make} onDone={back} />}{does === 'talk' && <Talk f={f} onDone={back} />}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <div className="grid gap-4">
                    <Card area="centres" title="Questions for more days">{f.asks.length === 0 ? <p>Nobody has asked for more days.</p> : <ol className="grid gap-3">{f.asks.map((a) => <li key={a.id} className="grid gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><div className="break-words"><p><b className="font-head text-lg">{a.kind === 'again' ? 'Asked again' : 'Asked'} for days until {day(a.until)}</b></p><p>{a.words}</p><p className="text-mute">{askWays[a.way]}{a.who && `, ${a.who}`}{a.number && `, number ${a.number}`}. {a.by}, {at(a.at)}</p></div>
                        {a.answer && <Said s={a.answer}>{a.answer.next && <p className="rounded-2xl bg-[#fff1cf] p-3"><b>Now:</b> {a.answer.next}{a.answer.nextDay && `, until ${day(a.answer.nextDay)}`}</p>}</Said>}{a.off && <p className="text-mute">Taken back: {a.off}</p>}
                        {!a.answer && !a.off && f.can.ask && (answers === a.id ? <Answer f={f} a={a} onDone={() => setAnswers('')} /> : drops === a.id ? <WordsForm path={`/centre/stays/${f.id}/case/asks/${a.id}/off`} label="Why is no answer needed any more?" button="Take it back" onDone={() => setDrops('')} /> : <div className="flex flex-wrap gap-2.5"><Button quiet className={small} onClick={() => setDrops(a.id)}>No answer is needed</Button></div>)}</li>)}</ol>}</Card>
                    {f.before.length > 0 && <Card title="What was given when the stay began"><ol className="grid gap-3">{f.before.map((s) => <li key={s.id} className="border-b border-line pb-3 last:border-0 last:pb-0"><Said s={s} /></li>)}</ol></Card>}
                    <Card area="support" title="Asked from doctors">{f.doctors === null && f.can.ask && <p className="mb-2">Follow-up is not turned on, so please call the doctor.</p>}{f.tasks.length === 0 ? <p>Nothing was asked.</p> : <ul className="grid gap-3">{f.tasks.map((x) => <li key={x.id} className="border-b border-line pb-3 break-words last:border-0 last:pb-0"><p className="flex flex-wrap items-center gap-1.5"><b>{x.words}</b><Pill area={x.done ? 'money' : x.due !== null && x.due < f.today ? 'store' : 'day'}>{x.done ? 'Answered' : x.due ? `Until ${day(x.due)}` : 'Open'}</Pill></p>{x.answer && <p>{x.answer}</p>}<p className="text-mute">{x.doctor}{x.done && `, ${at(x.done)}`}</p></li>)}</ul>}</Card>
                    {f.papers.length > 0 && <Card area="setup" title="Summaries that were made"><ul className="grid gap-2">{f.papers.map((p) => <li key={p.id} className="flex flex-wrap items-center justify-between gap-2"><span>{at(p.at)}, {p.by}, {p.many} {p.many === 1 ? 'line' : 'lines'}</span>{f.can.ask && <Button quiet className={small} aria-label={`Open the summary of ${at(p.at)}`} onClick={() => router.visit(`/centre/stays/${f.id}/case/papers/${p.id}`)}>Open</Button>}</li>)}</ul></Card>}
                </div>
                <div className="grid gap-4">
                    {f.costs && <Card area="money" title="What the patient was told" note={told ? `Counted by ${told.by}, ${at(told.at)}` : undefined}>{told ? <>
                        <dl className="grid gap-3 rounded-2xl bg-k-tint p-4 sm:grid-cols-2"><div><dt>Until {day(told.day)}</dt><dd className="num text-2xl font-bold">{money(told.now)}</dd></div><div><dt>{told.end ? `Until ${day(told.end)}, most likely` : 'Until the end'}</dt><dd className="num text-2xl font-bold">{told.whole === null ? 'Nobody can say yet' : money(told.whole)}</dd></div><div className="sm:col-span-2"><dt>The patient pays most likely</dt><dd className="num text-2xl font-bold">{told.least === told.most ? money(told.most) : `${money(told.least)} to ${money(told.most)}`}</dd></div></dl>
                        {told.paid > 0 && <p className="mt-2">A deposit of {money(told.paid)} is here.</p>}{told.words && <p className="mt-2 break-words"><b>Not in it:</b> {told.words}</p>}
                        {f.can.count && <Button quiet icon={Printer} className="mt-3" onClick={() => router.visit(`/centre/stays/${f.id}/case/costs/${told.id}`)}>Paper for the patient</Button>}
                        {f.costs.older.length > 0 && <details className="mt-2"><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">Told before ({f.costs.older.length})</summary><ul>{f.costs.older.map((o) => <li key={o.id} className="flex justify-between gap-4 border-b border-line py-1.5"><span>{day(o.day)}</span><span className="num">{money(o.whole ?? o.now)}</span></li>)}</ul></details>}</> : <p>Nobody has told this patient what the stay costs until now.</p>}</Card>}
                    <Card area="support" title="Talks about the costs">{f.talks.length === 0 ? <p>Nobody has written down a talk.</p> : <ul className="grid gap-3">{f.talks.map((x) => <li key={x.id} className="border-b border-line pb-3 break-words last:border-0 last:pb-0"><b>{x.who}</b><p>{x.words}</p><p className="text-mute">{x.by}, {at(x.at)}</p></li>)}</ul>}</Card>
                </div>
            </div>
        </CentreShell>
    );
}
