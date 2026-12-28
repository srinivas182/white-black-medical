import type { Person } from '@bwm/domain/follow';
import { inboxKinds, nextToRead, readsHere, waits, type InboxKind, type InboxLook, type InboxPage, type InboxRow, type StandRow } from '@bwm/domain/inbox';
import { router, useForm } from '@inertiajs/react';
import { ArrowRight, CalendarOff, Check, CircleAlert, Film, FlaskConical, MailQuestion, MessageCircleQuestion, Phone, UserRoundCheck } from 'lucide-react';
import { useEffect, useState } from 'react';
import { ask } from '@/kit/ask';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { Remember } from '@/kit/follow';
import { AnswerForm } from '@/kit/letters';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { chip } from '@/kit/passport';
import { Signed, Values } from '@/kit/results';
import { small, taken, WordsForm } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Notice, Pill, type Message } from '@/kit/ui';

/** The values, asked for when somebody opens the line. The server writes down who looked. */
function Look({ r, page, onDone }: { r: InboxRow; page: InboxPage; onDone: () => void }) {
    const [x, setX] = useState<InboxLook | null>(null);
    const [message, setMessage] = useState<Message | null>(null);
    const [later, setLater] = useState<'' | 'open' | 'made'>('');
    const form = useForm({ words: '' });
    useEffect(() => { let gone = false; void ask<{ look: InboxLook }>('GET', `/centre/results/look/${r.id}`).then((got) => { if (gone) return; if (got.ok) setX(got.data.look); else setMessage(got.message); }); return () => { gone = true; }; }, [r.id, r.version]);
    if (!x) return <div className="mt-3"><Notice message={message} />{!message && <p>Opening it …</p>}</div>;
    return (
        <div className="mt-3 grid gap-3 border-t border-line pt-3">
            {x.again && <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>The laboratory looks at it again.</b> Do not decide on it.</p>}
            <p className="break-words"><b>{x.test}</b>, born {day(x.born)}. Asked because: {x.reason}</p>
            <Values values={x.values} before={x.before} />
            {x.words && <p className="rounded-2xl bg-k-tint p-3.5 break-words"><b>The laboratory writes:</b> {x.words}</p>}
            <Signed signs={x.signs} />
            <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, seen: x.version })); form.post(`/centre/tests/results/${r.id}/seen`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
                <Field label="What happens now?" unit="if you want" htmlFor={`now-${r.id}`} error={form.errors.words}><input id={`now-${r.id}`} maxLength={300} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field>
                <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={Check} className="min-h-14" disabled={form.processing || x.again}>I have read it</Button><Button quiet icon={ArrowRight} className="min-h-14" onClick={() => router.visit(`/centre/tests/results/${r.id}`)}>Tell the patient</Button>
                    {page.remember && later === '' && <Button quiet className="min-h-14" onClick={() => setLater('open')}>Do not forget</Button>}</div>
            </form>
            {later === 'open' && page.remember && <div className="rounded-2xl bg-k-tint p-3.5"><Remember patient={r.patientId} people={page.remember as Person[]} me={page.me} today={page.today} onDone={() => setLater('made')} /></div>}
            {later === 'made' && <p className="flex items-center gap-2 font-semibold"><Check size={20} aria-hidden />It stands under Follow-up.</p>}
        </div>
    );
}

function Row({ r, page, open, setOpen }: { r: InboxRow; page: InboxPage; open: boolean; setOpen: (key: string | null) => void }) {
    const k = inboxKinds[r.kind];
    const [form, setForm] = useState(false);
    const here = readsHere(r);
    const go = r.picture ? `/centre/imaging/orders/${r.id}` : `/centre/tests/results/${r.id}`;
    const name = `${r.what} of ${r.patient}`;
    const strong = r.kind === 'now' && r.holder === '';
    return (
        <li id={r.key} data-testid="row" className={`scroll-mt-4 rounded-2xl p-3.5 ${strong ? 'border-2 border-bad bg-[#fff5f6]' : r.late ? 'border-[1.5px] border-warn bg-[#fffaf0]' : 'border-[1.5px] border-line'}`}>
            <div className="flex flex-wrap items-start justify-between gap-2"><div className="min-w-0"><b className="font-head text-lg break-words">{r.patient}</b><p className="break-words">{r.what}<span className="text-mute">, {waits(r.minutes)}</span></p></div><Pill area={k.area} icon={r.kind === 'now' || r.kind === 'odd' ? CircleAlert : undefined}>{k.title}</Pill></div>
            {r.for && <p className="mt-1 text-mute">For {r.for}</p>}
            {r.holder && <p className="mt-1">It stands with <b>{r.holder}</b> now.</p>}
            {r.words && r.kind !== 'unopened' && <p className="mt-2 rounded-2xl bg-k-tint p-3.5 text-lg break-words whitespace-pre-line">{r.words}</p>}
            {open && here ? <Look r={r} page={page} onDone={() => setOpen(nextToRead(page.rows, r.key))} />
                : form && r.kind === 'question' ? <div className="mt-3"><AnswerForm id={r.id} onDone={() => setForm(false)} /></div>
                : form ? <WordsForm path={`/centre/tests/letters/${r.id}/${r.kind === 'tell' ? 'told' : 'called'}`} name="words" label={r.kind === 'tell' ? 'How did the patient hear it?' : 'What was said?'} button="Write it down" onDone={() => setForm(false)} />
                : <div className="mt-2.5 flex flex-wrap items-center gap-2.5">
                    {here && <Button className={small} quiet={r.holder !== ''} aria-label={`Read ${name}`} onClick={() => setOpen(r.key)}>Read</Button>}
                    {r.picture && <Button className={small} aria-label={`Read the report about ${name}`} onClick={() => router.visit(go)}>Read</Button>}
                    {r.kind === 'question' && <Button className={small} aria-label={`Answer ${r.patient}`} onClick={() => setForm(true)}>Answer</Button>}
                    {r.kind === 'tell' && <Button className={small} aria-label={`Show ${name}`} onClick={() => router.visit(go)}>Open and show it</Button>}
                    {r.kind === 'tell' && <Button quiet className={small} aria-label={`${r.patient} knows about ${r.what}`} onClick={() => setForm(true)}>The patient knows it</Button>}
                    {r.kind === 'unopened' && <Button className={small} aria-label={`I called ${r.patient}`} onClick={() => setForm(true)}>I called</Button>}
                    {r.kind === 'question' && <Button quiet className={small} aria-label={`Open ${name}`} onClick={() => router.visit(go)}>The result</Button>}
                    {r.phone && ['now', 'question', 'tell', 'unopened'].includes(r.kind) && <a href={`tel:${r.phone.replace(/\s/g, '')}`} className="inline-flex min-h-11 items-center gap-1.5 font-semibold underline underline-offset-4"><Phone size={18} aria-hidden />{r.phone}</a>}
                </div>}
        </li>
    );
}

/** Who reads while somebody is away. The same person is asked first when a result cannot wait. */
function StandIn({ p }: { p: InboxPage }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ who: p.me, cover: '', first: p.today, last: '' });
    const { data, errors } = form;
    const set = (k: keyof typeof data, v: string) => { form.setData(k, v); form.clearErrors(k); };
    const doctor = p.people.find((x) => x.id === data.who)?.doctor ?? false;
    const line = (s: StandRow) => <li key={s.id} className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><span className="min-w-0 break-words"><b>{s.cover}</b> reads for <b>{s.who}</b><span className="block text-mute">{day(s.first)} to {day(s.last)}{s.now && ', now'}</span></span>{s.may && <Button quiet className={small} aria-label={`End: ${s.cover} reads for ${s.who}`} onClick={() => router.post(`/centre/results/stand-ins/${s.id}/end`, {}, { preserveScroll: true })}>End it</Button>}</li>;
    return (
        <Card area="day" title="When somebody is away" note="A colleague gets the results, and is asked first when one cannot wait">
            {p.stands.length > 0 ? <ul className="grid gap-2">{p.stands.map(line)}</ul> : !open && <p>Nobody has written it down. Then the person who stands in under People reads them, or the first doctor on the list for urgent results.</p>}
            {!open ? <Button quiet icon={CalendarOff} className="mt-3" onClick={() => setOpen(true)}>I am away</Button> : (
                <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post('/centre/results/stand-ins', { preserveScroll: true, onSuccess: (x) => { if (taken(x)) { form.reset(); setOpen(false); } } }); }}>
                    {p.others && <Field label="Who is away?" htmlFor="s-who" error={errors.who}><select id="s-who" value={data.who} onChange={(e) => set('who', e.target.value)}>{p.people.map((x) => <option key={x.id} value={x.id}>{x.id === p.me ? `${x.name} (you)` : x.name}</option>)}</select></Field>}
                    <Field label="Who reads the results?" htmlFor="s-cover" error={errors.cover}><select id="s-cover" value={data.cover} onChange={(e) => set('cover', e.target.value)}><option value="">Choose</option>{p.people.filter((x) => x.id !== data.who && (x.doctor || !doctor)).map((x) => <option key={x.id} value={x.id}>{x.name}{x.away && ', away today'}</option>)}</select></Field>
                    <div className="grid gap-3 sm:grid-cols-2"><Field label="First day" htmlFor="s-first" error={errors.first}><input id="s-first" type="date" min={p.today} value={data.first} onChange={(e) => set('first', e.target.value)} /></Field><Field label="Last day" htmlFor="s-last" error={errors.last}><input id="s-last" type="date" min={data.first} value={data.last} onChange={(e) => set('last', e.target.value)} /></Field></div>
                    <p className="text-mute">Ask your colleague first. A message goes out, and your colleague can end it.</p>
                    <div className="flex flex-wrap gap-2.5"><Button type="submit" icon={UserRoundCheck} disabled={form.processing}>Write it down</Button><Button quiet onClick={() => setOpen(false)}>Back</Button></div>
                </form>
            )}
        </Card>
    );
}

type Pick = '' | 'fresh' | 'question' | 'tell';
const inPick = (k: InboxKind, p: Pick): boolean => p === '' || (p === 'fresh' ? ['now', 'odd', 'result', 'report'].includes(k) : p === 'question' ? k === 'question' : k === 'tell' || k === 'unopened');

/** Everything about results that waits for this person. One after the other, and what cannot wait on top. */
export default function Results({ page: p, ...frame }: CentreFrame & { page: InboxPage }) {
    const [open, setOpenKey] = useState<string | null>(null);
    const [pick, setPick] = useState<Pick>('');
    const setOpen = (key: string | null) => { setOpenKey(key); if (key) setTimeout(() => document.getElementById(key)?.scrollIntoView({ block: 'nearest' }), 60); };
    const n = p.numbers;
    const rows = p.rows.filter((r) => inPick(r.kind, pick));
    const series = [{ name: `Within ${p.readDays} days`, values: p.weeks.inTime }, { name: 'Later', values: p.weeks.late }, { name: 'Not read', values: p.weeks.open }];
    const first = p.rows.find((r) => readsHere(r) && r.holder === '');
    return (
        <CentreShell at="results" title="Results" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{n.now ? `${n.now} cannot wait` : p.all ? `${p.all} ${p.all === 1 ? 'thing waits' : 'things wait'} for you` : 'Nothing waits. Well done'}</h2><p className="mt-1 text-lg">{p.standing.length ? `You also read for ${p.standing.join(' and ')}.` : 'Read one, and the next one opens by itself.'}</p></div>{first && open === null && <Button className="min-h-14 max-sm:w-full" onClick={() => { setPick(''); setOpen(first.key); }}>Begin</Button>}</section>
            {p.elsewhere.length > 0 && <p className="mt-4 rounded-3xl bg-[#fff1cf] p-4 text-lg break-words"><b>New results of {p.elsewhere.join(', ')} come from your old system.</b> Look for them there. Older ones stay here.</p>}
            <Tiles tiles={[{ area: 'support', icon: CircleAlert, value: String(n.now), label: 'Cannot wait' }, { area: 'setup', icon: FlaskConical, value: String(n.fresh), label: 'New' }, { area: 'day', icon: MessageCircleQuestion, value: String(n.questions), label: 'Questions' }, { area: 'centres', icon: MailQuestion, value: String(n.tell), label: 'Not told yet' }]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                <Card area="store" title="What waits" note={p.all > p.rows.length ? `The first ${p.rows.length} of ${p.all}` : undefined}>
                    <div role="group" aria-label="Which ones" className="mb-3 flex flex-wrap gap-2">{([['', 'All'], ['fresh', 'New'], ['question', 'Questions'], ['tell', 'Not told yet']] as [Pick, string][]).map(([k, w]) => <button key={k} type="button" aria-pressed={pick === k} className={chip(pick === k)} onClick={() => setPick(k)}>{w}</button>)}</div>
                    {rows.length ? <ul className="grid gap-2.5">{rows.map((r) => <Row key={r.key} r={r} page={p} open={open === r.key} setOpen={setOpen} />)}</ul> : <p>Nothing here. New results come by themselves.</p>}
                </Card>
                <div className="grid min-w-0 gap-4">
                    <StandIn p={p} />
                    <ChartCard title="How fast you read" note={p.hours === null ? 'Your own orders, last 8 weeks' : `Your own orders, last 8 weeks. The middle one: ${p.hours < 1 ? 'less than an hour' : waits(p.hours * 60)}`} first="Week from" labels={p.weeks.labels} series={series}><ColumnChart label="How fast you read" labels={p.weeks.labels} series={series} /></ChartCard>
                    <Card title="How it works" action={<Button quiet icon={Film} className={small} onClick={() => router.visit('/centre/help/films?film=results')}>Watch</Button>}><ul className="grid gap-1.5"><li>After {p.readDays} days without a reader, a result goes to all doctors here.</li><li>Opening a line is written down, like opening the page of a result.</li><li>There is no button to read all at once. Each one has a person behind it.</li></ul></Card>
                </div>
            </div>
        </CentreShell>
    );
}
