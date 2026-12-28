import { newKey } from '@bwm/domain/bill';
import { rangeWords } from '@bwm/domain/lab-results';
import { heads, nexts, placeOn, sideWords, talkLangs, type MyResultPage, type PlainValue } from '@bwm/domain/plain';
import { stuckWhys, type StuckWhy } from '@bwm/domain/test-words';
import { say, t } from '@bwm/domain/words';
import { ApiError, type Message } from '@bwm/api';
import { Button, Card, Field, Panel, Screen, T, Trend, dayText, useLoad, useSession } from '@bwm/mobile';
import { CalendarPlus, Check, CircleHelp, MessageCircleQuestion, Phone, Send } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useRef, useState } from 'react';
import { Linking, View } from 'react-native';
import { DoctorVoice, ReadAloud } from '../voice';

const call = (n: string) => void Linking.openURL(`tel:${n.replace(/[^\d+]/g, '')}`).catch(() => undefined);

function OneValue({ v }: { v: PlainValue }) {
    const p = placeOn(v.value, v.low, v.high);
    return (
        <View style={{ gap: 6, borderWidth: 1.5, borderColor: '#dfe3ee', borderRadius: 18, padding: 13 }}>
            <T look="head">{v.name}</T><T look="title">{`${v.value} ${v.unit}`.trim()}</T>{!!v.about && <T look="mute">{say(v.about)}</T>}
            {p && <View accessible accessibilityLabel={t`${say(sideWords[p.side])}. Usual here: ${rangeWords(v)}`} style={{ gap: 4 }}>
                <View style={{ height: 32, justifyContent: 'center' }}><View style={{ height: 12, borderRadius: 6, backgroundColor: '#dfe3ee' }} /><View style={{ position: 'absolute', height: 12, borderRadius: 6, backgroundColor: '#2fae7a', left: `${p.from}%`, width: `${p.to - p.from}%` }} /><View style={{ position: 'absolute', left: `${p.at}%`, marginLeft: -13, width: 26, height: 26, borderRadius: 13, borderWidth: 4, borderColor: '#fff', backgroundColor: '#16203a' }} /></View>
                <T look="strong">{say(sideWords[p.side])}</T><T look="mute">{t`Usual here: ${rangeWords(v)}`}</T></View>}
            {v.past.length > 1 && <Trend labels={v.past.map((x) => dayText(x.day))} lines={[v.past.map((x) => x.value)]} names={[v.name]} from={Math.floor(Math.min(...v.past.map((x) => x.value)) * 0.8)} format={String} />}
        </View>
    );
}

/** One result: how it looks, what the doctor says, what comes next, and only then the numbers. */
export default function Result() {
    const { link, id } = useLocalSearchParams<{ link: string; id: string }>();
    const { api } = useSession();
    const router = useRouter();
    const { data, setData, message, busy, again } = useLoad((a) => a.myResult(link, id));
    const [told, setTold] = useState<Message | null>(null);
    const [open, setOpen] = useState(false);
    const [words, setWords] = useState('');
    const [unclear, setUnclear] = useState(false);
    const [text, setText] = useState('');
    const [working, setWorking] = useState(false);
    // The same tap sent twice is one question.
    const key = useRef('');
    const run = async (work: () => Promise<{ page: MyResultPage }>, done: Message) => {
        setWorking(true);
        try { setData(await work()); setTold(done); return true; } catch (e) { if (!(e instanceof ApiError)) throw e; setTold(e.shown); return false; } finally { setWorking(false); }
    };
    const ask = async () => { key.current ||= newKey(); if (await run(() => api.askResult(link, id, words.trim(), key.current), { kind: 'done', title: t`Your question is sent`, text: t`The doctor who looked at your result reads it.` })) { key.current = ''; setWords(''); setOpen(false); } };
    const r = data?.page.result;
    const h = r?.head && heads[r.head];
    const step = r?.next && nexts[r.next];
    const aloud = r ? [...(r.lang === 'en' && h ? [`${h.title}.`, h.note] : []), r.advice, ...(r.lang === 'en' && step ? [`${step.title}${r.nextOn ? `, ${dayText(r.nextOn)}` : ''}.`] : [])].join('\n') : '';
    return (
        <Screen under={r ? `${r.who}, ${dayText(r.day)}, ${r.centre}` : t`My results`} title={r?.test ?? t`Result`} busy={busy || working} again={again} message={message ?? told}>
            {r?.again && <Card title={t`This result is looked at again.`} note={t`Your centre calls you if something changes.`}>{r.phone && <Button icon={Phone} label={t`Call the centre`} onPress={() => call(r.phone!)} />}</Card>}
            {r && !r.again && <>
                {h && <Panel area={h.area}><T look="title">{say(h.title)}</T><T style={{ fontSize: 18 }}>{say(h.note)}</T></Panel>}
                <Card title={t`From your doctor`} note={`${r.by}${r.lang === 'en' ? '' : `, ${talkLangs[r.lang]}`}`}><T style={{ fontSize: 19 }}>{r.advice}</T>{r.voice !== null && <DoctorVoice link={link} id={id} seconds={r.voice} by={r.by} />}<ReadAloud text={aloud} lang={r.lang} /></Card>
                {step && r.next !== 'none' && <Card title={t`What comes next`}><T look="head">{`${say(step.title)}${r.nextOn ? `, ${dayText(r.nextOn)}` : ''}`}</T>{step.dated && <Button icon={CalendarPlus} label={t`Book a visit`} onPress={() => router.navigate('/places')} />}</Card>}
                <Card title={t`The numbers`} note={say(r.about)}>{!!r.why && <T>{say(r.why)}</T>}{r.values.map((v) => <OneValue key={v.key} v={v} />)}
                    {r.ready && <><T look="mute">{r.ready.signed ? t`A registered doctor has read these explanations. They are the same for everybody.` : t`This is a test system. These explanations are drafts, not for real patients.`}</T>
                        {!unclear ? <Button quiet icon={CircleHelp} label={t`I did not understand this`} onPress={() => { setText(r.ready!.keys.length === 1 ? r.ready!.keys[0]!.key : ''); setUnclear(true); }} /> : <>
                            {r.ready.keys.length > 1 && !text ? <><T look="strong">{t`Which one?`}</T>{r.ready.keys.map((k) => <Button key={k.key} quiet label={k.name} onPress={() => setText(k.key)} />)}</> : <><T look="strong">{t`What is not clear?`}</T>{(Object.keys(stuckWhys) as StuckWhy[]).map((k) => <Button key={k} quiet label={say(stuckWhys[k])} onPress={() => void run(() => api.stuckResult(link, id, text, k), { kind: 'done', title: t`Thank you`, text: t`We make these words better. Do you want to ask something? Your centre answers.` }).then((ok) => { if (ok) setUnclear(false); })} />)}</>}
                            <T look="mute">{t`We only learn which words were not clear, never who said it. To ask about your own result, tap I have a question.`}</T><Button quiet label={t`Back`} onPress={() => setUnclear(false)} /></>}</>}</Card>
                <Card title={t`Is it clear to you?`}>
                    {r.lines.map((l) => <View key={l.id} accessible style={{ alignSelf: l.mine ? 'flex-end' : 'flex-start', maxWidth: '92%', borderRadius: 18, padding: 12, backgroundColor: l.mine ? '#e7ebff' : '#fff', borderWidth: 1.5, borderColor: '#dfe3ee' }}><T>{l.words}</T><T look="mute">{`${l.name}${l.phone ? t`, on the phone` : ''}, ${dayText(l.at.slice(0, 10))}`}</T></View>)}
                    {!r.mayAsk ? <T>{t`You have a question? Please call your centre.`}</T> : open ? <>
                        <T look="strong">{t`Is it an emergency? Do not write, call now:`}</T>{data?.page.emergency.map((e) => <Button key={e.number} quiet icon={Phone} label={`${say(e.title)} ${e.number}`} onPress={() => call(e.number)} />)}
                        <Field label={t`Your question`} value={words} onChangeText={setWords} maxLength={500} multiline /><T look="mute">{t`The centre wants to answer within ${data?.page.answerHours} hours. This is not a promise. If it cannot wait, call.`}</T>
                        <Button icon={Send} label={t`Send my question`} onPress={() => void ask()} /><Button quiet label={t`Back`} onPress={() => setOpen(false)} />
                    </> : <>{r.clear ? <T look="strong">{t`You said that it is clear.`}</T> : <Button icon={Check} label={t`Yes, it is clear`} onPress={() => void run(() => api.clearResult(link, id), { kind: 'done', title: t`Good`, text: t`Your doctor sees that it is clear to you.` })} />}<Button quiet icon={MessageCircleQuestion} label={t`I have a question`} onPress={() => setOpen(true)} /></>}
                    {r.phone && <Button quiet icon={Phone} label={t`Call the centre`} onPress={() => call(r.phone!)} />}
                </Card>
            </>}
            {!data && message && <Button label={t`Try again`} onPress={() => void again()} />}
        </Screen>
    );
}
