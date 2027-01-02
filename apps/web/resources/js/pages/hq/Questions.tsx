import { router, useForm } from '@inertiajs/react';
import { BookOpenCheck, Check, MessageCircleQuestionMark, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

type Side = 'site' | 'centre' | 'vendor' | 'me' | 'hq' | 'partner' | 'agent';
const sides: Record<Side, string> = { site: 'The website', centre: 'Centres and hospitals', vendor: 'Shops', me: 'Patients', agent: 'Agents', partner: 'Partners', hq: 'HQ' };
interface Answer { id: string; side: Side; question: string; answer: string; words: string; web: string; state: 'asked' | 'agreed'; by: string; mine: boolean }
interface Page { misses: { side: Side; words: string; times: number }[]; answers: Answer[]; numbers: { misses: number; answers: number } }

function Write({ start, onDone }: { start: { side: Side; words: string }; onDone: () => void }) {
    const form = useForm({ side: start.side, question: start.words ? `${start.words.replace(/^./, (c) => c.toUpperCase())}?` : '', answer: '', words: start.words, web: '' });
    const box = (k: 'question' | 'answer' | 'words' | 'web') => ({ id: `q-${k}`, value: form.data[k], onChange: (e: { target: { value: string } }) => { form.setData(k, e.target.value); form.clearErrors(k); } });
    return (
        <form noValidate className="mb-4 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post('/hq/questions/answers', { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            <Field label="Who asks?" htmlFor="q-side" error={form.errors.side}><select id="q-side" value={form.data.side} onChange={(e) => form.setData('side', e.target.value as Side)}>{Object.entries(sides).map(([k, t]) => <option key={k} value={k}>{t}</option>)}</select></Field>
            <Field label="The question" htmlFor="q-question" error={form.errors.question}><input {...box('question')} maxLength={120} /></Field>
            <Field label="The answer" unit="short and true today" htmlFor="q-answer" error={form.errors.answer}><textarea {...box('answer')} rows={4} maxLength={500} /></Field>
            <div className="grid gap-3 sm:grid-cols-2"><Field label="Other words for it" unit="so it is found" htmlFor="q-words" error={form.errors.words}><input {...box('words')} maxLength={200} /></Field><Field label="Page with more" unit="for example /prices" htmlFor="q-web" error={form.errors.web}><input {...box('web')} maxLength={60} /></Field></div>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Ask for a second look</Button></div>
        </form>
    );
}

/** What nobody could answer yet. HQ writes it once, and from then on everybody has the answer. */
interface Helper { on: boolean; used: number; most: number; last: { words: string; answer: string | null; times: number }[] }
export default function Questions({ page: p, helper: h, ...frame }: HqFrame & { page: Page; helper: Helper }) {
    const [start, setStart] = useState<{ side: Side; words: string } | null>(null);
    const decide = (id: string, yes: boolean) => router.post(`/hq/questions/answers/${id}`, { yes }, { preserveScroll: true });
    return (
        <HqShell at="questions" title="Questions" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{p.misses.length === 0 ? 'Every question had an answer' : `${p.numbers.misses} ${p.numbers.misses === 1 ? 'question has' : 'questions have'} no answer yet`}</h2><p className="mt-1 max-w-[62ch] text-lg">People asked these in Ask me. Write an answer once, and everybody gets it. We keep the words for 90 days, and never who asked.</p>{!start && <Button icon={Plus} className="mt-3 max-sm:w-full" onClick={() => setStart({ side: 'site', words: '' })}>Write an answer</Button>}</section>
            <Tiles tiles={[{ area: 'store', icon: MessageCircleQuestionMark, value: String(p.numbers.misses), label: 'Without an answer' }, { area: 'money', icon: BookOpenCheck, value: String(p.numbers.answers), label: 'Answers by you' }]} />
            <div className="mt-4">{start && <Write key={`${start.side}${start.words}`} start={start} onDone={() => setStart(null)} />}</div>
            <div className="grid items-start gap-4 lg:grid-cols-2">
                <Card area="store" title="Asked, and nobody knew">{p.misses.length === 0 ? <p>Nothing is open.</p> : <ul className="grid gap-2.5">{p.misses.map((m) => <li key={`${m.side}${m.words}`} data-testid="miss" className="rounded-2xl border-[1.5px] border-line p-3.5"><p className="font-semibold break-words">{m.words}</p><p className="text-mute">{sides[m.side]}, {m.times} {m.times === 1 ? 'time' : 'times'}</p>
                    <div className="mt-2 flex flex-wrap gap-2"><Button className={small} onClick={() => { setStart({ side: m.side, words: m.words }); window.scrollTo({ top: 0 }); }}>Write an answer</Button><Button quiet icon={Trash2} className={small} aria-label={`Take off: ${m.words}`} onClick={() => router.post('/hq/questions/forget', { side: m.side, words: m.words }, { preserveScroll: true })}>Take off</Button></div></li>)}</ul>}</Card>
                <Card area="money" title="Answers by HQ" note="They come before the built-in ones">{p.answers.length === 0 ? <p>You have not written one yet.</p> : <ul className="grid gap-2.5">{p.answers.map((a) => <li key={a.id} data-testid="answer" className="rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-start justify-between gap-2"><b className="break-words">{a.question}</b><Pill area={a.state === 'asked' ? 'day' : 'money'}>{a.state === 'asked' ? 'Waits for a second person' : 'Counts'}</Pill></div><p className="mt-1 break-words">{a.answer}</p><p className="text-mute">{sides[a.side]}, by {a.by}</p>
                    <div className="mt-2 flex flex-wrap gap-2">{a.state === 'asked' && !a.mine && <Button icon={Check} className={small} onClick={() => decide(a.id, true)}>I agree</Button>}<Button quiet className={small} aria-label={`Take off: ${a.question}`} onClick={() => decide(a.id, false)}>Take off</Button></div></li>)}</ul>}</Card>
            </div>
            <Card area="support" title="Helper on the website (AI)" note={h.on ? `${h.used} of ${h.most} new questions this month` : 'Off'} className="mt-4">
                {!h.on ? <p>When no written answer fits, a small AI can answer out of our own website and prices. Connect it under <b>Integrations</b>. It never sees anything of a patient or a centre, and the same question costs only once.</p>
                    : h.last.length === 0 ? <p>Nobody has asked it yet.</p> : <ul className="grid gap-2.5 lg:grid-cols-2">{h.last.map((x) => <li key={x.words} className="rounded-2xl border-[1.5px] border-line p-3.5"><p className="font-semibold break-words">{x.words}</p><p className="mt-1 break-words">{x.answer ?? 'It did not know.'}</p><p className="text-mute">{x.times} {x.times === 1 ? 'time' : 'times'}</p><Button quiet className={`${small} mt-2`} onClick={() => { setStart({ side: 'site', words: x.words }); window.scrollTo({ top: 0 }); }}>Write our own answer</Button></li>)}</ul>}
            </Card>
        </HqShell>
    );
}
