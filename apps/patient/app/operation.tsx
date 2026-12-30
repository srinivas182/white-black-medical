import { ApiError, type Api, type Message } from '@bwm/api';
import { newKey } from '@bwm/domain/bill';
import { answerWords, leftWords, nextStop, operationSteps, type MyOperationPage, type MyOperationRow, type SheetText } from '@bwm/domain/before-operation';
import { spoken, t } from '@bwm/domain/words';
import { Button, Card, Field, Panel, Screen, T, Tiles, shortDay, useLoad, useSession } from '@bwm/mobile';
import { Check, UtensilsCrossed, X } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useEffect, useState } from 'react';
import { View } from 'react-native';

type Step = (work: (a: Api) => Promise<MyOperationPage>, done: Message) => Promise<boolean>;
const box = { gap: 6, borderWidth: 1.5, borderColor: '#dbe1ec', borderRadius: 18, padding: 14 } as const;
const note = { backgroundColor: '#fff1cf', borderRadius: 18, padding: 14, gap: 4 } as const;
const clock = (at: string) => `${shortDay(at.slice(0, 10))}, ${at.slice(11)}`;

function Times({ r, x, now, busy, step }: { r: MyOperationRow; x: SheetText; now: number; busy: boolean; step: Step }) {
    if (r.stops.length === 0) return null;
    return (
        <Card title={t`Until when to eat and drink`} note={t`The hours come from your hospital`}>
            {r.at === null ? <View style={note}><T look="strong">{t`The hospital has not said yet when it begins.`}</T><T>{t`As soon as it does, you see the exact times here and get a message. Nothing by the day before? Then call the hospital.`}</T></View> : <>
                {r.stops.map((s) => { const over = s.stamp! <= now; return <View key={s.key} style={[box, over && { borderColor: '#c81c37', backgroundColor: '#fff5f6' }]}><T look="head">{x.stops[s.key]}</T><T look="number">{s.until!.slice(11)}</T><T>{over ? t`since` : t`until`} {shortDay(s.until!.slice(0, 10))}</T><T look="strong">{over ? t`Not any more` : t`You may until then. ${leftWords(s.stamp! - now)} left`}</T></View>; })}
                <T>{t`Did you eat or drink later than that? Say it, also when you are here already. It is no shame, and it keeps you safe.`}</T>
                {r.timesRead ? <T look="strong">{t`You know these times.`}</T> : r.open && <Button icon={Check} label={t`I know until when I may eat and drink`} busy={busy} onPress={() => void step((a) => a.operationSay(r.link, r.id, 'times', { sheet: r.sheet, at: r.stamp, key: newKey() }), { kind: 'done', title: t`Good, you know the times`, text: t`If the hospital changes them, you get a message.` })} />}</>}
        </Card>
    );
}

function Questions({ r, x, busy, step }: { r: MyOperationRow; x: SheetText; busy: boolean; step: Step }) {
    const [again, setAgain] = useState(false);
    const [said, setSaid] = useState<Record<string, string>>(r.said?.answers ?? r.before);
    const [key, setKey] = useState(newKey);
    const put = (k: string, v: string) => setSaid({ ...said, [k]: v });
    if (r.questions.length === 0) return null;
    if (r.said && !again) return <Card title={t`Questions of the hospital`} note={t`Sent on ${clock(r.said.at)}`}>{r.questions.map((q) => <View key={q.key} style={box}><T>{x.questions[q.key]}</T><T look="head">{answerWords(r.said!.answers[q.key] ?? '')}</T></View>)}{r.open && <Button quiet label={t`Change my answers`} onPress={() => { setKey(newKey()); setAgain(true); }} />}</Card>;
    const send = async () => { if (await step((a) => a.operationSay(r.link, r.id, 'answers', { sheet: r.sheet, key, answers: said }), { kind: 'done', title: t`The hospital can read it now`, text: t`You can change an answer until the day.` })) setAgain(false); };
    return (
        <Card title={t`Questions of the hospital`} note={t`Take your time. "I do not know" is an answer too`}>
            {!r.said && Object.keys(r.before).length > 0 && <View style={note}><T>{t`The hospital has new questions. Your old answers are filled in. Look at them and send them again.`}</T></View>}
            {r.questions.map((q) => (q.kind === 'words' ? <Field key={q.key} multiline label={x.questions[q.key]!} value={said[q.key] ?? ''} onChangeText={(v) => put(q.key, v)} maxLength={400} />
                : <View key={q.key} style={box}><T look="strong">{x.questions[q.key]}</T>{([['yes', t`Yes`], ['no', t`No`], ['unknown', t`I do not know`]] as const).map(([k, words]) => <Button key={k} quiet={said[q.key] !== k} icon={said[q.key] === k ? Check : undefined} label={words} about={x.questions[q.key]} onPress={() => put(q.key, k)} />)}</View>))}
            <Button label={t`Send my answers`} busy={busy} onPress={() => void send()} />{again && <Button quiet label={t`Back`} onPress={() => setAgain(false)} />}
        </Card>
    );
}

function Read({ r, x, lang, busy, step }: { r: MyOperationRow; x: SheetText; lang: string; busy: boolean; step: Step }) {
    const [no, setNo] = useState<{ words: string; key: string } | null>(null);
    return (
        <Card title={t`What you should know`} note={t`Written by your hospital, signed by a doctor`}>
            {r.parts.map((k) => <View key={k} style={{ gap: 3 }}><T look="head">{x.parts[k]!.title}</T><T>{x.parts[k]!.words}</T></View>)}
            <View style={[note, { backgroundColor: '#e8ecff' }]}><T look="strong">{t`Reading this is not a yes.`}</T><T>{t`A doctor talks with you first. You may ask everything, you may say no, and you may change your mind.`}</T>{!r.self && <T>{t`Ask the hospital who has to say yes for a child.`}</T>}</View>
            {r.read ? <T look="strong">{t`You have read it. Language: ${r.read}`}</T> : r.open && !r.no && <Button icon={Check} label={t`I have read it`} busy={busy} onPress={() => void step((a) => a.operationSay(r.link, r.id, 'read', { sheet: r.sheet, lang, key: newKey() }), { kind: 'done', title: t`Written down that you have read it`, text: t`This is not a yes to the operation. You say yes or no after a doctor has talked with you.` })} />}
            {r.open && !r.no && (no ? <View style={{ gap: 10 }}><Field multiline label={t`Do you want to say why?`} value={no.words} onChangeText={(words) => setNo({ ...no, words })} maxLength={400} /><T>{t`Your care goes on. Somebody of the hospital talks with you about what else is possible.`}</T><Button label={t`Tell the hospital`} busy={busy} onPress={() => void step((a) => a.operationSay(r.link, r.id, 'no', { sheet: r.sheet, ...no }), { kind: 'done', title: t`The hospital sees that you do not want it`, text: t`Somebody will talk with you. Please call too if the day is near.` })} /><Button quiet label={t`Back`} onPress={() => setNo(null)} /></View>
                : <Button quiet icon={X} label={t`I do not want this operation`} onPress={() => setNo({ words: '', key: newKey() })} />)}
        </Card>
    );
}

function One({ r, busy, step }: { r: MyOperationRow; busy: boolean; step: Step }) {
    const mine = spoken();
    const [lang, setLang] = useState(r.langs.some((l) => l.key === mine) ? mine : 'en');
    const [now, setNow] = useState(r.now);
    const [q, setQ] = useState(() => ({ words: '', key: newKey() }));
    // The clock of the server goes on. The one of a phone can be wrong.
    useEffect(() => { const began = performance.now(); setNow(r.now); const timer = setInterval(() => setNow(r.now + (performance.now() - began) / 1000), 10_000); return () => clearInterval(timer); }, [r.now]);
    const x = r.texts[lang] ?? r.texts.en!;
    const [done, all] = operationSteps(r);
    const next = nextStop(r, now);
    const ask = async () => { if (await step((a) => a.operationSay(r.link, r.id, 'ask', { sheet: r.sheet, ...q }), { kind: 'done', title: t`Your question is there`, text: t`The hospital reads it and answers here, or talks with you.` })) setQ({ words: '', key: newKey() }); };
    return (
        <>
            <Panel><T look="title">{r.no ? t`You said that you do not want it` : r.ready ? t`${r.who} is ready` : t`Before the operation of ${r.who}`}</T><T>{x.name}. {r.at ? t`It begins most likely on ${clock(r.at)}.` : t`${shortDay(r.day)}, the hospital says the time later.`} {r.centre}.</T></Panel>
            {r.no && <View style={note}><T look="strong">{t`The hospital sees it.`}</T><T>{t`Somebody talks with you. Is the day near? Then call.`}</T>{r.open && <Button quiet label={t`I want to prepare for it again`} busy={busy} onPress={() => void step((a) => a.operationSay(r.link, r.id, 'again', { sheet: r.sheet, key: newKey() }), { kind: 'done', title: t`You prepare for it again`, text: t`This is not a yes yet. You say it after the talk with a doctor.` })} />}</View>}
            <Tiles tiles={[{ area: 'centres', icon: Check, value: t`${done} of ${all}`, label: t`Steps done` }, { area: 'store', icon: UtensilsCrossed, value: next ? leftWords(next.stamp! - now) : r.stops.length === 0 ? t`Ask` : r.at ? t`Nothing more` : t`Not known`, label: t`Until something ends`, note: next ? x.stops[next.key] : undefined }]} />
            {r.langs.length > 1 && <Card title={t`In which language do you want to read it?`}>{r.langs.map((l) => <Button key={l.key} quiet={l.key !== lang} icon={l.key === lang ? Check : undefined} label={l.title} onPress={() => setLang(l.key)} />)}</Card>}
            {r.yes && <Card title={r.yes.counts ? t`You said yes` : t`This yes does not count any more`} note={t`To ${r.yes.doctor}, ${clock(r.yes.at)}`}><T look="head">{r.yes.what}</T><T look="strong">{r.yes.side}</T>{r.yes.words === null ? <T>{t`The signed paper is at the hospital.`}</T> : <T>{r.yes.words}</T>}<T>{r.yes.counts ? t`Is something wrong here, the operation or the side? Call the hospital today. You may take your yes back at any time.` : t`A doctor talks with you again before anything is done.`}</T></Card>}
            <Times r={r} x={x} now={now} busy={busy} step={step} />
            <Questions key={r.sheet} r={r} x={x} busy={busy} step={step} />
            <Read r={r} x={x} lang={lang} busy={busy} step={step} />
            <Card title={t`Your questions`} note={t`Something is not clear? Ask before the day`}>{r.open && <><Field multiline label={t`Your question`} value={q.words} onChangeText={(words) => setQ({ ...q, words })} maxLength={400} /><Button quiet label={t`Ask the hospital`} busy={busy} onPress={() => void ask()} /></>}
                {r.asks.map((a) => <View key={a.id} style={box}><T look="head">{a.words}</T>{a.reply ? <><T>{a.reply.words ?? t`You talked about it.`}</T><T look="mute">{a.reply.by}, {clock(a.reply.at)}</T></> : <T look="mute">{t`The hospital has not answered yet.`}</T>}</View>)}</Card>
            {!r.open && <T look="mute">{t`You are in the hospital now. Say everything to the people there.`}</T>}
        </>
    );
}

/** Before an operation: the same rules and words as on the website. */
export default function Operation() {
    const { api, signOut } = useSession();
    const router = useRouter();
    const { data, setData, message, busy, again } = useLoad((a) => a.myOperation());
    const [told, setTold] = useState<Message | null>(null);
    const [working, setWorking] = useState(false);
    const step: Step = async (work, done) => {
        setWorking(true); setTold(null);
        try { setData(await work(api)); setTold(done); return true; } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else setTold(e.shown);
            return false;
        } finally { setWorking(false); }
    };
    return (
        <Screen under={t`Prepare at home`} title={t`Before the operation`} message={told ?? message} busy={busy && !data} again={again}>
            {!data && !busy && <Button label={t`Try again`} onPress={() => void again()} />}
            {data?.rows.map((r) => <One key={r.id} r={r} busy={working} step={step} />)}
            {data?.rows.length === 0 && <Card title={t`No operation is planned`}><T>{t`When a hospital plans one with you, you read here what will be done and until when to eat and drink. For that you need a code from the hospital once.`}</T></Card>}
            {data && <Button quiet label={t`Your stay`} onPress={() => router.navigate('/stay')} />}
        </Screen>
    );
}
