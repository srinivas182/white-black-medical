import { ApiError, type Message } from '@bwm/api';
import { ink } from '@bwm/design';
import { billStates } from '@bwm/domain/bill';
import { BarList, Button, Card, Panel, Screen, T, Tiles, useLoad, useSession } from '@bwm/mobile';
import { Banknote, Check, HeartPulse, Hourglass, ReceiptText, Users, Vault, X } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { Pressable, View } from 'react-native';
import { day, money } from '../patient-words';
import { useRefused, useWork } from '../work';

export default function Bills() {
    const { place, home } = useWork();
    const { api, signOut } = useSession();
    const router = useRouter();
    const { asked } = useLocalSearchParams<{ asked?: string }>();
    const refused = useRefused();
    const { data, message, busy, again } = useLoad((a) => a.bills(place.id), refused);
    const [told, setTold] = useState<Message | null>(asked ? { kind: 'done', title: 'The discount is sent for a yes', text: 'The bill is made as soon as the owner or practice manager agrees.' } : null);
    const [answering, setAnswering] = useState(false);
    const n = data?.numbers;

    const answer = async (id: string, yes: boolean) => {
        setAnswering(true);
        try {
            await api.answerDiscount(place.id, id, yes);
            setTold(yes ? { kind: 'done', title: 'The bill is made', text: 'With the discount you agreed to.' } : { kind: 'done', title: 'You said no', text: 'No bill was made.' });
        } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else if (!refused(e)) setTold(e.shown);
        } finally { setAnswering(false); }
        await again();
    };

    const giveBack = async (id: string, yes: boolean) => {
        setAnswering(true);
        try { await api.answerRefund(place.id, id, yes); setTold(yes ? { kind: 'done', title: 'The money goes back', text: 'It can take some days until the patient sees it.' } : { kind: 'done', title: 'You said no', text: 'No money goes back.' }); } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else if (!refused(e)) setTold(e.shown);
        } finally { setAnswering(false); }
        await again();
    };

    return (
        <Screen under={place.name} title="Bills" message={message ?? told} busy={busy} again={again}>
            {data && n && (
                <>
                    <Panel>
                        <T look="title">{n.openCount === 0 ? 'Everything is paid' : `${n.openCount} ${n.openCount === 1 ? 'bill is' : 'bills are'} still open`}</T>
                        {home.can.makeBills && <Button icon={HeartPulse} label="Choose a patient" onPress={() => router.push('/patients')} />}
                        <Button quiet icon={Vault} label="Cash-up" onPress={() => router.push('/cash')} />
                    </Panel>
                    {data.waiting.map((w) => (
                        <Card key={w.id} title={`Discount for ${w.patient}?`} note={`${w.asker}: ${w.reason}`}>
                            <T>Discount {w.discount}, then {money(w.total)} to pay.</T>
                            {data.mayApprove ? <><Button icon={Check} label="Yes, make the bill" busy={answering} onPress={() => void answer(w.id, true)} /><Button quiet icon={X} label="No" busy={answering} onPress={() => void answer(w.id, false)} /></> : <T look="mute">The owner or practice manager decides.</T>}
                        </Card>
                    ))}
                    {data.refunds.map((r) => (
                        <Card key={r.id} title={`Give ${money(r.amount)} back to ${r.patient}?`} note={`${r.asker}: ${r.reason}`}>
                            <T>Bill {r.number}, paid online.</T>
                            {data.mayApprove ? <><Button icon={Check} label="Yes, give it back" busy={answering} onPress={() => void giveBack(r.id, true)} /><Button quiet icon={X} label="No, keep it" busy={answering} onPress={() => void giveBack(r.id, false)} /></> : <T look="mute">The owner or practice manager decides.</T>}
                        </Card>
                    ))}
                    <Tiles tiles={[
                        { area: 'money', icon: Banknote, value: money(n.receivedToday), label: 'Received today' },
                        { area: 'day', icon: ReceiptText, value: money(n.billedToday), label: 'Billed today' },
                        { area: 'store', icon: Hourglass, value: money(n.open), label: 'Still open' },
                        { area: 'support', icon: Users, value: String(data.waiting.length), label: 'Discounts waiting' },
                    ]} />
                    <View style={{ gap: 10 }}>
                        <T look="head" style={{ fontSize: 21 }}>Newest bills</T>
                        {data.bills.length === 0 && <T>No bills yet. Open a patient and tap Make a bill.</T>}
                        {data.bills.map((b) => (
                            <Pressable key={b.id} accessibilityRole="button" accessibilityLabel={`Open bill ${b.number} of ${b.patient}`} onPress={() => router.push({ pathname: '/bill', params: { id: b.id } })} style={({ pressed }) => [{ borderRadius: 22, borderWidth: 1.5, borderColor: ink.line, padding: 15, gap: 2 }, pressed && { opacity: 0.6 }]}>
                                <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 12 }}><T look="head" style={{ flex: 1 }}>{b.patient}</T><T look="head">{money(b.total)}</T></View>
                                <T look="mute">Bill {b.number}, {day(b.day)}</T>
                                <T>{billStates[b.state]}{b.state === 'part' && `, ${money(b.open)} open`}</T>
                            </Pressable>
                        ))}
                    </View>
                    <Card title="How it came in today" note="All people together">
                        <BarList rows={n.ways} format={money} />
                    </Card>
                </>
            )}
        </Screen>
    );
}
