import { land } from '@bwm/domain/place';
import { ApiError, type BillForm, type Message, type Payer } from '@bwm/api';
import { ink } from '@bwm/design';
import { newKey, readDiscount } from '@bwm/domain/bill';
import { Button, Choice, Field, Panel, Screen, T, useLoad, useSession } from '@bwm/mobile';
import { Banknote, CreditCard, Minus, Plus, ReceiptText, UserRound, type LucideIcon } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { Pressable, View } from 'react-native';
import { money } from '../patient-words';
import { useRefused, useWork } from '../work';

export default function NewBill() {
    const { patient = '', visit, service, person } = useLocalSearchParams<{ patient: string; visit?: string; service?: string; person?: string }>();
    const { place } = useWork();
    const { data, message, busy, again } = useLoad((api) => api.billForm(place.id, patient), useRefused());
    return data ? <Form key={patient} form={data} visit={visit} service={service} person={person} /> : <Screen under={place.name} title="Make a bill" message={message} busy={busy} again={again}>{null}</Screen>;
}

const Round = ({ label, icon: Icon, onPress }: { label: string; icon: LucideIcon; onPress: () => void }) => (
    <Pressable accessibilityRole="button" accessibilityLabel={label} onPress={onPress} style={({ pressed }) => [{ width: 48, height: 48, borderRadius: 16, borderWidth: 1.5, borderColor: ink.line, backgroundColor: '#fff', alignItems: 'center', justifyContent: 'center' }, pressed && { opacity: 0.6 }]}><Icon size={22} color={ink.text} /></Pressable>
);

function Form({ form: f, visit, service, person }: { form: BillForm; visit?: string; service?: string; person?: string }) {
    const { api, signOut } = useSession();
    const { place, home } = useWork();
    const refused = useRefused();
    const router = useRouter();
    const [key] = useState(newKey);
    const [count, setCount] = useState<Record<string, number>>(service ? { [service]: 1 } : {});
    const [payer, setPayer] = useState<Payer>(f.patient.payer);
    const [doctor, setDoctor] = useState(f.doctors.find((d) => d.id === (person ?? home.me.id))?.id ?? (f.doctors.length === 1 ? f.doctors[0]!.id : ''));
    const [discount, setDiscount] = useState('');
    const [reason, setReason] = useState('');
    const [address, setAddress] = useState('');
    const [message, setMessage] = useState<Message | null>(null);
    const [busy, setBusy] = useState(false);
    const price = (s: BillForm['services'][number]) => s.prices[payer][doctor] ?? s.prices[payer][''] ?? null;
    const chosen = f.services.filter((s) => (count[s.id] ?? 0) > 0);
    const before = chosen.reduce((sum, s) => sum + (price(s) ?? 0) * count[s.id]!, 0);
    const off = readDiscount(discount, before);
    const total = before - (off ?? 0);
    const must = !home.can.team && !!off && (off * 100) / before > f.freeDiscount;
    const change = (id: string, by: number) => { setMessage(null); setCount((c) => ({ ...c, [id]: Math.min(99, Math.max(0, (c[id] ?? 0) + by)) })); };

    const save = async () => {
        if (chosen.length === 0) { setMessage({ kind: 'stopped', title: 'Check one thing', text: 'Choose at least one service.' }); return; }
        if (off === null) { setMessage({ kind: 'stopped', title: 'Check the discount', text: 'Type it like 50 or 10%, not more than the bill.' }); return; }
        setBusy(true); setMessage(null);
        try {
            const made = await api.makeBill(place.id, f.patient.id, { key, payer, doctor, lines: chosen.map((s) => ({ service: s.id, quantity: count[s.id]! })), discount, reason, bill_to: address, expected: total, visit });
            router.replace(made.bill ? { pathname: '/bill', params: { id: made.bill, made: '1' } } : { pathname: '/bills', params: { asked: '1' } });
        } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else if (!refused(e)) setMessage(e.shown);
        } finally { setBusy(false); }
    };

    return (
        <Screen under={place.name} title="Make a bill" message={message}>
            <View><T look="head" style={{ fontSize: 22 }}>{f.patient.name}</T><T look="mute">File {f.patient.number}. Tap what was done today.</T></View>
            {f.services.map((s) => {
                const p = price(s);
                const n = count[s.id] ?? 0;
                return (
                    <View key={s.id} style={{ flexDirection: 'row', alignItems: 'center', gap: 8, borderRadius: 20, borderWidth: 2, borderColor: n ? ink.text : ink.line, padding: 11 }}>
                        <View style={{ flex: 1 }}><T look="head" style={{ fontSize: 18 }}>{s.name}</T><T look="mute">{p === null ? 'No price yet' : money(p)}</T></View>
                        {p !== null && n > 0 && <><Round label={`One ${s.name} less`} icon={Minus} onPress={() => change(s.id, -1)} /><T look="head" accessibilityLiveRegion="polite" style={{ minWidth: 24, textAlign: 'center' }}>{n}</T></>}
                        {p !== null && <Round label={n ? `One ${s.name} more` : `Add ${s.name}`} icon={Plus} onPress={() => change(s.id, 1)} />}
                    </View>
                );
            })}
            {f.patient.medicalAid && (
                <>
                    <T look="strong">Who pays?</T>
                    <Choice title="The patient" icon={Banknote} area="money" on={payer === 'cash'} onPress={() => setPayer('cash')} />
                    <Choice title="Medical aid" note={f.patient.medicalAid} icon={CreditCard} area="support" on={payer === 'medical_aid'} onPress={() => setPayer('medical_aid')} />
                </>
            )}
            {f.doctors.length > 1 && <T look="strong">Treated by</T>}
            {f.doctors.length > 1 && f.doctors.map((d) => <Choice key={d.id} title={d.name} icon={UserRound} area="centres" on={doctor === d.id} onPress={() => setDoctor(doctor === d.id ? '' : d.id)} />)}
            <Field label={`Discount in ${land().moneyName} or %`} value={discount} onChangeText={setDiscount} placeholder="None" autoComplete="off" />
            {!!off && <Field label="Reason for the discount" value={reason} onChangeText={setReason} autoComplete="off" />}
            {f.addressAbove !== null && total > f.addressAbove && <Field label="Address of the patient" value={address} onChangeText={setAddress} multiline autoComplete="off" />}
            <Panel>
                <T>To pay</T><T look="title" accessibilityLiveRegion="polite">{money(total)}</T>
                {must && <T>The owner or practice manager must agree to this discount first.</T>}
                <Button icon={ReceiptText} label={must ? 'Ask for the discount' : 'Make the bill'} onPress={() => void save()} busy={busy} />
            </Panel>
            <Button quiet label="Back" onPress={() => router.replace({ pathname: '/patient', params: { id: f.patient.id } })} />
        </Screen>
    );
}
