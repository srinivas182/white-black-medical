import { newsKinds, newsText, newsTopics, shownNewsCode, topicWords, type NewsKind, type NewsTopic, type StayNews, type WardRelative } from '@bwm/domain/family-news';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, KeyRound, Printer, Send, UserPlus, X } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { VisitCard } from '@/kit/visits';

const at = (iso: string) => `${day(iso.slice(0, 10))}, ${iso.slice(11)}`;
const about = (words: string) => words.replace('That I am here', 'That the patient is here').replace('When I go', 'When the patient goes');

const Tick = ({ on, onFlip, children }: { on: boolean; onFlip: () => void; children: string }) => <button type="button" role="checkbox" aria-checked={on} onClick={onFlip} className={`flex min-h-12 w-full items-center gap-3 rounded-2xl border-2 p-3 text-left ${on ? 'border-k bg-k-tint' : 'border-line bg-white'}`}><span className={`grid size-7 shrink-0 place-items-center rounded-lg border-2 ${on ? 'border-k bg-k text-white' : 'border-[#8b94a8]'}`}>{on && <Check size={18} aria-hidden />}</span>{children}</button>;

/** Somebody new, or a new yes for somebody on the list. */
function Yes({ s, p, onDone }: { s: StayNews; p?: WardRelative; onDone: () => void }) {
    const form = useForm<{ name: string; phone: string; who: string; topics: NewsTopic[]; way: 'paper' | 'hospital' | ''; ground: string }>({ name: p ? p.name : '', phone: p ? p.phone : '', who: p ? p.who : '', topics: p?.topics ?? [], way: '', ground: '' });
    const d = form.data;
    const field = (k: 'name' | 'phone' | 'who' | 'ground', label: string, unit?: string) => <Field label={label} unit={unit} htmlFor={`rel-${k}`} error={form.errors[k]}><input id={`rel-${k}`} type={k === 'phone' ? 'tel' : 'text'} autoComplete="off" maxLength={k === 'ground' ? 300 : k === 'name' ? 80 : 40} value={d[k]} onChange={(e) => { form.setData(k, e.target.value); form.clearErrors(k); }} /></Field>;
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/stays/${s.id}/family${p ? `/${p.id}/yes` : ''}`, { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            {!p && <>{s.asked && s.people.length === 0 && <div className="rounded-2xl bg-[#e8ecff] p-3.5"><p>At home the patient wrote whom to call: <b>{s.asked.name}</b>{s.asked.who && `, ${s.asked.who}`}. <b>That is not yet a yes.</b> Ask first.</p><Button quiet className={`${small} mt-2`} onClick={() => form.setData((x) => ({ ...x, ...s.asked! }))}>Take over name and phone</Button></div>}
                <div className="grid gap-4 sm:grid-cols-3">{field('name', 'Name')}{field('phone', 'Phone')}{field('who', 'Who is it?', 'for example sister')}</div></>}
            <fieldset><legend className="mb-1.5 font-semibold">What may this person know?</legend><div className="grid gap-2">{newsTopics.map((k) => <Tick key={k} on={d.topics.includes(k)} onFlip={() => { form.setData('topics', d.topics.includes(k) ? d.topics.filter((x) => x !== k) : [...d.topics, k]); form.clearErrors('topics'); }}>{about(topicWords(k))}</Tick>)}</div>{form.errors.topics && <p role="alert" className="mt-1 font-semibold text-[#a3123f]">{form.errors.topics}</p>}</fieldset>
            <Chips label="Who said yes?" options={[['paper', 'The patient, on a signed paper'], ['hospital', 'The patient cannot decide']] as ['paper' | 'hospital', string][]} value={d.way} onPick={(v) => { form.setData('way', v); form.clearErrors('way'); }} error={form.errors.way} />
            {d.way === 'paper' && field('ground', 'Where does the signed paper lie?', 'for example folder of Ward A')}
            {d.way === 'hospital' && <><p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>Who may decide this is a question of law.</b> The program does not know it. Write who decided. The patient sees it later, and can take it back.</p>{field('ground', 'Who decided it, and why?')}</>}
            {d.way === '' && <p className="text-mute">A word at the bed is not enough: the yes has to be in writing. The patient can also tap it in the own app.</p>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write down the yes</Button></div>
        </form>
    );
}

function Tell({ s, onDone }: { s: StayNews; onDone: () => void }) {
    const form = useForm<{ people: string[]; kind: NewsKind | ''; words: string; read: boolean }>({ people: [], kind: '', words: '', read: false });
    const d = form.data;
    const may = d.kind === '' ? [] : s.people.filter((p) => p.yes && !p.stopped && p.topics.includes(newsKinds[d.kind as NewsKind].topic));
    const first = s.patient.name.split(' ')[0]!;
    const text = d.kind === '' ? '' : newsText({ kind: d.kind, words: d.words }, first);
    return (
        <Card area="support" title="Send news" note="Good news and plain facts only" className="mt-4">
            <p className="mb-4 rounded-2xl bg-[#fde7ea] p-3.5"><b>Bad news is a talk, never a message.</b> A death, a bad result, a turn for the worse: call, or talk here.</p>
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/stays/${s.id}/family/news`, { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
                <Chips label="What do you want to say?" options={(Object.keys(newsKinds) as NewsKind[]).map((k) => [k, newsKinds[k].title] as [NewsKind, string])} value={d.kind} onPick={(v) => { form.setData((x) => ({ ...x, kind: v, people: s.people.filter((p) => p.yes && !p.stopped && p.topics.includes(newsKinds[v].topic)).map((p) => p.id), read: false })); form.clearErrors(); }} error={form.errors.kind} />
                {d.kind === 'word' && <Field label="Your words" unit="no illness, no result, no medicine" htmlFor="news-words" error={form.errors.words}><textarea id="news-words" rows={2} maxLength={240} value={d.words} onChange={(e) => { form.setData((x) => ({ ...x, words: e.target.value, read: false })); form.clearErrors('words'); }} /></Field>}
                {d.kind !== '' && (may.length === 0 ? <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>Nobody may know this.</b> There is no yes for it.</p> : (
                    <>
                        <fieldset><legend className="mb-1.5 font-semibold">Who gets it?</legend><div className="grid gap-2">{may.map((p) => <Tick key={p.id} on={d.people.includes(p.id)} onFlip={() => form.setData('people', d.people.includes(p.id) ? d.people.filter((x) => x !== p.id) : [...d.people, p.id])}>{`${p.name}${p.who ? `, ${p.who}` : ''}`}</Tick>)}</div>{form.errors.people && <p role="alert" className="mt-1 font-semibold text-[#a3123f]">{form.errors.people}</p>}</fieldset>
                        {text.trim() && <div className="rounded-2xl border-2 border-line p-4"><p className="text-mute">The family reads, behind the code:</p><p className="text-lg font-semibold break-words" data-testid="news-shown">{text}</p></div>}
                        <Tick on={d.read} onFlip={() => { form.setData('read', !d.read); form.clearErrors('read'); }}>I have read it once more. It is right, and the patient would want it</Tick>
                        {form.errors.read && <p role="alert" className="font-semibold text-[#a3123f]">{form.errors.read}</p>}
                    </>))}
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button>{may.length > 0 && <Button type="submit" icon={Send} disabled={form.processing}>Send it now</Button>}</div>
            </form>
        </Card>
    );
}

function One({ s, p }: { s: StayNews; p: WardRelative }) {
    const [again, setAgain] = useState(false);
    const path = `/centre/stays/${s.id}/family/${p.id}`;
    return (
        <li data-area={p.yes ? 'money' : 'control'} className="grid gap-3 rounded-3xl border-[1.5px] border-line p-4">
            <div className="flex flex-wrap items-start justify-between gap-2"><div className="min-w-0"><h3 className="text-xl break-words">{p.name}</h3><p>{p.who && `${p.who}, `}<a href={`tel:${p.phone}`} className="inline-flex min-h-11 items-center font-semibold underline">{p.phone}</a></p></div><Pill area={p.yes ? 'money' : 'control'} icon={p.yes ? Check : X}>{p.yes ? 'There is a yes' : 'No yes. Tell nothing'}</Pill></div>
            {p.yes && <><ul className="grid gap-1">{p.topics.map((k) => <li key={k} className="flex items-center gap-2"><Check size={18} aria-hidden className="shrink-0" />{about(topicWords(k))}</li>)}</ul>
                <p className="break-words text-mute">{p.way === 'app' ? 'The patient tapped it in the own app' : p.way === 'paper' ? `Signed paper: ${p.words}. Written down by ${p.by}` : `The patient cannot decide: ${p.words}. Written down by ${p.by}`}{p.at && `, ${at(p.at)}`}</p>
                {p.stopped ? <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>Closed after five wrong codes.</b> Call this person, then make a new code.</p> : p.code && s.open && <details><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">Show the code</summary><div className="rounded-2xl bg-k-tint p-4"><p>Say it by voice, only to {p.name}:</p><p className="num font-head text-3xl font-bold tracking-wider">{shownNewsCode(p.code)}</p></div></details>}
                <p>{p.read ? `Read last on ${at(p.read)}` : p.news.length ? 'Has not read it yet' : 'No news went out yet'}</p></>}
            {again ? <Yes s={s} p={p} onDone={() => setAgain(false)} /> : s.can.write && s.open && <div className="flex flex-wrap gap-2.5">{p.yes && <Button quiet icon={X} className={small} aria-label={`No more news for ${p.name}`} onClick={() => router.post(`${path}/no`, {}, { preserveScroll: true })}>No more news</Button>}<Button quiet className={small} aria-label={`Another yes: ${p.name}`} onClick={() => setAgain(true)}>{p.yes ? 'Change the yes' : 'There is a yes again'}</Button>{p.yes && <Button quiet icon={KeyRound} className={small} aria-label={`New code for ${p.name}`} onClick={() => router.post(`${path}/code`, {}, { preserveScroll: true })}>New code</Button>}</div>}
            {p.news.length > 0 && <details open><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">What was told ({p.news.length})</summary><ol className="grid gap-2">{p.news.map((n) => <li key={n.id} className="border-b border-line pb-2 last:border-0"><p className="break-words">{newsText(n, s.patient.name.split(' ')[0]!)}</p><p className="text-mute">{at(n.at)}, {n.by}</p>{n.failed && <Pill area="store">The message did not arrive. Call</Pill>}</li>)}</ol></details>}
        </li>
    );
}

/** Who may be told about one stay, and what they were told. */
export default function StayFamily({ news: s, ...frame }: CentreFrame & { news: StayNews }) {
    const [does, setDoes] = useState<'' | 'add' | 'tell'>('');
    const yes = s.people.filter((p) => p.yes);
    return (
        <CentreShell at="beds" title={`Family, stay ${s.number}`} frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/stays/${s.id}`)}>The stay</Button>{s.open && <Button quiet icon={Printer} onClick={() => router.visit(`/centre/stays/${s.id}/family/paper`)}>Paper to sign</Button>}</div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{s.patient.name}</h2><p className="mt-1 text-lg">{!s.open ? 'This stay is over. Call the family if something has to be said.' : yes.length === 0 ? 'There is no yes. Tell nobody anything, not even that this person is here.' : `${yes.map((p) => p.name).join(', ')} may be told.`}</p></div>{s.open && s.can.tell && yes.length > 0 && does !== 'tell' && <Button icon={Send} className="min-h-14 max-sm:w-full" onClick={() => setDoes('tell')}>Send news</Button>}</section>
            {does === 'tell' && <Tell s={s} onDone={() => setDoes('')} />}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[2fr_1fr]">
                <Card title="Who may be told" note="The patient decides, and can take it back at any time">{s.people.length > 0 && <ul className="mb-4 grid gap-3">{s.people.map((p) => <One key={`${p.id}${p.yes}${p.at}`} s={s} p={p} />)}</ul>}
                    {does === 'add' ? <Yes s={s} onDone={() => setDoes('')} /> : s.open && s.can.write && (s.people.length < s.most ? <Button quiet={yes.length > 0} icon={UserPlus} className="min-h-14 max-sm:w-full" onClick={() => setDoes('add')}>Add somebody</Button> : <p className="text-mute">At most {s.most} people.</p>)}{s.people.length === 0 && !s.can.write && <p>Nobody.</p>}</Card>
                <Card title="When people may visit">{s.visits ? <VisitCard v={s.visits} today={s.today} /> : <p>Nobody has written it yet. That is done under Family news.</p>}</Card>
            </div>
        </CentreShell>
    );
}
