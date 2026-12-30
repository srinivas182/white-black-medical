import { ApiError, type Message } from '@bwm/api';
import { newKey } from '@bwm/domain/bill';
import { moneySteps, moneyStates } from '@bwm/domain/patient-money';
import { doorState, lookWords, paperKinds, paperLines } from '@bwm/domain/proof';
import { myStayWords, myUnit } from '@bwm/domain/stay-final';
import { say, t } from '@bwm/domain/words';
import { areas } from '@bwm/design';
import { Button, Card, Field, Panel, Screen, T, dayText, useLoad, useSession } from '@bwm/mobile';
import { Check, CreditCard, MessageCircleQuestion, ReceiptText, Send } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useRef, useState } from 'react';
import { Linking, View } from 'react-native';
import { Call } from '../parts';
import { rands } from '../rands';

const Line = ({ name, note, amount }: { name: string; note?: string; amount: string }) => <View accessible style={{ flexDirection: 'row', gap: 12, justifyContent: 'space-between', borderBottomWidth: 1, borderColor: '#dfe3ee', paddingBottom: 10 }}><View style={{ flex: 1 }}><T>{name}</T>{!!note && <T look="mute">{note}</T>}</View><T look="strong">{amount}</T></View>;

/** One bill: what to do now, where the claim is, and what stands on it. Never the code of the illness. */
export default function Bill() {
    const { link = '', id = '' } = useLocalSearchParams<{ link: string; id: string }>();
    const { data, setData, message, busy, again } = useLoad((a) => a.myBill(link, id));
    const { api, signOut } = useSession();
    const router = useRouter();
    const [told, setTold] = useState<Message | null>(null);
    const [working, setWorking] = useState(false);
    const [open, setOpen] = useState(false);
    const [words, setWords] = useState('');
    // The same tap sent twice is one question.
    const key = useRef('');
    const b = data?.page.bill;
    const s = b && moneyStates[b.state];
    const stay = b?.stay ? myStayWords(b.stay, b.due + b.payments.reduce((n, p) => n + (p.aid ? 0 : p.amount), 0), rands, dayText) : null;
    const attempt = async (work: () => Promise<void>) => {
        setWorking(true); setTold(null);
        try { await work(); } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else setTold(e.shown);
        } finally { setWorking(false); }
    };
    const ask = () => attempt(async () => { key.current ||= newKey(); setData(await api.askBill(link, id, words.trim(), key.current)); key.current = ''; setWords(''); setOpen(false); setTold({ kind: 'done', title: t`Your question is at the desk`, text: t`The answer comes here, under the bill.` }); });
    const papers = (ask: string, yes: boolean) => attempt(async () => { setData(await api.answerPapers(link, id, ask, yes)); setTold(yes ? { kind: 'done', title: t`Your yes is written down`, text: t`You can stop it here at any time.` } : { kind: 'done', title: t`Your no is written down`, text: t`The centre gives no papers about your health. If they were given already, the page is closed now.` }); });
    return (
        <Screen under={b ? `${b.who}, ${dayText(b.day)}, ${b.centre}` : t`My bills`} title={b ? t`Bill ${b.number}` : t`One moment`} busy={busy || working} again={again} message={told ?? message}>
            {b && s && <>
                <Panel area={s.area}>
                    <T look="strong">{say(s.title)}</T><T look="title" style={{ fontSize: 44, lineHeight: 50 }}>{rands(b.due > 0 ? b.due : b.total)}</T>
                    <T style={{ fontSize: 18 }}>{say(s.text)}</T>
                    {stay && <T>{stay.stay}</T>}{!!stay?.told && <T>{stay.told}</T>}{!!b.stay?.words && <T>{b.stay.words}</T>}
                    {b.part && <T look="strong">{`${say(b.part.why)}.${b.part.words ? ` ${b.part.words}` : ''}`}</T>}
                    {b.due > 0 && (b.online ? <><Button icon={CreditCard} label={t`Pay ${rands(b.due)}`} busy={working} onPress={() => void attempt(async () => { await Linking.openURL((await api.payBill(link, id)).address); })} /><T>{t`The money goes straight to the centre. We never see your card.`}</T></> : <T look="strong">{t`This centre takes no payment online. Pay at the desk.`}</T>)}
                </Panel>
                {b.byAid && b.state !== 'cancelled' && <Card title={t`Where the claim is`}>
                    {moneySteps.map((name, i) => <View key={name} accessible accessibilityLabel={`${say(name)}${i < s.step ? `, ${t`done`}` : i === s.step ? `, ${t`now`}` : ''}`} style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}><View style={{ width: 32, height: 32, borderRadius: 16, alignItems: 'center', justifyContent: 'center', backgroundColor: i <= s.step ? areas[s.area].base : '#dfe3ee' }}>{i < s.step ? <Check size={18} color="#fff" /> : <T look="strong" style={{ color: i === s.step ? '#fff' : '#4a5168' }}>{String(i + 1)}</T>}</View><T look={i === s.step ? 'head' : undefined}>{say(name)}</T></View>)}
                    {!!b.sent && <T look="mute">{b.scheme ? t`Sent to ${b.scheme} on ${dayText(b.sent)}.` : t`Sent to the medical aid on ${dayText(b.sent)}.`}</T>}
                </Card>}
                <Card title={t`What stands on it`}>
                    {b.lines.map((l, i) => <Line key={i} name={l.name} note={b.stay ? (myUnit(l.quantity, l.unit, rands(l.price ?? 0)) ?? undefined) : l.quantity > 1 ? t`${l.quantity} times` : undefined} amount={rands(l.amount)} />)}
                    <Line name={t`Whole bill`} amount={rands(b.total)} />
                    {b.stay && <T look="mute">{t`Everything of the hospital for this stay stands on this one bill. Doctors with their own practice may send their own.`}</T>}
                    {b.payments.map((p) => <Line key={p.id} name={p.aid ? t`Paid by the medical aid` : t`Paid by you`} note={dayText(p.day)} amount={rands(p.amount)} />)}
                </Card>
                {b.proof && <Card title={t`Papers for your medical aid`} note={t`It asked for more about this claim. You decide.`}>
                    {b.proof.asks.map((a) => <View key={a.id} style={{ gap: 10, borderRadius: 18, padding: 14, borderWidth: 1.5, borderColor: '#dfe3ee' }}>
                        {a.papers.map((x) => <View key={x.kind}><T look="strong">{say(paperKinds[x.kind].title)}</T>{paperLines(x.kind, x.body).map((l, i) => <T key={i}>{l}</T>)}</View>)}
                        <T look="strong">{a.agreed === 'yes' ? (a.given ? t`You said yes. Given on ${dayText(a.given)}.` : t`You said yes. The centre can give them now.`) : a.agreed === 'no' ? t`You said no. These papers stay at the centre.` : t`May the centre give these papers to your medical aid?`}</T>
                        {a.agreed === null && <T look="mute">{t`Without them it may pay less. Then the centre asks you for the rest.`}</T>}
                        {a.agreed !== 'yes' && !a.given && <Button label={t`Yes, they may`} busy={working} onPress={() => void papers(a.id, true)} />}
                        {a.agreed !== 'no' && <Button quiet label={a.agreed === 'yes' ? t`Stop it` : t`No`} busy={working} onPress={() => void papers(a.id, false)} />}
                    </View>)}
                    {b.proof.doors.map((d) => <View key={d.id} style={{ borderRadius: 18, padding: 14, backgroundColor: areas.control.tint }}><T look="strong">{`${d.who}, ${d.company}`}</T><T>{doorState(d)}</T>{d.looks.length ? d.looks.slice(0, 20).map((l) => <T key={l.id} look="mute">{`${lookWords(l.what)}, ${dayText(l.at.slice(0, 10))}, ${l.at.slice(11)}`}</T>) : <T look="mute">{t`Nobody has looked yet.`}</T>}</View>)}
                </Card>}
                <Card title={t`Something is not clear?`} note={t`The desk answers questions about money.`}>
                    {b.talk.map((l) => <View key={l.id} accessible style={{ alignSelf: l.mine ? 'flex-end' : 'flex-start', maxWidth: '92%', borderRadius: 18, padding: 12, backgroundColor: l.mine ? '#e7ebff' : '#fff', borderWidth: 1.5, borderColor: '#dfe3ee' }}><T>{l.words}</T><T look="mute">{`${l.name}, ${dayText(l.at.slice(0, 10))}`}</T></View>)}
                    {open ? <><Field label={t`Your question`} value={words} onChangeText={setWords} maxLength={500} multiline /><Button icon={Send} label={t`Send my question`} busy={working} onPress={() => void ask()} /><Button quiet label={t`Back`} onPress={() => setOpen(false)} /></> : <Button quiet icon={MessageCircleQuestion} label={t`Ask about this bill`} onPress={() => setOpen(true)} />}
                    {!!b.phone && <Call label={b.phone} number={b.phone} colour={areas.centres.base} />}
                </Card>
            </>}
            {!data && message && <Button label={t`Try again`} onPress={() => void again()} />}
            <Button quiet icon={ReceiptText} label={t`My bills`} onPress={() => router.replace('/money')} />
        </Screen>
    );
}
