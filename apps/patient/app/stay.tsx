import { ApiError, type Api, type Message } from '@bwm/api';
import { aidWords, firstForm, stayDays, stayNights, staySteps, type MyStayPage, type MyStayRow, type StayAbout, type StayHealth } from '@bwm/domain/stay-ahead';
import { myAidWords, type MyCosts } from '@bwm/domain/stay-cases';
import { unitWords } from '@bwm/domain/stay-prices';
import { money } from '@bwm/domain/place';
import { t } from '@bwm/domain/words';
import { Button, Card, Field, Panel, Screen, T, shortDay, useLoad, useSession } from '@bwm/mobile';
import { Check, X } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Pressable, View } from 'react-native';

type Step = (work: (a: Api) => Promise<MyStayPage>, done: Message | null) => Promise<boolean>;

function Form({ r, busy, step, onDone }: { r: MyStayRow; busy: boolean; step: Step; onDone: () => void }) {
    const [f, setF] = useState<StayHealth & StayAbout>(() => firstForm(r));
    const set = (k: keyof typeof f) => (v: string) => setF((x) => ({ ...x, [k]: v }));
    return (
        <View style={{ gap: 14 }}>
            {!r.health && !!(r.own?.medicines || r.own?.allergies) && <T><T look="strong">{t`From your passport.`}</T> {t`Read it once more. The hospital gets it only when you tap the button.`}</T>}
            <Field multiline label={t`Medicines that you take`} value={f.medicines} onChangeText={set('medicines')} maxLength={1000} />
            <Field multiline label={t`Allergies`} value={f.allergies} onChangeText={set('allergies')} maxLength={1000} />
            <Field multiline label={t`Anything else about your health`} value={f.more} onChangeText={set('more')} maxLength={1000} />
            <Field label={t`Whom can the hospital call?`} value={f.callName} onChangeText={set('callName')} maxLength={80} autoComplete="off" />
            <Field label={t`Phone of this person`} value={f.callPhone} onChangeText={set('callPhone')} maxLength={30} keyboardType="phone-pad" autoComplete="off" />
            <Field label={t`Who is it?`} value={f.callWho} onChangeText={set('callWho')} maxLength={40} autoComplete="off" />
            <Field label={t`Food`} value={f.food} onChangeText={set('food')} maxLength={200} autoComplete="off" />
            <Field multiline label={t`Do you need help with something?`} value={f.help} onChangeText={set('help')} maxLength={300} />
            <Button label={t`Send it to the hospital`} busy={busy} onPress={() => void step((a) => a.stayForm(r.link, r.id, f), { kind: 'done', title: t`The hospital can read it now`, text: t`You can change it until the day comes.` }).then((ok) => { if (ok) onDone(); })} />
            {r.form && <Button quiet label={t`Back`} onPress={onDone} />}
        </View>
    );
}

function Paper({ r, p, busy, step }: { r: MyStayRow; p: MyStayRow['papers'][number]; busy: boolean; step: Step }) {
    const [again, setAgain] = useState(false);
    const answer = (yes: boolean) => void step((a) => a.stayAnswer(r.link, r.id, p.id, yes), { kind: 'done', title: yes ? t`You said yes` : t`You said no`, text: t`You can change your answer until the day comes.` }).then((ok) => { if (ok) setAgain(false); });
    return (
        <Card title={p.title} note={p.answer === null ? undefined : p.answer ? t`You said yes` : t`You said no`}>
            {p.answer === null || again ? (
                <View style={{ gap: 12 }}>
                    <T>{p.body}</T><T><T look="strong">{t`If you say no:`}</T> {p.no}</T>
                    <Button icon={Check} label={t`Yes: ${p.title}`} busy={busy} onPress={() => answer(true)} /><Button quiet icon={X} label={t`No: ${p.title}`} busy={busy} onPress={() => answer(false)} />
                </View>) : <Button quiet label={t`Read or change: ${p.title}`} onPress={() => setAgain(true)} />}
        </Card>
    );
}

function One({ r, busy, step }: { r: MyStayRow; busy: boolean; step: Step }) {
    const [writes, setWrites] = useState(!r.form);
    const [done, all] = staySteps(r);
    // The tick shows at once. It goes back when the hospital did not get it.
    const [packed, setPacked] = useState(() => r.things.filter((x) => x.packed).map((x) => x.id));
    const tick = (id: string) => { const now = packed.includes(id) ? packed.filter((x) => x !== id) : [...packed, id]; setPacked(now); void step((a) => a.stayPacked(r.link, r.id, now), null).then((ok) => { if (!ok) setPacked(packed); }); };
    const c = r.cost;
    if (r.state === 'off') return <Card title={r.centre}><T>{t`The day ${shortDay(r.day)} for ${r.who} is called off. Questions? Please call the hospital.`}</T></Card>;
    return (
        <>
            <Panel><T look="title">{r.ready ? t`${r.who} is ready` : t`${stayDays(r.days)}, ${r.who} goes to hospital`}</T><T style={{ fontSize: 18 }}>{shortDay(r.day)}{r.time ? `, ${r.time}` : ''}. {r.centre}{r.doctor ? `, ${r.doctor}` : ''}.</T>{stayNights(r.nights) && <T>{stayNights(r.nights)}</T>}<T look="strong">{t`${done} of ${all}`} {t`Steps done`}</T></Panel>
            <Card title={t`1. What the hospital should know`} note={r.form ? t`Sent. You can change it until the day comes` : t`Takes about five minutes`}>
                {writes ? <Form r={r} busy={busy} step={step} onDone={() => setWrites(false)} /> : <View style={{ gap: 10 }}><T>{t`The hospital can read it. If you get a new medicine before the day, change it here.`}</T><Button quiet label={t`Read or change it`} onPress={() => setWrites(true)} /></View>}
            </Card>
            {r.papers.length > 0 && <><T look="head">{t`2. Papers of the hospital`}</T><T>{t`None of them is a yes to an operation or a treatment. Your doctor talks with you about that.`}</T>{r.papers.map((p) => <Paper key={`${p.id}${p.at}`} r={r} p={p} busy={busy} step={step} />)}</>}
            <Card title={t`What it costs most likely`}>
                {c ? <View style={{ gap: 6 }}><T>{t`You pay most likely`}</T><T look="title">{c.least === c.most ? money(c.most) : t`${money(c.least)} to ${money(c.most)}`}</T><T>{t`The whole stay costs about ${money(c.total)}.`}</T>{c.lines?.map((l) => <T key={l.name} look="mute">{l.name}, {unitWords(l.unit, l.count)}: {money(l.count * l.cents)}</T>)}{c.words && <T><T look="strong">{t`Not in it:`}</T> {c.words}</T>}<T>{t`This is an estimate, not a promise. It can be more when something else is needed. Your medical aid decides what it pays.`}</T></View>
                    : <T>{t`The hospital has not written it yet. You may ask before you come.`}</T>}
            </Card>
            {r.aid && <Card title={t`Your medical aid`}><T>{aidWords(r.aid)}</T></Card>}
            {r.deposit && <Card title={t`Deposit`}><View style={{ gap: 6 }}><T>{t`The hospital asks for ${money(r.deposit.asked)} before the stay. ${money(r.deposit.paid)} is there.`}</T>{r.deposit.words && <T>{r.deposit.words}</T>}<T>{t`Pay it at the hospital, never by a link in a message. What is left after the bill goes back to you. In an emergency nobody waits for money.`}</T></View></Card>}
            {r.things.length > 0 && <Card title={t`What to bring`} note={t`Tick what is in your bag`}>{r.things.map((x) => (
                <Pressable key={x.id} accessibilityRole="checkbox" accessibilityLabel={x.words} accessibilityState={{ checked: packed.includes(x.id) }} aria-checked={packed.includes(x.id)} disabled={busy} onPress={() => tick(x.id)} style={{ flexDirection: 'row', alignItems: 'center', gap: 12, minHeight: 48 }}>
                    <View style={{ width: 28, height: 28, borderRadius: 8, borderWidth: 2, borderColor: '#0b7450', backgroundColor: packed.includes(x.id) ? '#0b7450' : '#fff', alignItems: 'center', justifyContent: 'center' }}>{packed.includes(x.id) && <Check size={18} color="#fff" />}</View><View style={{ flex: 1 }}><T>{x.words}</T></View>
                </Pressable>))}</Card>}
        </>
    );
}

/** While somebody is in hospital: no surprise at the end. */
function Now({ s }: { s: MyCosts }) {
    const c = s.cost;
    const [all, setAll] = useState(false);
    return (
        <>
            <Panel><T look="title">{t`${s.who} is in hospital`}</T><T style={{ fontSize: 18 }}>{t`${s.centre}, since ${shortDay(s.since)}`}</T>{s.aid && <T>{myAidWords(s.aid, shortDay)}</T>}</Panel>
            <Card title={t`What the stay costs`} note={t`An estimate, not a bill and not a promise`}>{c ? <View style={{ gap: 8 }}>
                <T>{t`You pay most likely`}</T><T look="title">{c.least === c.most ? money(c.most) : t`${money(c.least)} to ${money(c.most)}`}</T>{c.paid > 0 && <T>{t`Your deposit of ${money(c.paid)} is here already.`}</T>}
                <T>{t`Until ${shortDay(c.day)} the whole stay costs ${money(c.now)}.`} {c.whole !== null && c.end !== null ? t`Until ${shortDay(c.end)}, when you go home most likely, it is about ${money(c.whole)}.` : t`Nobody can say yet when you go home, so it can become more.`}</T>
                {all ? (c.endLines ?? c.nowLines).map((l) => <T key={l.name} look="mute">{l.name}, {unitWords(l.unit, l.count)}: {money(l.count * l.cents)}</T>) : <Button quiet label={c.endLines ? t`How it was counted until the end` : t`How it was counted until now`} onPress={() => setAll(true)} />}
                {c.words && <T><T look="strong">{t`Not in it:`}</T> {c.words}</T>}
                <T>{t`You stay as long as your doctors say. Something is not clear? Ask the ward for the person who works with medical aids.`}</T>
            </View> : <T>{t`The hospital has not counted it yet. You may ask at any time.`}</T>}</Card>
        </>
    );
}

/** Prepare at home for a stay in a hospital: the same rules and words as on the website. */
export default function Stay() {
    const { api, signOut } = useSession();
    const router = useRouter();
    const { data, setData, message, busy, again } = useLoad((a) => a.stays());
    const [told, setTold] = useState<Message | null>(null);
    const [working, setWorking] = useState(false);
    const step: Step = async (work, done) => {
        setWorking(true); setTold(null);
        try { setData(await work(api)); if (done) setTold(done); return true; } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else setTold(e.shown);
            return false;
        } finally { setWorking(false); }
    };
    return (
        <Screen under={data?.now?.length ? t`In hospital` : t`Prepare at home`} title={t`Your stay`} message={told ?? message} busy={busy} again={again}>
            {!data && !busy && <Button label={t`Try again`} onPress={() => void again()} />}
            {data?.now?.map((s) => <Now key={s.id} s={s} />)}
            {data?.rows.map((r) => <One key={`${r.id}${r.form}`} r={r} busy={working} step={step} />)}
            {data?.rows.length === 0 && !data.now?.length && <Card title={t`Nothing is planned`}><T>{t`When a hospital plans a stay for you, you prepare for it here. For that you need a code from the hospital once.`}</T></Card>}
            {data && <Button quiet label={t`Before an operation`} onPress={() => router.navigate('/operation')} />}
            {data && <Button quiet label={t`Who may be told`} onPress={() => router.navigate('/family-news')} />}
            {data && <Button quiet label={t`My visits`} onPress={() => router.navigate('/visits')} />}
        </Screen>
    );
}
