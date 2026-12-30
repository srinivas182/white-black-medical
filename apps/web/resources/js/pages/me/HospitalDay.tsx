import { newKey } from '@bwm/domain/bill';
import { bellFirst, dayHead, endsAt, lineTime, mealState, needKinds, needState, needWords, sortLines, type MealRow, type MyDayPage, type MyDayRow, type NeedKind } from '@bwm/domain/hospital-day';
import { t } from '@bwm/domain/words';
import { router, useForm } from '@inertiajs/react';
import { BedDouble, BedSingle, BellRing, Check, Clock4, GlassWater, HeartHandshake, HeartPulse, MessageCircleQuestion, MessagesSquare, Stethoscope, TriangleAlert, Utensils, X, type LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { MyShell, shortDay } from '@/kit/MyShell';
import { small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { useLive } from '@/kit/useLive';
import { VisitCard } from '@/kit/visits';

const icons: Record<NeedKind, LucideIcon> = { worse: TriangleAlert, pain: HeartPulse, toilet: HeartHandshake, water: GlassWater, warm: BedSingle, talk: MessagesSquare };
const path = (r: MyDayRow, step: string) => `/me/stay/${r.link}/day/${r.id}/${step}`;

const Bell = () => <p className="flex items-start gap-3 rounded-2xl bg-[#fde7ea] p-4 text-lg"><BellRing size={26} aria-hidden className="mt-0.5 shrink-0 text-bad" /><span><b>{t`This is not the bell.`}</b> {t`If you feel worse, or it cannot wait, press the bell at your bed or call out.`}</span></p>;

function Needs({ r }: { r: MyDayRow }) {
    const [pick, setPick] = useState<NeedKind | null>(null);
    const form = useForm<{ key: string; kind: NeedKind | ''; words: string }>({ key: newKey(), kind: '', words: '' });
    const send = (kind: NeedKind) => { form.transform((d) => ({ key: d.key, kind, words: d.words || null }) as never); form.post(path(r, 'needs'), { preserveScroll: true, onSuccess: (p) => { if (taken(p)) { setPick(null); form.setData({ key: newKey(), kind: '', words: '' }); } } }); };
    const open = r.needs.filter((n) => !n.done);
    const ended = r.needs.filter((n) => n.done);
    return (
        <Card area="support" title={t`What do you need?`} note={t`Tap once. The ward sees it, with the time`}>
            {pick ? <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); send(pick); }}>
                <p className="font-head text-xl font-bold">{needWords(pick)}</p>
                {bellFirst(pick) && <p className="rounded-2xl bg-[#fde7ea] p-3.5"><b>{t`Press the bell now.`}</b> {t`Then send it here too, so the ward knows why.`}</p>}
                {pick === 'water' && !r.eats && <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>{t`You may not eat or drink right now.`}</b> {t`Ask your nurse first.`}</p>}
                <Field label={t`Do you want to say more?`} unit={t`can stay empty`} htmlFor="need-words" error={form.errors.words}><input id="need-words" maxLength={200} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setPick(null)}>{t`Back`}</Button><Button type="submit" className="min-h-14 flex-1" disabled={form.processing}>{t`Tell the ward`}</Button></div>
            </form> : <ul className="grid grid-cols-2 gap-2.5 sm:grid-cols-3 xl:grid-cols-6">{needKinds.map((k) => { const Icon = icons[k]; const on = open.some((n) => n.kind === k); return <li key={k}><button type="button" disabled={on} onClick={() => setPick(k)} className={`grid min-h-28 w-full place-items-center gap-1.5 rounded-3xl border-2 p-3 text-center font-head text-lg font-bold ${bellFirst(k) ? 'border-bad text-bad' : 'border-line'} ${on ? 'bg-k-tint' : 'bg-white hover:bg-k-tint'}`}><Icon size={30} aria-hidden /><span className="leading-tight">{needWords(k)}</span></button></li>; })}</ul>}
            {open.length > 0 && <ul className="mt-4 grid gap-2.5" aria-label={t`On its way`}>{open.map((n) => <li key={n.id} className="flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><span className="min-w-36 flex-1"><b className="font-head text-lg">{needWords(n.kind)}</b>{n.words && <span className="block break-words">{n.words}</span>}<span className="block text-mute">{needState(n)}, {n.at.slice(11)}</span></span><Button quiet icon={X} className={small} aria-label={t`Take back: ${needWords(n.kind)}`} onClick={() => router.post(path(r, `needs/${n.id}/back`), {}, { preserveScroll: true })}>{t`Take back`}</Button></li>)}</ul>}
            {ended.length > 0 && <details className="mt-2"><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">{t`Before`} ({ended.length})</summary><ul className="grid gap-1.5">{ended.map((n) => <li key={n.id} className="flex justify-between gap-3 border-b border-line pb-1.5"><span>{needWords(n.kind)}</span><span className="text-mute">{needState(n)}, {n.done!.at.slice(11)}</span></li>)}</ul></details>}
        </Card>
    );
}

function Meal({ r, m }: { r: MyDayRow; m: MealRow }) {
    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    const choose = (dish: string | null) => { setBusy(true); router.post(path(r, 'meals'), { key: newKey(), day: m.day, meal: m.meal, dish }, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) setOpen(false); }, onFinish: () => setBusy(false) }); };
    const may = r.eats && m.open && m.dishes.length > 0;
    return (
        <li className="grid gap-3 rounded-2xl border-[1.5px] border-line p-3.5">
            <div className="flex flex-wrap items-center gap-3"><span className="w-20 shrink-0"><b className="num block font-head text-xl">{m.at}</b><span className="text-mute">{m.day === r.today ? t`Today` : t`Tomorrow`}</span></span><span className="min-w-36 flex-1"><b className="font-head text-lg break-words">{m.name}</b><span className="block break-words">{mealState(m, r.eats)}</span>{may && <span className="block text-mute">{endsAt(m, r.today)}</span>}</span>
                {may && !open && <Button quiet={m.choice !== null && m.choice.fits} className={small} aria-label={`${m.choice ? t`Change` : t`Choose`}: ${m.name}, ${m.day === r.today ? t`Today` : t`Tomorrow`}`} onClick={() => setOpen(true)}>{m.choice ? t`Change` : t`Choose`}</Button>}</div>
            {open && may && <div className="grid gap-2.5">{m.dishes.map((d) => <button key={d.id} type="button" disabled={busy || d.same.length > 0} aria-pressed={m.choice?.dish === d.id} onClick={() => choose(d.id)} className={`grid min-h-14 gap-0.5 rounded-2xl border-2 p-3 text-left ${m.choice?.dish === d.id ? 'border-k bg-k-tint' : d.same.length ? 'border-line bg-[#f4f6fb]' : 'border-line bg-white hover:bg-k-tint'}`}><b className="font-head text-lg break-words">{d.name}</b><span className="break-words">{t`In it:`} {d.words}</span>{d.same.length > 0 && <span className="font-semibold text-bad">{t`This word stands in your allergies: ${d.same.join(', ')}. Ask your nurse.`}</span>}</button>)}
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setOpen(false)}>{t`Back`}</Button><Button quiet disabled={busy} onClick={() => choose(null)}>{t`I do not want to eat then`}</Button></div></div>}
        </li>
    );
}

function Questions({ r }: { r: MyDayRow }) {
    const form = useForm({ key: newKey(), words: '' });
    return (
        <Card area="control" title={t`Questions for the round`} note={t`Write them down before the doctor comes`}>
            <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(path(r, 'questions'), { preserveScroll: true, onSuccess: (p) => { if (taken(p)) form.setData({ key: newKey(), words: '' }); } }); }}>
                <Field label={t`Your question`} unit={t`you can speak it with the microphone of your keyboard`} htmlFor="round-question" error={form.errors.words}><textarea id="round-question" rows={2} maxLength={400} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
                <Button type="submit" icon={MessageCircleQuestion} className="min-h-14 justify-self-start max-sm:w-full" disabled={form.processing}>{t`Ask the doctor`}</Button>
            </form>
            {r.questions.length > 0 && <ul className="mt-4 grid gap-2.5">{r.questions.map((q) => <li key={q.id} className="grid gap-2 rounded-2xl border-[1.5px] border-line p-3.5"><p className="font-head text-lg font-bold break-words">{q.words}</p>
                {q.answer ? <div className="rounded-2xl bg-k-tint p-3.5"><p className="break-words">{q.answer.words ?? t`You talked about it at the bed.`}</p><p className="text-mute">{q.answer.by}, {q.answer.at.slice(11)}</p></div>
                    : <div className="flex flex-wrap items-center justify-between gap-2"><span className="text-mute">{t`Waits for the round`}</span><Button quiet icon={X} className={small} aria-label={t`Take back: ${q.words}`} onClick={() => router.post(path(r, `questions/${q.id}/back`), {}, { preserveScroll: true })}>{t`Take back`}</Button></div>}</li>)}</ul>}
        </Card>
    );
}

function One({ r, stale }: { r: MyDayRow; stale: boolean }) {
    const head = dayHead(r);
    const chosen = r.meals.filter((m) => m.choice?.fits).length;
    const lines = (day: string) => sortLines(r.lines.filter((l) => l.day === day));
    const days = [...new Set([r.today, ...r.lines.map((l) => l.day)])].sort();
    return (
        <>
            <section className="hero rounded-3xl p-5 lg:p-7"><p className="font-semibold">{t`What comes next`}</p><h2 className="text-3xl break-words">{head.title}</h2><p className="mt-1.5 text-lg">{head.text}</p>{stale ? <p role="alert" className="mt-2 font-semibold text-bad">{t`Nothing new comes in. Look at your internet. In a hurry press the bell.`}</p> : <p className="mt-2 text-mute">{t`Fresh at ${r.at}`}</p>}</section>
            <div className="mt-4 grid gap-4"><Bell /><Needs r={r} /></div>
            <Tiles tiles={[
                { area: 'centres', icon: BedDouble, value: r.nurse ?? t`Ask the ward`, label: t`Looks after you now` }, { area: 'control', icon: Stethoscope, value: r.doctor ?? t`Not yet`, label: t`Doctor today` },
                { area: 'money', icon: Utensils, value: r.eats ? t`${chosen} of ${r.meals.length}` : t`Nothing`, label: t`Meals chosen`, note: r.eats ? undefined : t`You may not eat or drink right now` }, { area: 'day', icon: MessageCircleQuestion, value: String(r.questions.filter((q) => !q.answer).length), label: t`Open questions` },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <div className="grid gap-4">
                    <Card area="day" title={t`Your day`} note={t`Times are about. In a hospital somebody else can need help first`}>{days.map((d) => <div key={d} className="mb-3 last:mb-0"><h3 className="mb-2 text-lg">{d === r.today ? t`Today` : t`Tomorrow, ${shortDay(d)}`}</h3>{lines(d).length === 0 ? <p>{t`The ward has not written anything yet.`}</p> : <ol className="grid gap-2">{lines(d).map((l) => <li key={l.id} className={`flex items-start gap-3 rounded-2xl p-3 ${l.state === 'done' ? 'bg-[#f4f6fb] text-mute' : 'bg-k-tint'}`}>{l.state === 'done' ? <Check size={24} aria-hidden className="mt-0.5 shrink-0" /> : <Clock4 size={24} aria-hidden className="mt-0.5 shrink-0" />}<span className="min-w-0"><b className="font-head text-lg break-words">{l.words}</b><span className="block">{lineTime(l)}</span></span></li>)}</ol>}</div>)}</Card></div>
                <div className="grid gap-4"><Questions r={r} />
                    {(r.meals.length > 0 || !r.eats) && <Card area="money" title={t`Your meals`} note={r.kind ? t`Your food now: ${r.kind}` : undefined}>
                        {!r.eats && <p className="mb-3 rounded-2xl bg-[#fde7ea] p-3.5 text-lg"><b>{t`You may not eat or drink right now.`}</b> {t`Not even water, until your nurse says yes.`}</p>}
                        <p className="mb-3 rounded-2xl bg-[#fff1cf] p-3.5 break-words">{r.allergies.length ? <><b>{t`The hospital knows these allergies:`}</b> {r.allergies.join('; ')}. {t`Is something missing? Tell your nurse before you eat.`}</> : <><b>{t`Nobody has written down an allergy.`}</b> {t`Do you have one? Tell your nurse before you eat.`}</>}</p>
                        <ul className="grid gap-2.5">{r.meals.map((m) => <Meal key={`${m.day}${m.meal}`} r={r} m={m} />)}</ul></Card>}
                    {r.visits && <Card title={t`When people may visit`}><VisitCard v={r.visits} today={r.today} /></Card>}</div>
            </div>
        </>
    );
}

/** My day in hospital: what comes next, what I need, what I eat, and what I want to ask. */
export default function HospitalDay({ page }: { page: MyDayPage }) {
    const { stale } = useLive('page', page, 30);
    const [at, setAt] = useState(page.rows[0]?.id ?? '');
    const r = page.rows.find((x) => x.id === at) ?? page.rows[0];
    return (
        <MyShell at="visits" title={t`My day in hospital`} under={r?.centre ?? t`Your stay`}>
            {page.rows.length > 1 && <div className="mb-4 flex flex-wrap gap-2" role="group" aria-label={t`Which stay?`}>{page.rows.map((x) => <Button key={x.id} quiet={x.id !== r?.id} aria-pressed={x.id === r?.id} onClick={() => setAt(x.id)}>{x.who}</Button>)}</div>}
            {r && !r.self && <div className="mb-3"><Pill area="support">{t`For ${r.who}`}</Pill></div>}
            {r ? <One key={r.id} r={r} stale={stale} /> : <Card title={t`You are not in hospital now`}><p>{t`When you are in a hospital that works with us, you see here what comes next, choose your meals and ask questions. For that you need a code from the hospital once.`}</p></Card>}
            <Button quiet className="mt-4 max-sm:w-full" onClick={() => router.visit('/me/stay')}>{t`Your stay`}</Button>
        </MyShell>
    );
}
