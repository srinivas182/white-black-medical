import { land } from '@bwm/domain/place';
import { ApiError, type BillFile, type Message } from '@bwm/api';
import { status } from '@bwm/design';
import { handWays, newKey, payWays, refundStates, type PayWay } from '@bwm/domain/bill';
import { Button, Card, Choice, Field, Panel, Screen, T, useLoad, useSession } from '@bwm/mobile';
import { Banknote, Check, CreditCard, Globe, Landmark, MessageSquareText, QrCode, ReceiptText, ShieldCheck } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useEffect, useState } from 'react';
import { View } from 'react-native';
import { SvgXml } from 'react-native-svg';
import { day, money } from '../patient-words';
import { useRefused, useWork } from '../work';

const looks = { cash: [Banknote, 'money'], card: [CreditCard, 'centres'], bank_transfer: [Landmark, 'setup'], medical_aid: [ShieldCheck, 'support'], online: [Globe, 'day'] } as const;
const plain = (cents: number) => `${Math.floor(cents / 100)}${cents % 100 ? `,${String(cents % 100).padStart(2, '0')}` : ''}`;

export default function Bill() {
    const { id = '', made } = useLocalSearchParams<{ id: string; made?: string }>();
    return <File key={id} id={id} made={!!made} />;
}

function File({ id, made }: { id: string; made: boolean }) {
    const { place } = useWork();
    const router = useRouter();
    const { data, setData, message, busy, again } = useLoad((api) => api.bill(place.id, id), useRefused());
    const [told, setTold] = useState<Message | null>(null);
    const { api, signOut } = useSession();
    const refused = useRefused();
    const [sending, setSending] = useState(false);
    const b = data?.bill;
    const send = async () => {
        setSending(true);
        try { await api.sendBill(place.id, id); setTold({ kind: 'done', title: 'The message is on its way', text: 'It says the amount, never what was done.' }); } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else if (!refused(e)) setTold(e.shown);
        } finally { setSending(false); }
    };
    const good: Message | null = b && made ? { kind: 'done', title: `Bill ${b.number} is ready`, text: 'Now write down how it is paid.' } : null;
    const row = (k: string, v: string, key: string | number = k) => <View key={key} accessible style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 14 }}><T style={{ flex: 1 }}>{k}</T><T look="strong">{v}</T></View>;
    return (
        <Screen under={place.name} title={b ? `Bill ${b.number}` : 'Bill'} message={message ?? told ?? good} busy={busy} again={again}>
            {b && (
                <>
                    <Panel><T look="title">{b.open > 0 ? `${money(b.open)} to pay` : b.open < 0 ? `Give ${money(-b.open)} back` : b.creditNote ? 'Cancelled' : 'Paid in full'}</T><T style={{ fontSize: 18 }}>{b.patient}, {day(b.day)}</T></Panel>
                    {data.mayReceive && b.open > 0 && <Pay key={b.open} bill={b} onPaid={(next, words) => { setData(next); setTold(words); }} />}
                    {data.mayReceive && b.open > 0 && b.online.possible && <Scan bill={b} look={() => void again()} />}
                    <Card title="What is on it" note={b.details.doctor ? `Treated by ${b.details.doctor}` : undefined}>
                        {b.lines.map((l) => row(l.quantity > 1 ? `${l.name}, ${l.quantity} times` : l.name, money(l.price * l.quantity), l.id))}
                        {b.discount > 0 && row(`Discount: ${b.details.discountReason}`, money(-b.discount))}
                        {b.vat > 0 && row('VAT inside', money(b.vat))}
                        {row('Total', money(b.total))}
                    </Card>
                    <Card title="Payments">{b.payments.length === 0 ? <T>None yet.</T> : b.payments.map((p) => row(`${payWays[p.way]}${p.undoes ? ', undone' : ''}, receipt ${p.number}`, money(p.amount), p.id))}</Card>
                    {b.online.refunds.length > 0 && <Card title="Money given back online">{b.online.refunds.map((r) => row(`${refundStates[r.state]}: ${r.reason}`, money(r.amount), r.id))}</Card>}
                    {data.mayReceive && !b.creditNote && <Button quiet icon={MessageSquareText} label="Send to the phone of the patient" onPress={() => void send()} busy={sending} />}
                    <T look="mute">Print, cancel or undo on the website.</T>
                </>
            )}
            <Button quiet icon={ReceiptText} label="All bills" onPress={() => router.replace('/bills')} />
        </Screen>
    );
}

/** The patient scans it with the own phone. We look now and then if it is paid. */
function Scan({ bill, look }: { bill: BillFile; look: () => void }) {
    const { api, signOut } = useSession();
    const { place } = useWork();
    const refused = useRefused();
    const [picture, setPicture] = useState<string | null>(null);
    const [told, setTold] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    useEffect(() => {
        if (!picture) return;
        const timer = setInterval(look, 6000);
        return () => clearInterval(timer);
    }, [picture, look]);
    const show = async () => {
        setBusy(true); setTold(null);
        try { setPicture((await api.payLink(place.id, bill.id)).picture); } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else if (!refused(e)) setTold(e.shown.text);
        } finally { setBusy(false); }
    };
    return (
        <Card title={picture ? `Scan to pay ${money(bill.open)}` : 'Pay online'} note={picture ? 'With the camera of the phone. The bill changes by itself.' : 'Straight to the account of your centre'}>
            {picture ? <View accessible accessibilityRole="image" accessibilityLabel="Code to scan with a phone" style={{ alignItems: 'center' }}><SvgXml xml={picture} width={260} height={260} /></View> : <Button quiet icon={QrCode} label="Show the code to pay" busy={busy} onPress={() => void show()} />}
            {told && <T>{told}</T>}
        </Card>
    );
}

function Pay({ bill, onPaid }: { bill: BillFile; onPaid: (next: { bill: BillFile; mayReceive: boolean }, words: Message | null) => void }) {
    const { api, signOut } = useSession();
    const { place } = useWork();
    const refused = useRefused();
    const [key] = useState(newKey);
    const [way, setWay] = useState<PayWay | ''>(bill.payer === 'medical_aid' ? 'medical_aid' : '');
    const [amount, setAmount] = useState(plain(bill.open));
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const save = async () => {
        setBusy(true); setErrors({});
        try {
            const next = await api.pay(place.id, bill.id, { key, way, amount });
            onPaid(next, { kind: 'done', title: 'The payment is written down', text: `Receipt ${next.bill.payments.at(-1)?.number} is on the bill.` });
        } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut();
            else if (refused(e)) return;
            else if (Object.keys(e.fields).length) setErrors(e.fields); else setErrors({ amount: e.shown.text });
        } finally { setBusy(false); }
    };
    return (
        <Card title="Write down a payment" note="After the money is in your drawer or account">
            {handWays.map((w) => <Choice key={w} title={payWays[w]} icon={looks[w][0]} area={looks[w][1]} on={way === w} onPress={() => { setWay(w); setErrors({}); }} />)}
            {errors.way && <T look="strong" accessibilityRole="alert" style={{ color: status.bad }}>{errors.way}</T>}
            <Field big label={`Amount in ${land().moneyName}`} value={amount} onChangeText={(v) => { setAmount(v); setErrors({}); }} error={errors.amount} keyboardType="decimal-pad" autoComplete="off" />
            <Button icon={Check} label="Save the payment" onPress={() => void save()} busy={busy} />
        </Card>
    );
}
