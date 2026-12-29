import { ApiError, type Api, type Message } from '@bwm/api';
import { newKey } from '@bwm/domain/bill';
import { visitsOn } from '@bwm/domain/family-news';
import { bellFirst, dayHead, endsAt, lineTime, mealState, needKinds, needState, needWords, sortLines, type MealRow, type MyDayPage, type MyDayRow, type NeedKind } from '@bwm/domain/hospital-day';
import { t } from '@bwm/domain/words';
import { Button, Card, Field, Panel, Screen, T, useLoad, useSession } from '@bwm/mobile';
import { Check, X } from '@bwm/mobile/icons';
import { useFocusEffect, useRouter } from 'expo-router';
import { useCallback, useState } from 'react';
import { View } from 'react-native';

type Step = (work: (a: Api) => Promise<MyDayPage>, done: Message) => Promise<boolean>;
const box = { gap: 8, borderWidth: 1.5, borderColor: '#dbe1ec', borderRadius: 18, padding: 14 } as const;
const Bell = () => <View style={{ backgroundColor: '#fde7ea', borderRadius: 20, padding: 14 }}><T look="strong">{t`This is not the bell.`}</T><T>{t`If you feel worse, or it cannot wait, press the bell at your bed or call out.`}</T></View>;

function Needs({ r, busy, step }: { r: MyDayRow; busy: boolean; step: Step }) {
    const [pick, setPick] = useState<{ kind: NeedKind; words: string; key: string } | null>(null);
    const open = r.needs.filter((n) => !n.done);
    const send = async () => { if (pick && await step((a) => a.dayNeed(r.link, r.id, { kind: pick.kind, words: pick.words, key: pick.key }), { kind: 'done', title: t`The ward sees it now`, text: t`It is not the bell. If it cannot wait, press the bell.` })) setPick(null); };
    return (
        <Card title={t`What do you need?`} note={t`Tap once. The ward sees it, with the time`}>
            {pick ? <View style={{ gap: 12 }}><T look="head">{needWords(pick.kind)}</T>
                {bellFirst(pick.kind) && <T><T look="strong">{t`Press the bell now.`}</T> {t`Then send it here too, so the ward knows why.`}</T>}
                {pick.kind === 'water' && !r.eats && <T><T look="strong">{t`You may not eat or drink right now.`}</T> {t`Ask your nurse first.`}</T>}
                <Field label={t`Do you want to say more?`} value={pick.words} onChangeText={(words) => setPick({ ...pick, words })} maxLength={200} autoComplete="off" />
                <Button label={t`Tell the ward`} busy={busy} onPress={() => void send()} /><Button quiet label={t`Back`} onPress={() => setPick(null)} /></View>
                : <View style={{ gap: 9 }}>{needKinds.filter((k) => !open.some((n) => n.kind === k)).map((k) => <Button key={k} quiet label={needWords(k)} onPress={() => setPick({ kind: k, words: '', key: newKey() })} />)}</View>}
            {open.map((n) => <View key={n.id} style={box}><T look="head">{needWords(n.kind)}</T>{!!n.words && <T>{n.words}</T>}<T look="mute">{needState(n)}, {n.at.slice(11)}</T><Button quiet icon={X} label={t`Take back`} about={needWords(n.kind)} busy={busy} onPress={() => void step((a) => a.dayNeedBack(r.link, r.id, n.id), { kind: 'done', title: t`Taken back`, text: t`Nobody comes for this now.` })} /></View>)}
        </Card>
    );
}

function Meal({ r, m, busy, step }: { r: MyDayRow; m: MealRow; busy: boolean; step: Step }) {
    const [open, setOpen] = useState(false);
    const may = r.eats && m.open && m.dishes.length > 0;
    const when = m.day === r.today ? t`Today` : t`Tomorrow`;
    const choose = async (dish: string | null) => { if (await step((a) => a.dayMeal(r.link, r.id, { day: m.day, meal: m.meal, dish, key: newKey() }), { kind: 'done', title: t`Your choice is written down`, text: t`You can change it until the kitchen begins.` })) setOpen(false); };
    return (
        <View style={box}><T look="head">{m.name}</T><T look="mute">{when}, {m.at}</T><T>{mealState(m, r.eats)}</T>{may && <T look="mute">{endsAt(m, r.today)}</T>}
            {may && !open && <Button quiet={!!m.choice?.fits} label={m.choice ? t`Change` : t`Choose`} about={`${m.name}, ${when}`} onPress={() => setOpen(true)} />}
            {open && may && <>{m.dishes.map((d) => <View key={d.id} style={{ gap: 4 }}><T>{t`In it:`} {d.words}</T>{d.same.length > 0 ? <T look="strong">{d.name}. {t`This word stands in your allergies: ${d.same.join(', ')}. Ask your nurse.`}</T> : <Button quiet={m.choice?.dish !== d.id} icon={m.choice?.dish === d.id ? Check : undefined} label={d.name} busy={busy} onPress={() => void choose(d.id)} />}</View>)}
                <Button quiet label={t`I do not want to eat then`} busy={busy} onPress={() => void choose(null)} /><Button quiet label={t`Back`} onPress={() => setOpen(false)} /></>}
        </View>
    );
}

function One({ r, busy, step }: { r: MyDayRow; busy: boolean; step: Step }) {
    const head = dayHead(r);
    const [q, setQ] = useState(() => ({ key: newKey(), words: '' }));
    const visits = r.visits && visitsOn(r.visits, r.today);
    const ask = async () => { if (await step((a) => a.dayAsk(r.link, r.id, q), { kind: 'done', title: t`Your question is there`, text: t`The doctor sees it before the round.` })) setQ({ key: newKey(), words: '' }); };
    return (
        <>
            <Panel>{!r.self && <T look="strong">{t`For ${r.who}`}</T>}<T>{t`What comes next`}</T><T look="title">{head.title}</T><T>{head.text}</T><T look="mute">{r.centre}. {t`Fresh at ${r.at}`}</T></Panel>
            <Bell />
            <Needs r={r} busy={busy} step={step} />
            <Card title={t`Questions for the round`} note={t`Write them down before the doctor comes`}><Field multiline label={t`Your question`} value={q.words} onChangeText={(words) => setQ({ ...q, words })} maxLength={400} /><Button label={t`Ask the doctor`} busy={busy} onPress={() => void ask()} />
                {r.questions.map((x) => <View key={x.id} style={box}><T look="head">{x.words}</T>{x.answer ? <><T>{x.answer.words ?? t`You talked about it at the bed.`}</T><T look="mute">{x.answer.by}, {x.answer.at.slice(11)}</T></> : <><T look="mute">{t`Waits for the round`}</T><Button quiet icon={X} label={t`Take back`} about={x.words} busy={busy} onPress={() => void step((a) => a.dayUnask(r.link, r.id, x.id), { kind: 'done', title: t`Taken back`, text: t`The doctor does not see this question any more.` })} /></>}</View>)}</Card>
            <Card title={t`Your day`} note={t`Times are about. In a hospital somebody else can need help first`}>{r.lines.length === 0 && <T>{t`The ward has not written anything yet.`}</T>}{sortLines(r.lines).map((l) => <View key={l.id} style={box}><T look="head">{l.words}</T><T look="mute">{l.day === r.today ? t`Today` : t`Tomorrow`}. {lineTime(l)}</T></View>)}</Card>
            {(r.meals.length > 0 || !r.eats) && <Card title={t`Your meals`} note={r.kind ? t`Your food now: ${r.kind}` : undefined}>{!r.eats && <T look="strong" accessibilityRole="alert">{t`You may not eat or drink right now.`} {t`Not even water, until your nurse says yes.`}</T>}
                <T>{r.allergies.length ? <><T look="strong">{t`The hospital knows these allergies:`}</T> {r.allergies.join('; ')}. {t`Is something missing? Tell your nurse before you eat.`}</> : <><T look="strong">{t`Nobody has written down an allergy.`}</T> {t`Do you have one? Tell your nurse before you eat.`}</>}</T>
                {r.meals.map((m) => <Meal key={`${m.day}${m.meal}`} r={r} m={m} busy={busy} step={step} />)}</Card>}
            <Card title={t`Who is there for you`}><T>{t`Looks after you now`}: {r.nurse ?? t`Ask the ward`}</T><T>{t`Doctor today`}: {r.doctor ?? t`Not yet`}</T>{visits && <T>{t`When people may visit`}: {visits.different ?? (visits.hours.length ? visits.hours.map((h) => `${h.from}–${h.until}`).join(', ') : t`Ask the ward`)}</T>}</Card>
        </>
    );
}

/** My day in hospital: the same rules and words as on the website. */
export default function HospitalDay() {
    const { api, signOut } = useSession();
    const router = useRouter();
    const { data, setData, message, busy, again } = useLoad((a) => a.hospitalDay());
    const [told, setTold] = useState<Message | null>(null);
    const [working, setWorking] = useState(false);
    useFocusEffect(useCallback(() => { const x = setInterval(() => void again(), 30_000); return () => clearInterval(x); }, [])); // eslint-disable-line react-hooks/exhaustive-deps
    const step: Step = async (work, done) => {
        setWorking(true); setTold(null);
        try { setData(await work(api)); setTold(done); return true; } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else setTold(e.shown);
            return false;
        } finally { setWorking(false); }
    };
    return (
        <Screen under={t`Your stay`} title={t`My day in hospital`} message={told ?? message} busy={busy && !data} again={again}>
            {!data && !busy && <Button label={t`Try again`} onPress={() => void again()} />}
            {data?.rows.map((r) => <One key={r.id} r={r} busy={working} step={step} />)}
            {data?.rows.length === 0 && <Card title={t`You are not in hospital now`}><T>{t`When you are in a hospital that works with us, you see here what comes next, choose your meals and ask questions. For that you need a code from the hospital once.`}</T></Card>}
            {data && <Button quiet label={t`Your stay`} onPress={() => router.navigate('/stay')} />}
        </Screen>
    );
}
