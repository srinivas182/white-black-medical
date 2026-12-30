import { newKey } from '@bwm/domain/bill';
import { answerWords, leftWords, nextStop, operationSteps, type MyOperationPage, type MyOperationRow, type SheetText } from '@bwm/domain/before-operation';
import { spoken, t } from '@bwm/domain/words';
import { router, useForm } from '@inertiajs/react';
import { BookOpenText, Check, Clock, Languages, MessageCircleQuestion, UtensilsCrossed, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { MyShell, shortDay } from '@/kit/MyShell';
import { Chips, small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field } from '@/kit/ui';

const path = (r: MyOperationRow, step: string) => `/me/stay/${r.link}/operation/${r.id}/${step}`;
const clock = (at: string) => `${shortDay(at.slice(0, 10))}, ${at.slice(11)}`;

/** The clock of the server goes on. The one of this device can be wrong, and here it matters. */
function useServerClock(now: number): number {
    const [at, setAt] = useState(now);
    useEffect(() => { const began = performance.now(); setAt(now); const timer = setInterval(() => setAt(now + (performance.now() - began) / 1000), 10_000); return () => clearInterval(timer); }, [now]);
    return at;
}

function Times({ r, x, now }: { r: MyOperationRow; x: SheetText; now: number }) {
    const [busy, setBusy] = useState(false);
    if (r.stops.length === 0) return null;
    return (
        <Card area="store" title={t`Until when to eat and drink`} note={t`The hours come from your hospital`}>
            {r.at === null ? <p className="rounded-2xl bg-[#fff1cf] p-4 text-lg"><b>{t`The hospital has not said yet when it begins.`}</b> {t`As soon as it does, you see the exact times here and get a message. Nothing by the day before? Then call the hospital.`}</p> : <>
                <ul className="grid gap-3">{r.stops.map((s) => { const over = s.stamp! <= now; return (
                    <li key={s.key} className={`flex flex-wrap items-center gap-x-4 gap-y-1 rounded-2xl border-2 p-4 ${over ? 'border-bad bg-[#fff5f6]' : 'border-line'}`}><div className="min-w-44 flex-1"><p className="font-head text-xl font-bold break-words">{x.stops[s.key]}</p><p className={over ? 'font-semibold text-bad' : ''}>{over ? t`Not any more` : t`You may until then. ${leftWords(s.stamp! - now)} left`}</p></div>
                        <p className="text-right"><span className="block text-mute">{over ? t`since` : t`until`}</span><b className="num block font-head text-3xl">{s.until!.slice(11)}</b><span>{shortDay(s.until!.slice(0, 10))}</span></p></li>); })}</ul>
                <p className="mt-3">{t`Did you eat or drink later than that? Say it, also when you are here already. It is no shame, and it keeps you safe.`}</p>
                {r.timesRead ? <p className="mt-3 flex items-center gap-2 font-semibold"><Check size={22} aria-hidden className="text-good" />{t`You know these times.`}</p> : r.open && <Button icon={Check} className="mt-4 min-h-16 w-full text-lg" disabled={busy} onClick={() => router.post(path(r, 'times'), { sheet: r.sheet, at: r.stamp, key: newKey() }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>{t`I know until when I may eat and drink`}</Button>}</>}
        </Card>
    );
}

function Questions({ r, x }: { r: MyOperationRow; x: SheetText }) {
    const [again, setAgain] = useState(false);
    const form = useForm<{ sheet: string; key: string; answers: Record<string, string> }>({ sheet: r.sheet, key: newKey(), answers: r.said?.answers ?? r.before });
    const errors = form.errors as Record<string, string | undefined>;
    const put = (k: string, v: string) => { form.setData('answers', { ...form.data.answers, [k]: v }); form.clearErrors(); };
    if (r.questions.length === 0) return null;
    if (r.said && !again) return (
        <Card area="centres" title={t`Questions of the hospital`} note={t`Sent on ${clock(r.said.at)}`}><dl className="grid gap-2.5">{r.questions.map((q) => <div key={q.key} className="border-b border-line pb-2.5 last:border-0"><dt className="break-words">{x.questions[q.key]}</dt><dd className="font-head text-lg font-bold break-words">{answerWords(r.said!.answers[q.key] ?? '')}</dd></div>)}</dl>{r.open && <Button quiet className={`${small} mt-3`} onClick={() => { form.setData('key', newKey()); setAgain(true); }}>{t`Change my answers`}</Button>}</Card>
    );
    return (
        <Card area="centres" title={t`Questions of the hospital`} note={t`Take your time. "I do not know" is an answer too`}>
            {!r.said && Object.keys(r.before).length > 0 && <p className="mb-4 rounded-2xl bg-[#fff1cf] p-3.5">{t`The hospital has new questions. Your old answers are filled in. Look at them and send them again.`}</p>}
            <form noValidate className="grid gap-5" onSubmit={(e) => { e.preventDefault(); form.post(path(r, 'answers'), { preserveScroll: true, onSuccess: (p) => { if (taken(p)) setAgain(false); } }); }}>
                {r.questions.map((q) => (q.kind === 'yesno' ? <Chips key={q.key} label={x.questions[q.key]!} about={x.questions[q.key]!} options={[['yes', t`Yes`], ['no', t`No`], ['unknown', t`I do not know`]]} value={(form.data.answers[q.key] ?? '') as 'yes' | ''} onPick={(v) => put(q.key, v)} error={errors[`answers.${q.key}`]} />
                    : <Field key={q.key} label={x.questions[q.key]!} htmlFor={`answer-${q.key}`} error={errors[`answers.${q.key}`]}><textarea id={`answer-${q.key}`} rows={2} maxLength={400} value={form.data.answers[q.key] ?? ''} onChange={(e) => put(q.key, e.target.value)} /></Field>))}
                <div className="flex flex-wrap gap-2.5">{again && <Button quiet onClick={() => setAgain(false)}>{t`Back`}</Button>}<Button type="submit" className="min-h-14 flex-1" disabled={form.processing || !r.open}>{t`Send my answers`}</Button></div>
            </form>
        </Card>
    );
}

function Read({ r, x, lang }: { r: MyOperationRow; x: SheetText; lang: string }) {
    const [busy, setBusy] = useState(false);
    const [no, setNo] = useState(false);
    const form = useForm({ sheet: r.sheet, key: newKey(), words: '' });
    const post = (step: string, more: Record<string, string>) => router.post(path(r, step), { sheet: r.sheet, key: newKey(), ...more }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    return (
        <Card area="support" title={t`What you should know`} note={t`Written by your hospital, signed by a doctor`}>
            <div className="grid gap-4" lang={lang}>{r.parts.map((k) => <section key={k}><h3 className="text-xl break-words">{x.parts[k]!.title}</h3><p className="mt-1 text-lg break-words whitespace-pre-line">{x.parts[k]!.words}</p></section>)}</div>
            <p className="mt-5 rounded-2xl bg-[#e8ecff] p-4 text-lg"><b>{t`Reading this is not a yes.`}</b> {t`A doctor talks with you first. You may ask everything, you may say no, and you may change your mind.`}{!r.self && ` ${t`Ask the hospital who has to say yes for a child.`}`}</p>
            {r.read ? <p className="mt-3 flex items-center gap-2 font-semibold"><Check size={22} aria-hidden className="text-good" />{t`You have read it. Language: ${r.read}`}</p> : r.open && !r.no && <Button icon={Check} className="mt-4 min-h-14 w-full" disabled={busy} onClick={() => post('read', { lang })}>{t`I have read it`}</Button>}
            {r.open && !r.no && (no ? <form noValidate className="mt-4 grid gap-3 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post(path(r, 'no'), { preserveScroll: true, onSuccess: (p) => { if (taken(p)) setNo(false); } }); }}>
                <Field label={t`Do you want to say why?`} unit={t`can stay empty`} htmlFor="no-words" error={form.errors.words}><textarea id="no-words" rows={2} maxLength={400} value={form.data.words} onChange={(e) => form.setData('words', e.target.value)} /></Field>
                <p>{t`Your care goes on. Somebody of the hospital talks with you about what else is possible.`}</p><div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setNo(false)}>{t`Back`}</Button><Button type="submit" disabled={form.processing}>{t`Tell the hospital`}</Button></div></form>
                : <Button quiet icon={X} className="mt-3 max-sm:w-full" onClick={() => setNo(true)}>{t`I do not want this operation`}</Button>)}
        </Card>
    );
}

/** The own copy of the yes. Taking it back is as easy as before. */
function Said({ r }: { r: MyOperationRow }) {
    const y = r.yes;
    if (!y) return null;
    return (
        <Card area={y.counts ? 'money' : 'store'} title={y.counts ? t`You said yes` : t`This yes does not count any more`} note={t`To ${y.doctor}, ${clock(y.at)}`}>
            <p className="font-head text-xl font-bold break-words">{y.what}</p><p className="font-bold">{y.side}</p>
            <p className="mt-2">{y.name}. {y.words === null ? t`The signed paper is at the hospital.` : ''}</p>
            {y.words && <details><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">{t`What was signed`}</summary><p lang={y.lang} className="break-words whitespace-pre-line">{y.words}</p></details>}
            <p className="mt-3">{y.counts ? t`Is something wrong here, the operation or the side? Call the hospital today. You may take your yes back at any time.` : t`A doctor talks with you again before anything is done.`}</p>
        </Card>
    );
}

function Ask({ r }: { r: MyOperationRow }) {
    const form = useForm({ sheet: r.sheet, key: newKey(), words: '' });
    return (
        <Card area="control" title={t`Your questions`} note={t`Something is not clear? Ask before the day`}>
            {r.open && <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(path(r, 'ask'), { preserveScroll: true, onSuccess: (p) => { if (taken(p)) form.setData({ sheet: r.sheet, key: newKey(), words: '' }); } }); }}><Field label={t`Your question`} unit={t`you can speak it with the microphone of your keyboard`} htmlFor="operation-question" error={form.errors.words}><textarea id="operation-question" rows={2} maxLength={400} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field><Button type="submit" quiet icon={MessageCircleQuestion} className="min-h-14 justify-self-start max-sm:w-full" disabled={form.processing}>{t`Ask the hospital`}</Button></form>}
            {r.asks.length > 0 && <ul className="mt-4 grid gap-2.5">{r.asks.map((a) => <li key={a.id} className="grid gap-2 rounded-2xl border-[1.5px] border-line p-3.5"><p className="font-head text-lg font-bold break-words">{a.words}</p>{a.reply ? <div className="rounded-2xl bg-k-tint p-3.5"><p className="break-words">{a.reply.words ?? t`You talked about it.`}</p><p className="text-mute">{a.reply.by}, {clock(a.reply.at)}</p></div> : <p className="text-mute">{t`The hospital has not answered yet.`}</p>}</li>)}</ul>}
        </Card>
    );
}

function One({ r }: { r: MyOperationRow }) {
    const mine = spoken();
    const [lang, setLang] = useState(r.langs.some((l) => l.key === mine) ? mine : 'en');
    const [busy, setBusy] = useState(false);
    const now = useServerClock(r.now);
    const x = r.texts[lang] ?? r.texts.en!;
    const [done, all] = operationSteps(r);
    const next = nextStop(r, now);
    return (
        <>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{r.no ? t`You said that you do not want it` : r.ready ? t`${r.who} is ready` : t`Before the operation of ${r.who}`}</h2><p className="mt-1.5 text-lg break-words">{x.name}. {r.at ? t`It begins most likely on ${clock(r.at)}.` : t`${shortDay(r.day)}, the hospital says the time later.`} {r.centre}.</p></section>
            {r.no && <div className="mt-4 flex flex-wrap items-center gap-3 rounded-2xl bg-[#fff1cf] p-4 text-lg"><p className="min-w-56 flex-1"><b>{t`The hospital sees it.`}</b> {t`Somebody talks with you. Is the day near? Then call.`}</p>{r.open && <Button quiet disabled={busy} onClick={() => router.post(path(r, 'again'), { sheet: r.sheet, key: newKey() }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>{t`I want to prepare for it again`}</Button>}</div>}
            <Tiles tiles={[{ area: 'centres', icon: Check, value: t`${done} of ${all}`, label: t`Steps done` }, { area: 'store', icon: UtensilsCrossed, value: next ? leftWords(next.stamp! - now) : r.stops.length === 0 ? t`Ask` : r.at ? t`Nothing more` : t`Not known`, label: t`Until something ends`, note: next ? x.stops[next.key] : undefined }, { area: 'control', icon: MessageCircleQuestion, value: String(r.asks.filter((a) => a.reply).length), label: t`Answers for you`, note: t`${r.asks.length} asked` }, { area: 'support', icon: Languages, value: String(r.langs.length), label: t`Languages` }]} />
            {r.langs.length > 1 && <div className="mt-4"><Chips label={t`In which language do you want to read it?`} options={r.langs.map((l) => [l.key, l.title])} value={lang} onPick={setLang} /></div>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2"><div className="grid min-w-0 gap-4"><Times r={r} x={x} now={now} /><Questions key={r.sheet} r={r} x={x} /></div><div className="grid min-w-0 gap-4"><Said r={r} /><Read r={r} x={x} lang={lang} /><Ask r={r} /></div></div>
            {!r.open && <p className="mt-4 text-mute">{t`You are in the hospital now. Say everything to the people there.`}</p>}
        </>
    );
}

/** Before an operation: until when to eat, what the hospital asks, and what will be done. */
export default function Operation({ page: { rows } }: { page: MyOperationPage }) {
    const [at, setAt] = useState(rows[0]?.id ?? '');
    const r = rows.find((x) => x.id === at) ?? rows[0];
    return (
        <MyShell at="visits" title={t`Before the operation`} under={t`Prepare at home`}>
            {rows.length > 1 && <div className="mb-4 flex flex-wrap gap-2" role="group" aria-label={t`Which one?`}>{rows.map((x) => <Button key={x.id} quiet={x.id !== r?.id} aria-pressed={x.id === r?.id} onClick={() => setAt(x.id)}>{x.who}, {shortDay(x.day)}</Button>)}</div>}
            {r ? <One key={r.id} r={r} /> : <Card title={t`No operation is planned`}><p className="flex items-start gap-2"><BookOpenText size={22} aria-hidden className="mt-0.5 shrink-0" />{t`When a hospital plans one with you, you read here what will be done and until when to eat and drink. For that you need a code from the hospital once.`}</p></Card>}
            <Button quiet icon={Clock} className="mt-4 max-sm:w-full" onClick={() => router.visit('/me/stay')}>{t`Your stay`}</Button>
        </MyShell>
    );
}
