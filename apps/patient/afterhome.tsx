import { doorWords, myAnswer, partWords, thingWords, type AfterAnswer, type MyAfter } from '@bwm/domain/after-home';
import type { Api, Message } from '@bwm/api';
import { newKey } from '@bwm/domain/bill';
import { dial, type MyHomePage } from '@bwm/domain/going-home';
import { lineWords } from '@bwm/domain/stay-medicines';
import { t } from '@bwm/domain/words';
import { Button, Card, Field, T, shortDay } from '@bwm/mobile';
import { Check, Phone } from '@bwm/mobile/icons';
import { useState } from 'react';
import { Linking, View } from 'react-native';

export type Step = (work: (a: Api) => Promise<MyHomePage>, done: Message | null) => Promise<boolean>;
interface Props { a: MyAfter; link: string; paper: string; busy: boolean; step: Step }
const box = { gap: 8, borderWidth: 1.5, borderColor: '#dbe1ec', borderRadius: 18, padding: 14 } as const;
const warn = { backgroundColor: '#fff1cf', borderRadius: 18, padding: 14, gap: 4 } as const;
const clock = (at: string) => `${shortDay(at.slice(0, 10))}, ${at.slice(11)}`;

function Questions({ a, link, paper, busy, step }: Props) {
    const q = a.questions!;
    const [answers, setAnswers] = useState<Record<string, AfterAnswer>>({});
    const [words, setWords] = useState('');
    const [key] = useState(newKey);
    const [missing, setMissing] = useState(false);
    const send = () => {
        if (q.list.some((l) => !answers[l.key])) { setMissing(true); return; }
        void step((api) => api.homeAfter(link, paper, { rule: q.rule, answers, words, key }), null); // The card itself says what comes now. No flower above "please call".
    };
    return (
        <Card title={t`How are you at home?`} note={t`A few short questions of the hospital`}><View style={warn}><T look="strong">{t`Do you feel very ill now?`}</T><T>{t`Do not write here. Call. The numbers stand on this page.`}</T></View>
            {q.list.map((l) => <View key={l.key} style={box}><T look="head">{l.words}</T>{missing && !answers[l.key] && <T style={{ color: '#b3152e' }}>{t`Please answer every question.`}</T>}{(['yes', 'no', 'unknown'] as AfterAnswer[]).map((v) => <Button key={v} quiet={answers[l.key] !== v} icon={answers[l.key] === v ? Check : undefined} label={myAnswer(v)} about={l.words} onPress={() => setAnswers({ ...answers, [l.key]: v })} />)}</View>)}
            <Field multiline label={t`Do you want to tell us more?`} value={words} onChangeText={setWords} maxLength={600} /><Button label={t`Send it`} busy={busy} onPress={send} /></Card>
    );
}

/** The same rules and words as on the website. */
export function HowAreYou(p: Props & { numbers: { title: string; number: string }[] }) {
    const s = p.a.said;
    if (p.a.questions) return <Questions {...p} />;
    if (!s) return null;
    const waits = s.look && !s.phone && !s.seen;
    return (
        <Card title={waits ? t`Please call now` : t`How are you at home?`} note={s.phone ? t`You talked with the hospital, ${clock(s.at)}` : t`You answered, ${clock(s.at)}`}>
            {waits && <><T look="strong">{t`One of your answers can mean that you need help.`}</T><T>{t`Do not wait for us.`}</T>{p.numbers.map((n) => <Button key={`${n.title}${n.number}`} icon={Phone} label={`${n.title}: ${n.number}`} onPress={() => void Linking.openURL(dial(n.number))} />)}</>}
            {s.answers.map((x, i) => <T key={i}>{x.words} {myAnswer(x.answer)}</T>)}{s.words !== '' && <T>"{s.words}"</T>}
            {s.agreed ? <><T look="strong">{t`What we agreed:`}</T><T>{s.agreed}</T></> : null}{s.seen && <T look="strong">{t`${s.seen.by} has looked at it, ${clock(s.seen.at)}`}</T>}
            {!waits && <T look="mute">{t`Has something changed? Then please call.`}</T>}
        </Card>
    );
}

export function Things({ a }: { a: MyAfter }) {
    if (a.things.length === 0) return null;
    return <Card title={t`Things for your home`}>{a.things.map((x) => <View key={x.id} style={box}><T look="head">{x.name}</T><T>{thingWords(x.state)}{x.needed && ['wanted', 'asked'].includes(x.state) ? `, ${shortDay(x.needed)}` : ''}</T>{x.back && x.state !== 'back' && <T>{t`It goes back on ${shortDay(x.back)}`}</T>}{x.from !== '' && <T look="mute">{x.from}</T>}{x.phone !== '' && <Button quiet icon={Phone} label={x.phone} about={x.name} onPress={() => void Linking.openURL(dial(x.phone))} />}</View>)}</Card>;
}

export function Report({ a, link, paper, busy, step }: Props) {
    const r = a.report;
    const [open, setOpen] = useState(false);
    if (!r) return null;
    const say = (door: string, answer: 'yes' | 'no' | 'stop') => void step((api) => api.homeDoctor(link, paper, door, answer), answer === 'yes' ? { kind: 'done', title: t`You said yes`, text: t`The hospital sends the report to this doctor. You can stop it at any time.` } : answer === 'no' ? { kind: 'done', title: t`You said no`, text: t`Nothing goes out. Your care stays the same.` } : { kind: 'done', title: t`Stopped`, text: t`This doctor cannot open the report any more.` });
    const part = (title: string, body: string) => <View key={title} style={{ gap: 2 }}><T look="head">{title}</T><T>{body}</T></View>;
    return (
        <Card title={t`The report for your next doctor`} note={t`Signed by ${r.signed!.by}, ${shortDay(r.signed!.at.slice(0, 10))}`}><T>{t`It is written for doctors. Is a word not clear? Ask us.`}</T><Button quiet label={open ? t`Close the report` : t`Read the report`} onPress={() => setOpen(!open)} />
            {open && <View style={{ gap: 12 }}>{r.asks.length > 0 && part(t`What we ask the next doctor to do`, r.asks.map((x) => `• ${x.day ? `${t`Until ${shortDay(x.day)}`}: ` : ''}${x.words}`).join('\n'))}{r.parts.map((x) => part(partWords(x.key), x.words))}{part(t`Your medicines`, r.medicines ? r.medicines.lines.map((l) => `• ${l.name}, ${lineWords(l.state as 'go')}${l.how ? `. ${l.how}` : ''}`).join('\n') : t`There is no list yet.`)}{part(t`Whom the doctor calls`, `${r.contact.name}: ${r.contact.phone}`)}</View>}
            {r.doors.map((d) => <View key={d.id} style={box}><T look="head">{d.who.name}</T><T>{d.who.practice}</T><T>{doorWords(d)}</T>
                {d.state === 'asked' && <>{r.private && <View style={warn}><T look="strong">{t`It tells something very private.`}</T><T>{t`Read it well before you decide.`}</T></View>}<T look="mute">{t`Your yes counts only for this doctor and this report. If you say no, your care stays the same.`}</T><Button icon={Check} label={t`Yes, this doctor may read it`} about={d.who.name} busy={busy} onPress={() => say(d.id, 'yes')} /><Button quiet label={t`No`} about={d.who.name} busy={busy} onPress={() => say(d.id, 'no')} /></>}
                {['yes', 'open'].includes(d.state) && <Button quiet label={t`Stop it`} about={d.who.name} busy={busy} onPress={() => say(d.id, 'stop')} />}</View>)}
        </Card>
    );
}
