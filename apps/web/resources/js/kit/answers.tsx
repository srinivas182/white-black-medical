import { newKey } from '@bwm/domain/bill';
import { answerAreas, answerWords, leftWords, lineSays, type Answer, type AnswerSide, type ClaimFile } from '@bwm/domain/claims';
import { router, useForm } from '@inertiajs/react';
import { CircleCheckBig, HandCoins, PencilLine } from 'lucide-react';
import { useState } from 'react';
import { when } from './lab';
import { day, money } from './money';
import { small, taken, WordsForm, wrong } from './special';
import { Button, Card, Field, Pill } from './ui';

const box = 'mt-0.5 !size-6 !min-h-0 shrink-0';
const typed = (cents: number) => `${Math.floor(cents / 100)}${cents % 100 ? `,${String(cents % 100).padStart(2, '0')}` : ''}`;
const daysTo = (from: string, to: string) => Math.round((Date.parse(to) - Date.parse(from)) / 86_400_000);

/** Each line with the words of the medical aid, exactly as they came. */
function Lines({ a }: { a: Answer }) {
    return (
        <ul aria-label="Line by line" className="grid gap-2">{a.lines.map((l, i) => <li key={i} className="rounded-2xl border-[1.5px] border-line p-3">
            <div className="flex flex-wrap justify-between gap-x-3"><b className="min-w-0 break-words">{l.name}</b>{a.kind !== 'needs' && <span className={`tabular-nums ${l.cents < l.asked ? 'font-semibold text-bad' : ''}`}>{lineSays(l, money)}</span>}</div>
            {l.words && <p className="mt-1 break-words"><span className="text-mute">They say:</span> {l.words}{l.code && ` (code ${l.code})`}</p>}
        </li>)}</ul>
    );
}

/** Two looks before money is written down: the account of the centre, and the amount. */
function Book({ c, a }: { c: ClaimFile; a: Answer & { suggest: number } }) {
    const form = useForm({ answer: a.id, amount: a.suggest ? typed(a.suggest) : '0', seen: false });
    const errors = form.errors as Record<string, string | undefined>;
    const nothing = a.cents === 0;
    return (
        <form noValidate className="mt-4 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/claims/${c.id}/answer/book`, { preserveScroll: true }); }}>
            {!nothing && <Field label="What came into your account?" unit="in Rand" htmlFor="came" error={errors.amount}><input id="came" inputMode="decimal" autoComplete="off" maxLength={15} value={form.data.amount} onChange={(e) => { form.setData('amount', e.target.value); form.clearErrors('amount'); }} /></Field>}
            {a.suggest < a.cents && <p>A payment stands on the bill already. Only {money(a.suggest)} is still open.</p>}
            <label className="flex min-h-11 items-start gap-3"><input type="checkbox" className={box} checked={form.data.seen} onChange={(e) => { form.setData('seen', e.target.checked); form.clearErrors('seen'); }} /><span>{nothing ? 'I have read why' : 'I have seen this money in the account of the centre'}</span></label>
            {wrong(errors.seen ?? errors.answer)}
            <Button type="submit" icon={nothing ? CircleCheckBig : HandCoins} className="min-h-14 sm:justify-self-start" disabled={form.processing}>{nothing ? 'Read' : 'Write down the payment'}</Button>
        </form>
    );
}

/** The statement of the medical aid, line by line. */
function ByHand({ c, a, onDone }: { c: ClaimFile; a: AnswerSide; onDone: () => void }) {
    const form = useForm({ key: newKey(), day: a.today, reference: '', needs: false, words: '', lines: c.lines.map((l) => ({ amount: typed(l.cents), words: '' })) });
    const errors = form.errors as Record<string, string | undefined>;
    const put = (i: number, what: 'amount' | 'words', v: string) => { form.setData('lines', form.data.lines.map((l, k) => (k === i ? { ...l, [what]: v } : l))); form.clearErrors(); };
    return (
        <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/claims/${c.id}/answer`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <div className="grid gap-3 sm:grid-cols-2"><Field label="Day of the answer" htmlFor="answer-day" error={errors.day}><input id="answer-day" type="date" max={a.today} value={form.data.day} onChange={(e) => { form.setData('day', e.target.value); form.clearErrors('day'); }} /></Field>
                <Field label="Their reference" unit="if there is one" htmlFor="answer-reference" error={errors.reference}><input id="answer-reference" maxLength={60} autoComplete="off" value={form.data.reference} onChange={(e) => form.setData('reference', e.target.value)} /></Field></div>
            <label className="flex min-h-11 items-start gap-3"><input type="checkbox" className={box} checked={form.data.needs} onChange={(e) => { form.setData('needs', e.target.checked); form.clearErrors(); }} /><span>They want to know more before they decide</span></label>
            {form.data.needs ? <Field label="What do they want to know?" htmlFor="answer-words" error={errors.words}><input id="answer-words" maxLength={300} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
                : c.lines.map((l, i) => <fieldset key={l.id} className="grid gap-3 rounded-2xl border-[1.5px] border-line p-3 sm:grid-cols-[1fr_2fr]"><legend className="px-1 font-semibold">{l.name}, {money(l.cents)}</legend>
                    <Field label="They pay" unit="in Rand" htmlFor={`pays-${i}`} error={errors[`lines.${i}.amount`]}><input id={`pays-${i}`} inputMode="decimal" autoComplete="off" maxLength={15} value={form.data.lines[i]!.amount} onChange={(e) => put(i, 'amount', e.target.value)} /></Field>
                    <Field label="Why less?" unit="as it stands there" htmlFor={`why-${i}`} error={errors[`lines.${i}.words`]}><input id={`why-${i}`} maxLength={300} autoComplete="off" value={form.data.lines[i]!.words} onChange={(e) => put(i, 'words', e.target.value)} /></Field></fieldset>)}
            {wrong(errors.lines ?? errors.key)}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="min-h-14" disabled={form.processing}>Save the answer</Button></div>
        </form>
    );
}

/** What the medical aid pays, why not more, and the one next step. */
export function AnswerCard({ c, a }: { c: ClaimFile; a: AnswerSide }) {
    const [hand, setHand] = useState(false);
    const [again, setAgain] = useState(false);
    const n = a.now;
    const rest = n?.confirmed && n.kind !== 'needs' && a.open > 0;
    return (
        <Card area={n ? answerAreas[n.kind] : 'centres'} title={n ? answerWords[n.kind].title : hand ? 'What do they say?' : 'No answer about the money yet'} note={n ? `Answer of ${day(n.day)}${n.reference && `, reference ${n.reference}`}` : a.due ? `The medical aid has to answer by ${day(a.due)}` : undefined}>
            {hand ? <ByHand c={c} a={a} onDone={() => setHand(false)} /> : n ? <>
                {n.kind === 'less' && <p className="mb-3 text-lg"><b className="num text-3xl">{money(n.cents)}</b> of {money(n.lines.reduce((s, l) => s + l.asked, 0))}</p>}
                {n.words && <p className="mb-3 rounded-2xl bg-[#fff1cf] p-3.5 break-words"><b>They say:</b> {n.words}</p>}
                <Lines a={n} />
                {n.kind === 'needs' ? <><p className="mt-3">{answerWords.needs.todo}</p>{again ? <WordsForm path={`/centre/claims/${c.id}/answer/more`} name="words" label="What did you send?" button="It is sent" onDone={() => setAgain(false)} /> : <Button className="mt-3 min-h-14 max-sm:w-full" onClick={() => setAgain(true)}>I have sent it</Button>}</>
                    : !n.confirmed ? <><p className="mt-3">{answerWords[n.kind].todo}</p><Book c={c} a={n} /></>
                        : <p className="mt-3">{n.confirmed.cents > 0 ? `${money(n.confirmed.cents)} written down` : 'Read'} by {n.confirmed.by}, {when(n.confirmed.at)}.</p>}
                {rest && <div className="mt-3 rounded-2xl border-[1.5px] border-warn bg-[#fffaf0] p-3.5"><p className="text-lg"><b>{money(a.open)} is still open.</b> Who pays it?</p>{n.until && <p className="mt-1">You can ask again until {day(n.until)}. {leftWords(daysTo(a.today, n.until))}.</p>}
                    {again ? <WordsForm path={`/centre/claims/${c.id}/back`} name="words" more={{ theirs: true }} label="What do you correct?" button="Open it again" onDone={() => setAgain(false)} />
                        : <div className="mt-3 flex flex-wrap gap-2.5"><Button className="max-sm:w-full" onClick={() => router.visit(`/centre/bills/${c.billId}`)}>The patient pays, on the bill</Button><Button quiet className="max-sm:w-full" onClick={() => setAgain(true)}>Correct it and ask again</Button></div>}</div>}
                {n.confirmed && <Button quiet icon={PencilLine} className={`mt-3 ${small}`} onClick={() => setHand(true)}>Another answer came</Button>}
            </> : <><p className="mb-3">{c.link?.works && c.given?.way === 'Through the link' ? 'The program asks for it each hour. ' : ''}If the answer came on paper or by email, write it down here.</p><Button quiet icon={PencilLine} onClick={() => setHand(true)}>Write down the answer</Button></>}
            {a.before.length > 0 && <details className="mt-4"><summary className="flex min-h-11 cursor-pointer items-center font-semibold">Answers before ({a.before.length})</summary><ul className="grid gap-3">{a.before.map((b) => <li key={b.id}><p className="mb-1.5 flex flex-wrap items-center gap-2"><Pill area={answerAreas[b.kind]}>{answerWords[b.kind].title}</Pill>{day(b.day)}</p>{b.words && <p className="mb-1.5 break-words">They say: {b.words}</p>}<Lines a={b} /></li>)}</ul></details>}
        </Card>
    );
}
