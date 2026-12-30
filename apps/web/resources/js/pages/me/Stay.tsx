import { aidWords, firstForm, stayDays, stayNights, staySteps, type MyStayPage, type MyStayRow } from '@bwm/domain/stay-ahead';
import { myAidWords, type MyCosts } from '@bwm/domain/stay-cases';
import { unitWords, type EstimateLine } from '@bwm/domain/stay-prices';
import { money } from '@bwm/domain/place';
import { t } from '@bwm/domain/words';
import { router, useForm } from '@inertiajs/react';
import { Backpack, CalendarDays, Check, ClipboardList, Coins, FileText, X } from 'lucide-react';
import { useState } from 'react';
import { MyShell, shortDay } from '@/kit/MyShell';
import { taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

const path = (r: MyStayRow, step: string) => `/me/stay/${r.link}/${r.id}/${step}`;

function Form({ r, onDone }: { r: MyStayRow; onDone: () => void }) {
    const form = useForm(firstForm(r));
    const field = (k: keyof typeof form.data, label: string, unit?: string, rows = 0) => <Field label={label} unit={unit} htmlFor={`stay-${k}`} error={form.errors[k]}>{rows ? <textarea id={`stay-${k}`} rows={rows} maxLength={k === 'help' ? 300 : 1000} value={form.data[k]} onChange={(e) => form.setData(k, e.target.value)} /> : <input id={`stay-${k}`} type={k === 'callPhone' ? 'tel' : 'text'} maxLength={k === 'callPhone' ? 30 : k === 'callWho' ? 40 : k === 'food' ? 200 : 80} value={form.data[k]} onChange={(e) => { form.setData(k, e.target.value); form.clearErrors(k); }} />}</Field>;
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(path(r, 'form'), { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            {!r.health && (r.own?.medicines || r.own?.allergies) && <p className="rounded-2xl bg-[#e8ecff] p-3.5"><b>{t`From your passport.`}</b>{' '}{t`Read it once more. The hospital gets it only when you tap the button.`}</p>}
            {field('medicines', t`Medicines that you take`, t`with how much and when`, 3)}
            {field('allergies', t`Allergies`, t`also to food and plasters`, 2)}
            {field('more', t`Anything else about your health`, undefined, 2)}
            <div className="grid gap-4 sm:grid-cols-2">{field('callName', t`Whom can the hospital call?`)}{field('callPhone', t`Phone of this person`)}{field('callWho', t`Who is it?`, t`for example my sister`)}{field('food', t`Food`, t`what you do not eat`)}</div>
            {field('help', t`Do you need help with something?`, t`walking, hearing, reading, a language`, 2)}
            <div className="flex flex-wrap gap-2.5">{r.form && <Button quiet onClick={onDone}>{t`Back`}</Button>}<Button type="submit" className="min-h-14" disabled={form.processing}>{t`Send it to the hospital`}</Button></div>
        </form>
    );
}

function Paper({ r, p }: { r: MyStayRow; p: MyStayRow['papers'][number] }) {
    const [again, setAgain] = useState(false);
    const say = (yes: boolean) => router.post(path(r, `papers/${p.id}`), { yes }, { preserveScroll: true, onSuccess: () => setAgain(false) });
    return (
        <li className="grid gap-3 rounded-2xl border-[1.5px] border-line p-4">
            <div className="flex flex-wrap items-center justify-between gap-2"><h3 className="min-w-0 text-xl break-words">{p.title}</h3>{p.answer !== null && <Pill area={p.answer ? 'money' : 'support'} icon={p.answer ? Check : X}>{p.answer ? t`You said yes` : t`You said no`}</Pill>}</div>
            {p.answer === null || again ? (
                <>
                    <p className="break-words whitespace-pre-wrap">{p.body}</p><p className="rounded-2xl bg-[#f4f6fb] p-3.5 break-words"><b>{t`If you say no:`}</b> {p.no}</p>
                    <div className="flex flex-wrap gap-2.5"><Button icon={Check} aria-label={t`Yes: ${p.title}`} className="min-h-14 flex-1" onClick={() => say(true)}>{t`Yes`}</Button><Button quiet icon={X} aria-label={t`No: ${p.title}`} className="min-h-14 flex-1" onClick={() => say(false)}>{t`No`}</Button></div>
                </>) : <Button quiet className="justify-self-start" aria-label={`${t`Read or change it`}: ${p.title}`} onClick={() => setAgain(true)}>{t`Read or change it`}</Button>}
        </li>
    );
}

function One({ r }: { r: MyStayRow }) {
    const [writes, setWrites] = useState(!r.form);
    // The tick shows at once, also on a slow phone. Every tap sends the whole list, so a quick second tap loses nothing.
    const [packed, setPacked] = useState(() => r.things.filter((x) => x.packed).map((x) => x.id));
    const tick = (id: string) => { const now = packed.includes(id) ? packed.filter((x) => x !== id) : [...packed, id]; setPacked(now); router.post(path(r, 'packed'), { things: now }, { preserveScroll: true }); };
    const c = r.cost;
    if (r.state === 'off') return <Card title={r.centre} className="mt-4"><p>{t`The day ${shortDay(r.day)} for ${r.who} is called off. Questions? Please call the hospital.`}</p></Card>;
    return (
        <section aria-label={t`${r.who} at ${r.centre}`} className="mt-4 grid items-start gap-4 lg:grid-cols-2">
            <div className="grid gap-4">
                <Card title={t`1. What the hospital should know`} note={r.form ? t`Sent. You can change it until the day comes` : t`Takes about five minutes`}>
                    {writes ? <Form r={r} onDone={() => setWrites(false)} /> : <><p className="flex items-start gap-2"><Check size={22} aria-hidden className="mt-0.5 shrink-0" />{t`The hospital can read it. If you get a new medicine before the day, change it here.`}</p><Button quiet className="mt-3" onClick={() => setWrites(true)}>{t`Read or change it`}</Button></>}
                </Card>
                {r.papers.length > 0 && <Card title={t`2. Papers of the hospital`} note={t`Read them in peace. You may say no`}><ul className="grid gap-3">{r.papers.map((p) => <Paper key={`${p.id}${p.at}`} r={r} p={p} />)}</ul><p className="mt-3 text-mute">{t`None of them is a yes to an operation or a treatment. Your doctor talks with you about that.`}</p></Card>}
            </div>
            <div className="grid gap-4">
                <Card area="money" title={t`What it costs most likely`}>
                    {c ? <><div className="rounded-2xl bg-k-tint p-4"><p>{t`You pay most likely`}</p><p className="num text-2xl font-bold">{c.least === c.most ? money(c.most) : t`${money(c.least)} to ${money(c.most)}`}</p><p>{t`The whole stay costs about ${money(c.total)}.`}</p></div>{!!c.lines?.length && <details className="mt-2"><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">{t`How it was counted`}</summary><ul className="grid gap-1.5">{c.lines.map((l) => <li key={l.name} className="flex justify-between gap-4 border-b border-line pb-1.5"><span className="min-w-0 break-words">{l.name}<span className="block text-mute">{unitWords(l.unit, l.count)}</span></span><span className="num">{money(l.count * l.cents)}</span></li>)}</ul></details>}{c.words && <p className="mt-3 break-words"><b>{t`Not in it:`}</b> {c.words}</p>}<p className="mt-3">{t`This is an estimate, not a promise. It can be more when something else is needed. Your medical aid decides what it pays.`}</p></>
                        : <p>{t`The hospital has not written it yet. You may ask before you come.`}</p>}
                </Card>
                {r.aid && <Card title={t`Your medical aid`}><p>{aidWords(r.aid)}</p></Card>}
                {r.deposit && <Card title={t`Deposit`}><p>{t`The hospital asks for ${money(r.deposit.asked)} before the stay. ${money(r.deposit.paid)} is there.`}</p>{r.deposit.words && <p className="mt-2 break-words">{r.deposit.words}</p>}<p className="mt-2">{t`Pay it at the hospital, never by a link in a message. What is left after the bill goes back to you. In an emergency nobody waits for money.`}</p></Card>}
                {r.things.length > 0 && <Card title={t`What to bring`} note={t`Tick what is in your bag`}><ul className="grid gap-1">{r.things.map((x) => <li key={x.id}><label className="flex min-h-12 cursor-pointer items-center gap-3 rounded-xl px-2 hover:bg-k-tint"><input type="checkbox" className="size-6 shrink-0" checked={packed.includes(x.id)} onChange={() => tick(x.id)} /><span className={`break-words ${packed.includes(x.id) ? 'text-mute line-through' : ''}`}>{x.words}</span></label></li>)}</ul></Card>}
            </div>
        </section>
    );
}

const CostLines = ({ title, lines }: { title: string; lines: EstimateLine[] }) => <details><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">{title}</summary><ul className="grid gap-1.5">{lines.map((l) => <li key={l.name} className="flex justify-between gap-4 border-b border-line pb-1.5"><span className="min-w-0 break-words">{l.name}<span className="block text-mute">{unitWords(l.unit, l.count)}</span></span><span className="num whitespace-nowrap">{money(l.count * l.cents)}</span></li>)}</ul></details>;

/** While somebody is in hospital: no surprise at the end. */
function Now({ s }: { s: MyCosts }) {
    const c = s.cost;
    return (
        <section aria-label={t`${s.who} at ${s.centre}`} className="mb-4 grid gap-4">
            <div className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{t`${s.who} is in hospital`}</h2><p className="mt-1.5 text-lg">{t`${s.centre}, since ${shortDay(s.since)}`}</p>{s.aid && <p className="mt-1">{myAidWords(s.aid, shortDay)}</p>}</div>
            <Card area="money" title={t`What the stay costs`} note={t`An estimate, not a bill and not a promise`}>{c ? <div className="grid gap-3">
                <div className="rounded-2xl bg-k-tint p-4"><p>{t`You pay most likely`}</p><p className="num text-3xl font-bold">{c.least === c.most ? money(c.most) : t`${money(c.least)} to ${money(c.most)}`}</p>{c.paid > 0 && <p>{t`Your deposit of ${money(c.paid)} is here already.`}</p>}</div>
                <p>{t`Until ${shortDay(c.day)} the whole stay costs ${money(c.now)}.`} {c.whole !== null && c.end !== null ? t`Until ${shortDay(c.end)}, when you go home most likely, it is about ${money(c.whole)}.` : t`Nobody can say yet when you go home, so it can become more.`}</p>
                <CostLines title={t`How it was counted until now`} lines={c.nowLines} />{c.endLines && <CostLines title={t`How it was counted until the end`} lines={c.endLines} />}
                {c.words && <p className="break-words"><b>{t`Not in it:`}</b> {c.words}</p>}
                <p>{t`You stay as long as your doctors say. Something is not clear? Ask the ward for the person who works with medical aids.`}</p>
            </div> : <p>{t`The hospital has not counted it yet. You may ask at any time.`}</p>}</Card>
        </section>
    );
}

/** Prepare at home for a stay in a hospital. */
export default function Stay({ page: { rows, now = [] } }: { page: MyStayPage }) {
    const open = rows.filter((r) => r.state === 'planned');
    const [at, setAt] = useState(open[0]?.id ?? '');
    const r = open.find((x) => x.id === at) ?? open[0];
    const [done, all] = r ? staySteps(r) : [0, 0];
    return (
        <MyShell at="visits" title={t`Your stay`} under={now.length ? t`In hospital` : t`Prepare at home`}>
            {now.map((s) => <Now key={s.id} s={s} />)}
            {open.length > 1 && <div className="mb-4 flex flex-wrap gap-2" role="group" aria-label={t`Which stay?`}>{open.map((x) => <Button key={x.id} quiet={x.id !== r?.id} aria-pressed={x.id === r?.id} onClick={() => setAt(x.id)}>{x.who}, {shortDay(x.day)}</Button>)}</div>}
            {r ? (
                <>
                    <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{r.ready ? t`${r.who} is ready` : t`${stayDays(r.days)}, ${r.who} goes to hospital`}</h2><p className="mt-1.5 text-lg">{shortDay(r.day)}{r.time && `, ${r.time}`}. {r.centre}{r.doctor && `, ${r.doctor}`}.</p><p>{stayNights(r.nights)}</p></section>
                    <Tiles tiles={[
                        { area: 'day', icon: CalendarDays, value: stayDays(r.days), label: t`When` }, { area: 'centres', icon: ClipboardList, value: t`${done} of ${all}`, label: t`Steps done` },
                        { area: 'money', icon: Coins, value: r.cost ? money(r.cost.most) : t`Ask`, label: t`You pay at most, most likely` }, { area: 'store', icon: Backpack, value: t`${r.things.filter((x) => x.packed).length} of ${r.things.length}`, label: t`In your bag` },
                    ]} />
                    <One key={`${r.id}${r.form}`} r={r} />
                </>
            ) : now.length === 0 && <Card title={t`Nothing is planned`}><p className="flex items-start gap-2"><FileText size={22} aria-hidden className="mt-0.5 shrink-0" />{t`When a hospital plans a stay for you, you prepare for it here. For that you need a code from the hospital once.`}</p></Card>}
            {rows.filter((x) => x.state === 'off').map((x) => <One key={x.id} r={x} />)}
            <Button quiet className="mt-4 mr-2.5 max-sm:w-full" onClick={() => router.visit('/me/stay/operation')}>{t`Before an operation`}</Button>
            {now.length > 0 && <Button quiet className="mt-4 mr-2.5 max-sm:w-full" onClick={() => router.visit('/me/stay/day')}>{t`My day in hospital`}</Button>}
            <Button quiet className="mt-4 mr-2.5 max-sm:w-full" onClick={() => router.visit('/me/stay/medicines')}>{t`My medicines from the hospital`}</Button>
            <Button quiet className="mt-4 mr-2.5 max-sm:w-full" onClick={() => router.visit('/me/stay/family')}>{t`Who may be told`}</Button>
            <Button quiet className="mt-4 max-sm:w-full" onClick={() => router.visit('/me/visits')}>{t`My visits`}</Button>
        </MyShell>
    );
}
