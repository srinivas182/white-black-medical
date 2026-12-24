import { ApiError, type Double, type Message, type PatientFile } from '@bwm/api';
import { ink, status } from '@bwm/design';
import { readIdNumber } from '@bwm/domain/id-number';
import { Button, Choice, Field, Screen, T, useLoad, useSession } from '@bwm/mobile';
import { Banknote, Check, CreditCard, UserPlus } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useRef, useState } from 'react';
import { Pressable, View } from 'react-native';
import { day, idKinds, sexes } from '../patient-words';
import { useRefused, useWork } from '../work';

/** One form for a new patient and for a correction. It opens when the old data is there. */
export default function Register() {
    const { id } = useLocalSearchParams<{ id?: string }>();
    return id ? <Loaded key={id} id={id} /> : <Form key="new" />;
}

function Loaded({ id }: { id: string }) {
    const { place } = useWork();
    const { data, message, busy, again } = useLoad((api) => api.patient(place.id, id), useRefused());
    return data ? <Form patient={data.patient} /> : <Screen under={place.name} title="Correct" message={message} busy={busy} again={again}>{null}</Screen>;
}

function Chips<K extends string>({ name, options, value, onChange, error }: { name: string; options: Record<K, string>; value: string; onChange: (k: K) => void; error?: string }) {
    return (
        <View style={{ gap: 7 }}>
            <T look="strong">{name}</T>
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
                {(Object.entries(options) as [K, string][]).map(([k, label]) => {
                    const on = value === k;
                    return <Pressable key={k} accessibilityRole="button" accessibilityLabel={label} accessibilityState={{ selected: on }} onPress={() => onChange(k)} style={{ minHeight: 48, justifyContent: 'center', borderRadius: 24, borderWidth: 2, paddingHorizontal: 17, borderColor: on ? ink.text : ink.line, backgroundColor: on ? ink.text : '#fff' }}><T look="strong" style={{ color: on ? '#fff' : ink.text }}>{label}</T></Pressable>;
                })}
            </View>
            {error && <T look="strong" accessibilityRole="alert" style={{ color: status.bad }}>{error}</T>}
        </View>
    );
}

const iso = (d: string, m: string, y: string) => (d && m && y.length === 4 ? `${y}-${m.padStart(2, '0')}-${d.padStart(2, '0')}` : '');

function Form({ patient }: { patient?: PatientFile }) {
    const { api, signOut } = useSession();
    const { place } = useWork();
    const refused = useRefused();
    const router = useRouter();
    const started = useRef(Date.now());
    const [y = '', m = '', d = ''] = (patient?.birthDate ?? '').split('-');
    const [form, setForm] = useState({
        id_kind: patient?.idKind ?? 'za', id_number: patient?.idNumber ?? '', first_name: patient?.firstName ?? '', last_name: patient?.lastName ?? '', d, m, y, sex: patient?.sex ?? '', phone: patient?.phone ?? '',
        payer: patient?.payer ?? '', scheme: patient?.medicalAid?.scheme ?? '', plan: patient?.medicalAid?.plan ?? '', member: patient?.medicalAid?.member ?? '', dependant: patient?.medicalAid?.dependant ?? '', messages: patient?.messages === 'yes' || patient?.messages === 'no' ? patient.messages : '',
    });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [message, setMessage] = useState<Message | null>(null);
    const [doubles, setDoubles] = useState<Double[]>([]);
    const [busy, setBusy] = useState(false);
    /** Changes fields and takes away their old errors, so a corrected field never still looks wrong. */
    const set = (change: Partial<typeof form>) => {
        setForm((f) => ({ ...f, ...change } as typeof form));
        setMessage(null); setDoubles([]);
        setErrors((old) => Object.fromEntries(Object.entries(old).filter(([k]) => !(k in change) && !(k === 'birth_date' && ('d' in change || 'm' in change || 'y' in change)))));
    };
    const read = form.id_kind === 'za' ? readIdNumber(form.id_number) : null;

    const typeId = (v: string) => {
        const found = form.id_kind === 'za' ? readIdNumber(v) : null;
        const [fy, fm, fd] = found?.birthDate.split('-') ?? [];
        set({ id_number: v, ...(found && { y: fy, m: fm, d: fd, sex: found.sex }) });
    };
    const save = async (notSame: string[]) => {
        setBusy(true); setErrors({}); setMessage(null); setDoubles([]);
        try {
            const { d: dd, m: mm, y: yy, ...rest } = form;
            const body = { ...rest, birth_date: iso(dd, mm, yy), not_same: notSame, seconds: Math.round((Date.now() - started.current) / 1000) };
            const saved = patient ? await api.correctPatient(place.id, patient.id, body) : await api.registerPatient(place.id, body);
            router.replace({ pathname: '/patient', params: { id: saved.patient.id, done: patient ? 'saved' : 'new' } });
        } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut();
            else if (refused(e)) return;
            else if (Object.keys(e.fields).length) { setErrors(e.fields); setMessage(e.shown); } else { setDoubles(e.doubles); setMessage(e.shown); }
        } finally { setBusy(false); }
    };
    const sure = doubles.some((x) => x.sure);

    return (
        <Screen under={place.name} title={patient ? `Correct ${patient.firstName}` : 'Register a patient'} message={message}>
            {doubles.length > 0 && (
                <View style={{ gap: 10, backgroundColor: '#fff1cf', borderRadius: 24, padding: 15 }}>
                    <T>{sure ? 'This ID number is in your files already. Open the file that is there.' : 'Two files for one person are dangerous: allergies can be missed.'}</T>
                    {doubles.map((x) => (
                        <View key={x.id} style={{ backgroundColor: '#fff', borderRadius: 20, padding: 14, gap: 8 }}>
                            <View><T look="head">{x.name}</T><T>Born {day(x.birthDate)}, file {x.number}</T><T look="mute">{x.why}</T></View>
                            <Button label="Yes, open this file" onPress={() => router.replace({ pathname: '/patient', params: { id: x.id } })} />
                        </View>
                    ))}
                    {!sure && <Button quiet label="No, this is somebody else" busy={busy} onPress={() => void save(doubles.map((x) => x.id))} />}
                </View>
            )}
            <Chips name="Kind of ID" options={idKinds} value={form.id_kind} onChange={(k) => set({ id_kind: k, id_number: '' })} />
            {form.id_kind !== 'none' && <Field big label={form.id_kind === 'za' ? 'ID number' : 'Passport number'} value={form.id_number} onChangeText={typeId} error={errors.id_number} keyboardType={form.id_kind === 'za' ? 'number-pad' : 'default'} autoCapitalize="characters" autoComplete="off" />}
            {read && <T accessibilityLiveRegion="polite">The number is right. Birth date and sex are filled in.</T>}
            <Field label="First name" value={form.first_name} onChangeText={(v) => set({ first_name: v })} error={errors.first_name} autoComplete="off" autoCorrect={false} />
            <Field label="Last name" value={form.last_name} onChangeText={(v) => set({ last_name: v })} error={errors.last_name} autoComplete="off" autoCorrect={false} />
            <T look="strong">Birth date</T>
            <View style={{ flexDirection: 'row', gap: 10 }}>
                <View style={{ flex: 1 }}><Field label="Day" value={form.d} onChangeText={(v) => set({ d: v })} keyboardType="number-pad" maxLength={2} /></View>
                <View style={{ flex: 1 }}><Field label="Month" value={form.m} onChangeText={(v) => set({ m: v })} keyboardType="number-pad" maxLength={2} /></View>
                <View style={{ flex: 1.4 }}><Field label="Year" value={form.y} onChangeText={(v) => set({ y: v })} keyboardType="number-pad" maxLength={4} /></View>
            </View>
            {errors.birth_date && <T look="strong" accessibilityRole="alert" style={{ color: status.bad }}>{errors.birth_date}</T>}
            <Chips name="Sex" options={sexes} value={form.sex} onChange={(k) => set({ sex: k })} error={errors.sex} />
            <Field label="Phone number, if there is one" value={form.phone} onChangeText={(v) => set({ phone: v })} error={errors.phone} keyboardType="phone-pad" autoComplete="off" />
            {form.phone.trim() !== '' && <Chips name="May we send reminders to this phone?" options={{ yes: 'Yes, send', no: 'No, do not' }} value={form.messages} onChange={(k) => set({ messages: k })} />}
            <T look="strong">Who pays?</T>
            <Choice title="The patient" note="Cash, card or bank transfer" icon={Banknote} area="money" on={form.payer === 'cash'} onPress={() => set({ payer: 'cash' })} />
            <Choice title="Medical aid" note="Keep the card at hand" icon={CreditCard} area="support" on={form.payer === 'medical_aid'} onPress={() => set({ payer: 'medical_aid' })} />
            {errors.payer && <T look="strong" accessibilityRole="alert" style={{ color: status.bad }}>{errors.payer}</T>}
            {form.payer === 'medical_aid' && (
                <>
                    <Field label="Name of the medical aid" value={form.scheme} onChangeText={(v) => set({ scheme: v })} error={errors.scheme} autoComplete="off" />
                    <Field label="Member number" value={form.member} onChangeText={(v) => set({ member: v })} error={errors.member} autoComplete="off" />
                    <Field label="Plan, if you know it" value={form.plan} onChangeText={(v) => set({ plan: v })} error={errors.plan} autoComplete="off" />
                    <Field label="Dependant code on the card" value={form.dependant} onChangeText={(v) => set({ dependant: v })} error={errors.dependant} keyboardType="number-pad" />
                </>
            )}
            <Button icon={patient ? Check : UserPlus} label={patient ? 'Save' : 'Register'} onPress={() => void save([])} busy={busy} />
            <Button quiet label="Back" onPress={() => (patient ? router.replace({ pathname: '/patient', params: { id: patient.id } }) : router.replace('/patients'))} />
        </Screen>
    );
}
