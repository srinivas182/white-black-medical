import { ApiError, type Message } from '@bwm/api';
import { newKey } from '@bwm/domain/bill';
import { moneySteps, moneyStates } from '@bwm/domain/patient-money';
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
    const attempt = async (work: () => Promise<void>) => {
        setWorking(true); setTold(null);
        try { await work(); } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else setTold(e.shown);
        } finally { setWorking(false); }
    };
    const ask = () => attempt(async () => { key.current ||= newKey(); setData(await api.askBill(link, id, words.trim(), key.current)); key.current = ''; setWords(''); setOpen(false); setTold({ kind: 'done', title: t`Your question is at the desk`, text: t`The answer comes here, under the bill.` }); });
    return (
        <Screen under={b ? `${b.who}, ${dayText(b.day)}, ${b.centre}` : t`My bills`} title={b ? t`Bill ${b.number}` : t`One moment`} busy={busy || working} again={again} message={told ?? message}>
            {b && s && <>
                <Panel area={s.area}>
                    <T look="strong">{say(s.title)}</T><T look="title" style={{ fontSize: 44, lineHeight: 50 }}>{rands(b.due > 0 ? b.due : b.total)}</T>
                    <T style={{ fontSize: 18 }}>{say(s.text)}</T>
                    {b.part && <T look="strong">{`${say(b.part.why)}.${b.part.words ? ` ${b.part.words}` : ''}`}</T>}
                    {b.due > 0 && (b.online ? <><Button icon={CreditCard} label={t`Pay ${rands(b.due)}`} busy={working} onPress={() => void attempt(async () => { await Linking.openURL((await api.payBill(link, id)).address); })} /><T>{t`The money goes straight to the centre. We never see your card.`}</T></> : <T look="strong">{t`This centre takes no payment online. Pay at the desk.`}</T>)}
                </Panel>
                {b.byAid && b.state !== 'cancelled' && <Card title={t`Where the claim is`}>
                    {moneySteps.map((name, i) => <View key={name} accessible accessibilityLabel={`${say(name)}${i < s.step ? `, ${t`done`}` : i === s.step ? `, ${t`now`}` : ''}`} style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}><View style={{ width: 32, height: 32, borderRadius: 16, alignItems: 'center', justifyContent: 'center', backgroundColor: i <= s.step ? areas[s.area].base : '#dfe3ee' }}>{i < s.step ? <Check size={18} color="#fff" /> : <T look="strong" style={{ color: i === s.step ? '#fff' : '#4a5168' }}>{String(i + 1)}</T>}</View><T look={i === s.step ? 'head' : undefined}>{say(name)}</T></View>)}
                    {!!b.sent && <T look="mute">{b.scheme ? t`Sent to ${b.scheme} on ${dayText(b.sent)}.` : t`Sent to the medical aid on ${dayText(b.sent)}.`}</T>}
                </Card>}
                <Card title={t`What stands on it`}>
                    {b.lines.map((l, i) => <Line key={i} name={l.name} note={l.quantity > 1 ? t`${l.quantity} times` : undefined} amount={rands(l.amount)} />)}
                    <Line name={t`Whole bill`} amount={rands(b.total)} />
                    {b.payments.map((p) => <Line key={p.id} name={p.aid ? t`Paid by the medical aid` : t`Paid by you`} note={dayText(p.day)} amount={rands(p.amount)} />)}
                </Card>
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
