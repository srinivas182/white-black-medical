import { isOpen, mySays, type MyVisit } from '@bwm/domain/collect';
import { say as sayIt, t as tr } from '@bwm/domain/words';
import { rangeWords } from '@bwm/domain/lab-results';
import { patientSays } from '@bwm/domain/lab';
import { exerciseWords, isFor, lensWords, orderWords, power, tickOf, withDone, type EyeSaid, type Exercise, type ExerciseState, type MyDentalPlan, type MyTherapy } from '@bwm/domain/specialists';
import { areas } from '@bwm/design';
import { Button, Card, Field, Panel, Screen, T, dayText, useSession } from '@bwm/mobile';
import { Check, Phone, Send, TestTubes, TriangleAlert } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Linking, Pressable, View } from 'react-native';
import { useTreatment } from '../ticks';

const box = { gap: 9, borderWidth: 1.5, borderColor: '#dfe3ee', borderRadius: 18, padding: 13 } as const;
const call = (n: string) => void Linking.openURL(`tel:${n.replace(/[^\d+]/g, '')}`).catch(() => undefined);
const rand = (cents: number) => `R${String(Math.floor(cents / 100)).replace(/\B(?=(\d{3})+$)/g, ' ')}${cents % 100 ? `,${String(cents % 100).padStart(2, '0')}` : ''}`;
/** The day on this phone. */
const dayNow = () => { const d = new Date(); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };

function Pain({ value, onPick }: { value: number | null; onPick: (n: number | null) => void }) {
    return (
        <View style={{ gap: 6 }}><T look="strong">{tr`How much did it hurt? 0 is none, 10 is the worst`}</T>
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 7 }}>{Array.from({ length: 11 }, (_, n) => <Pressable key={n} accessibilityRole="button" accessibilityLabel={tr`Pain ${n}`} accessibilityState={{ selected: value === n }} onPress={() => onPick(value === n ? null : n)} style={{ width: 46, minHeight: 46, borderRadius: 13, borderWidth: 2, alignItems: 'center', justifyContent: 'center', borderColor: value === n ? areas.money.base : '#dfe3ee', backgroundColor: value === n ? areas.money.base : '#fff' }}><T look="strong" style={value === n ? { color: '#fff' } : undefined}>{n}</T></Pressable>)}</View>
        </View>
    );
}

function Line({ t, e, today, onSay }: { t: MyTherapy; e: Exercise; today: string; onSay: (state: ExerciseState, pain: number | null, note: string) => void }) {
    const [open, setOpen] = useState(false);
    const [pain, setPain] = useState<number | null>(null);
    const [note, setNote] = useState('');
    const was = tickOf(t, e.id, today);
    const say = (state: ExerciseState) => { onSay(state, pain, note.trim()); setOpen(false); setPain(null); setNote(''); };
    return (
        <View style={box}>
            <T look="head">{e.title}</T><T>{e.how}</T><T look="strong">{e.amount}</T>
            {was && <T look="mute">{`${sayIt(exerciseWords[was.state])}${was.pain === null ? '' : tr`, pain ${was.pain}`}${was.note ? `. ${was.note}` : ''}`}</T>}
            {!t.stopped && (open ? <><Pain value={pain} onPick={setPain} /><Field label={tr`A note, if you want`} value={note} onChangeText={setNote} maxLength={300} /><Button icon={Check} label={tr`I did it`} onPress={() => say('done')} /><Button quiet label={tr`A part of it`} onPress={() => say('part')} /><Button quiet label={tr`Not today`} onPress={() => say('not')} /></> : <Button quiet={!!was} icon={was ? undefined : Check} label={was ? tr`Change` : tr`Write down`} about={e.title} onPress={() => setOpen(true)} />)}
        </View>
    );
}

function Plan({ p, onAnswer }: { p: MyDentalPlan; onAnswer: (yes: boolean) => void }) {
    const [sure, setSure] = useState<boolean | null>(null);
    return (
        <Card title={`${p.title}, ${p.who}`} note={`${p.centre}. ${{ offered: tr`Waits for your answer`, yes: tr`You said yes`, no: tr`You said no`, over: tr`The price has ended`, draft: '', ended: '' }[p.state]}`}>
            {p.items.map((i) => <View key={i.id} accessible style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 12 }}><View style={{ flex: 1 }}><T look="strong">{tr`Visit ${i.step}: ${i.what}`}</T>{!!i.words && <T>{i.words}</T>}{i.done && <T look="mute">{tr`Done on ${dayText(i.done)}`}</T>}</View><T>{rand(i.price)}</T></View>)}
            <View accessible style={{ flexDirection: 'row', justifyContent: 'space-between', borderTopWidth: 2, paddingTop: 8 }}><T look="head">{tr`Together`}</T><T look="head">{rand(p.total)}</T></View>
            {p.mayAnswer && p.until && <T look="mute">{tr`This price holds until ${dayText(p.until)}.`}</T>}
            <T look="strong">{tr`What else is possible`}</T><T>{p.other}</T><T look="strong">{tr`What can go wrong`}</T><T>{p.risks}</T>
            {p.phone && <Button quiet icon={Phone} label={tr`Ask first`} about={p.centre} onPress={() => call(p.phone!)} />}
            {p.mayAnswer && (sure === null ? <><Button icon={Check} label={tr`Yes, I want this`} onPress={() => setSure(true)} /><Button quiet label={tr`No, thank you`} onPress={() => setSure(false)} /></> : <><T>{sure ? tr`You say yes to all of it, and to the price of ${rand(p.total)}. You can still stop at any time.` : tr`You say no. Nothing is done. You can always ask for another plan.`}</T><Button icon={Check} label={sure ? tr`Yes, I am sure` : tr`Send my no`} onPress={() => { onAnswer(sure); setSure(null); }} /><Button quiet label={tr`Back`} onPress={() => setSure(null)} /></>)}
        </Card>
    );
}

const eye = (e: EyeSaid) => `${power(e.sphere) || 'none'}${e.cylinder ? ` / ${power(e.cylinder)} × ${e.axis}°` : ''}${e.add ? tr`, for near ${power(e.add)}` : ''}`;

/** Somebody comes to the home. Name and time, so nobody opens the door to a stranger. */
function Comes({ v, onAsk }: { v: MyVisit; onAsk: (words: string) => void }) {
    const [open, setOpen] = useState(false);
    const [words, setWords] = useState('');
    return (
        <Card title={v.state === 'plan' ? tr`Somebody comes to ${v.who}` : sayIt(mySays[v.state])} note={v.centre}>
            <T look="title">{dayText(v.day)}</T><T look="strong">{tr`Between ${v.from} and ${v.until}`}</T><T>{tr`${v.comes} comes to: ${v.address}`}</T>
            {isOpen(v) && <T>{tr`Ask for the card before you open. The person asks for name and birth date.`}</T>}
            {v.wish ? <T>{tr`You asked for another time: ${v.wish}. Your centre answers.`}</T> : v.state === 'plan' && (open ? <><Field label={tr`When does it suit you?`} value={words} onChangeText={setWords} maxLength={200} /><Button label={tr`Ask for it`} onPress={() => { if (words.trim().length > 2) { setOpen(false); onAsk(words.trim()); } }} /><Button quiet label={tr`Back`} onPress={() => setOpen(false)} /></> : <Button quiet label={tr`Another time, please`} onPress={() => setOpen(true)} />)}
        </Card>
    );
}

/** Exercises, also without internet. Plans with a price, and glasses. */
export default function Treatment() {
    const { api } = useSession();
    const mine = useTreatment();
    const router = useRouter();
    const m = mine.page;
    const today = dayNow();
    const therapy = (m?.therapy ?? []).map((t) => withDone(t, mine.waiting.filter((w) => w.plan === t.id)));
    const todo = therapy.filter((t) => !t.stopped).flatMap((t) => t.exercises.filter((e) => isFor(e, today) && !tickOf(t, e.id, today))).length;
    const asks = m?.plans.filter((p) => p.mayAnswer).length ?? 0;
    const hurts = therapy.some((t) => t.stopped);
    const coming = !!m?.visits?.some((v) => isOpen(v) && v.day === m.today);
    const nothing = m && !m.visits?.length && !m.tests?.length && !m.results?.length && !m.plans.length && !m.glasses.length && !m.therapy.length;
    return (
        <Screen under={tr`Plans, tests, glasses and exercises`} title={tr`My treatment`} busy={mine.busy} again={mine.again} message={mine.told ?? (mine.offline ? { kind: 'stopped', title: tr`No internet now`, text: tr`Go on. We keep each tap and send it later.` } : null)}>
            {mine.waiting.length > 0 && <View accessible style={{ flexDirection: 'row', gap: 10, backgroundColor: '#e7ebff', borderRadius: 18, padding: 13 }}><Send size={20} /><T look="strong" style={{ flex: 1 }}>{tr`${mine.waiting.length} ${mine.waiting.length === 1 ? tr`tap waits` : tr`taps wait`} for internet`}</T></View>}
            {mine.refused.map((w) => <Card key={w.key} title={tr`This was not taken`} note={w.no ?? ''}><Button quiet label={tr`I have read it`} onPress={() => { mine.drop(w.key); }} /></Card>)}
            {m && <Panel area="money"><T look="title">{hurts ? tr`Rest now, and call` : asks ? tr`A plan waits for your answer` : todo ? tr`${todo} ${todo === 1 ? tr`exercise` : tr`exercises`} for today` : coming ? tr`Somebody comes to you today` : nothing ? tr`Nothing here yet` : tr`All done for today`}</T><T style={{ fontSize: 18 }}>{hurts ? tr`Your exercises are closed until your therapist has looked.` : asks ? tr`Take your time. Read it, ask, then answer.` : coming ? tr`Look below for the time and the name.` : nothing ? tr`When your centre makes a plan, glasses or exercises for you, they stand here.` : tr`Go at your own speed.`}</T></Panel>}
            {m?.visits?.map((v) => <Comes key={v.id} v={v} onAsk={(words) => void mine.run(() => api.wishVisit(v.link, v.id, words))} />)}
            {therapy.map((t) => (
                <Card key={t.id} title={`${t.title}, ${t.who}`} note={tr`${t.centre}. ${t.done} of ${t.planned} sessions`}>
                    <T look="strong">{tr`Goal: ${t.goal}`}</T>
                    {t.stopped ? <View accessibilityRole="alert" style={{ backgroundColor: '#fde7ea', borderRadius: 18, padding: 14, gap: 10 }}><View style={{ flexDirection: 'row', gap: 9 }}><TriangleAlert size={24} color="#c81c37" /><T look="head" style={{ flex: 1 }}>{tr`Stop the exercises now`}</T></View><T>{tr`It hurt more than your therapist wants. Call the centre before you go on. If it is very bad, or you feel ill, call for help at once.`}</T>{t.phone && <Button icon={Phone} label={tr`Call the centre`} onPress={() => call(t.phone!)} />}{m?.emergency.map((e) => <Button key={e.number} quiet icon={Phone} label={`${e.title} ${e.number}`} onPress={() => call(e.number)} />)}</View> : <T>{tr`Stop and call when the pain is ${t.stopAt} or more.`}</T>}
                    {t.exercises.filter((e) => isFor(e, today)).map((e) => <Line key={e.id} t={t} e={e} today={today} onSay={(state, pain, note) => void mine.tick(t.link, t.id, { exercise: e.id, day: today, state, pain, note })} />)}
                    {t.exercises.every((e) => !isFor(e, today)) && <T>{tr`Nothing for today. Rest is a part of it.`}</T>}
                </Card>
            ))}
            {m?.plans.map((p) => <Plan key={p.id} p={p} onAnswer={(yes) => void mine.run(() => api.answerPlan(p.link, p.id, yes, p.total))} />)}
            {m?.results?.some((r) => r.plain) && <Button icon={TestTubes} label={tr`My results`} onPress={() => router.navigate('/results')} />}
            {m?.results?.filter((r) => !r.plain).map((r) => (
                <Card key={r.id} title={`${r.test}, ${r.who}`} note={`${r.centre}, ${dayText(r.day)}`}>
                    {r.again ? <T look="strong">{tr`This result is looked at again. Your centre calls you if something changes.`}</T> : <>
                        <T look="strong">{r.advice}</T><T look="mute">{r.by}</T>
                        {r.values.map((v, i) => <View key={i} style={box}><T look="head">{v.name}</T><T>{`${v.value} ${v.unit}`.trim()}</T>{rangeWords(v) !== '' && <T look="mute">{tr`Usual here: ${rangeWords(v)}`}</T>}</View>)}
                    </>}
                </Card>
            ))}
            {m?.tests?.map((t) => (
                <Card key={t.id} title={tr`Tests, ${t.who}`} note={`${t.centre}, ${dayText(t.ordered)}`}>
                    {t.prepare.length > 0 && t.tests.some((x) => x.state === 'wait' || x.state === 'label') && <T look="strong">{tr`Before the sample: ${t.prepare.join('. ')}`}</T>}
                    {t.tests.map((x, i) => <View key={i}><T look="head">{x.names.join(', ')}</T><T>{sayIt(patientSays[x.state])}</T></View>)}
                    <T look="mute">{tr`A result shows here after your doctor has looked at it.`}</T>
                </Card>
            ))}
            {m?.glasses.map((g) => (
                <Card key={g.id} title={tr`Glasses, ${g.who}`} note={tr`${g.centre}. Good until ${dayText(g.paper.until)}`}>
                    {g.order && <T look="strong">{g.order.state === 'ready' ? tr`They are ready. Come and collect them.` : g.order.state === 'collected' ? tr`You have them.` : g.order.state === 'here' ? tr`They are here. We measure them first.` : tr`${sayIt(orderWords[g.order.state])}. They should come on ${dayText(g.order.due)}.`}</T>}
                    <T>{tr`Right eye: ${eye(g.paper.right)}`}</T><T>{tr`Left eye: ${eye(g.paper.left)}`}</T><T>{`${sayIt(lensWords[g.paper.kind] ?? '')}. ${g.paper.lens}`}</T>
                    <T look="mute">{tr`Nose to pupil: right ${g.paper.right.half} mm, left ${g.paper.left.half} mm. By ${g.paper.prescriber.name}. For a shop, ask the centre for the paper with a signature. Not for contact lenses.`}</T>
                </Card>
            ))}
        </Screen>
    );
}
