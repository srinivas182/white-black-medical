import { ApiError, type CarePage, type Message, type NewVitals } from '@bwm/api';
import { ink, status } from '@bwm/design';
import { newKey } from '@bwm/domain/bill';
import type { Urgency } from '@bwm/domain/queue';
import { healthQuestions, type Health } from '@bwm/domain/visit';
import { awakeWords, farOutside, measures, newest, numberText, shownValues, trendFrom, trendOf, trends, type MeasureKey, type VitalSet } from '@bwm/domain/vitals';
import { Button, Card, Chips, Field, Panel, Screen, T, Tiles, Trend, useLoad, useSession } from '@bwm/mobile';
import { Activity, Check, HeartPulse, Pencil, Siren, Syringe, Thermometer, TriangleAlert, Wind } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';
import { day } from '../patient-words';
import { UrgentChoice } from '../urgent';
import { useRefused, useWork } from '../work';

const when = (at: string) => `${day(at.slice(0, 10))}, ${at.slice(11)}`;
type Send = (work: () => Promise<CarePage & { words?: string }>, done: Message) => Promise<Record<string, string> | null>;

export default function Care() {
    const { patient = '' } = useLocalSearchParams<{ patient: string }>();
    return <Open key={patient} patient={patient} />;
}

function Sign({ points, words }: { points: number; words: Record<string, string> }) {
    if (points < 1) return null;
    const far = points >= 3;
    return <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6, alignSelf: 'flex-start', backgroundColor: far ? '#fde7ea' : '#fff1cf', borderRadius: 14, paddingHorizontal: 11, paddingVertical: 4 }}><TriangleAlert size={17} color={far ? status.bad : ink.text} /><T look="strong" style={{ flexShrink: 1, color: far ? status.bad : ink.text }}>{words[points]}</T></View>;
}

function Measure({ page, old, send, busy, onBack }: { page: CarePage; old?: VitalSet; send: Send; busy: boolean; onBack: () => void }) {
    const { api } = useSession();
    const { place } = useWork();
    const [typed, setTyped] = useState<NewVitals>(() => ({ key: newKey(), awake: old?.values.awake ?? '', pregnant: old?.values.pregnant ?? '', note: old?.note ?? '', ...Object.fromEntries(measures.map((m) => [m.key, old?.values[m.key] === undefined ? '' : numberText(old.values[m.key]!)])) }));
    const [errors, setErrors] = useState<Record<string, string>>({});
    const set = (change: Partial<NewVitals>) => { setTyped((t) => ({ ...t, sure: false, ...change })); setErrors((e) => Object.fromEntries(Object.entries(e).filter(([k]) => !(k in change)))); };
    const save = async (takenOut = false) => {
        const wrong = await send(() => api.measure(place.id, page.patient.id, { ...typed, taken_out: takenOut }, old?.id), { kind: 'done', title: old ? 'Corrected' : 'Saved', text: old ? 'The old line stays, crossed out.' : 'With your name and the time.' });
        if (wrong) { setErrors(wrong); if ('sure' in wrong) setTyped((t) => ({ ...t, sure: true })); } else onBack();
    };
    return (
        <Card title={old ? 'Correct a measurement' : 'Measure'} note={old ? 'The old line stays, crossed out.' : 'Fill in only what you measured.'}>
            {measures.map((m) => <Field key={m.key} big label={`${m.title} (${m.unit})`} value={typed[m.key]} onChangeText={(v) => set({ [m.key]: v })} error={errors[m.key]} keyboardType={m.decimals ? 'decimal-pad' : 'number-pad'} maxLength={6} autoComplete="off" />)}
            {errors.values && <T look="strong" accessibilityRole="alert" style={{ color: status.bad }}>{errors.values}</T>}
            <Chips name="Awake?" options={awakeWords} value={typed.awake ?? ''} onChange={(k) => set({ awake: typed.awake === k ? '' : k })} />
            {page.patient.asksPregnancy && <Chips name="Pregnant?" options={{ no: 'No', yes: 'Yes' }} value={typed.pregnant ?? ''} onChange={(k) => set({ pregnant: typed.pregnant === k ? '' : k })} />}
            {page.patient.asksPregnancy && page.levels.on && <T look="mute">Without an answer, or with a yes, no warning signs are shown.</T>}
            <Field label="Note" value={typed.note} onChangeText={(v) => set({ note: v })} error={errors.note} maxLength={500} placeholder="For example: after sitting for 5 minutes" autoComplete="off" />
            {old && <Field label="What was wrong?" value={typed.why ?? ''} onChangeText={(v) => set({ why: v })} error={errors.why} maxLength={200} autoComplete="off" />}
            <Button icon={Check} label={typed.sure ? 'Yes, it is right. Save' : old ? 'Save the correction' : 'Save and sign'} busy={busy} onPress={() => void save()} />
            {old && <Button quiet label="It was another patient" busy={busy} onPress={() => void save(true)} />}
            <Button quiet label="Back" onPress={onBack} />
        </Card>
    );
}

function Treat({ page, send, busy, onBack }: { page: CarePage; send: Send; busy: boolean; onBack: () => void }) {
    const { api } = useSession();
    const { place } = useWork();
    const [t, setT] = useState({ key: newKey(), service: '', what: '', name: '', count: '1', batch: '' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const set = (change: Partial<typeof t>) => { setT((o) => ({ ...o, ...change })); setErrors({}); };
    const save = async () => {
        const wrong = await send(() => api.treat(place.id, page.patient.id, { key: t.key, service: t.service, what: t.what, items: t.name ? [{ name: t.name, count: t.count, batch: t.batch }] : [] }), { kind: 'done', title: 'Written down', text: 'With your name and the time.' });
        if (wrong) setErrors(wrong); else onBack();
    };
    return (
        <Card title="Treatment" note="More than one item? Write a second line, or use the website.">
            <Chips name="What was done?" options={Object.fromEntries(page.services.map((s) => [s.id, s.name]))} value={t.service} onChange={(k) => set({ service: t.service === k ? '' : k })} />
            <Field label="More about it" value={t.what} onChangeText={(v) => set({ what: v })} error={errors.what} maxLength={300} autoComplete="off" />
            <Field label="What did you use?" value={t.name} onChangeText={(v) => set({ name: v })} maxLength={80} autoComplete="off" />
            {t.name !== '' && <><Field label="How many?" value={t.count} onChangeText={(v) => set({ count: v })} error={errors['items.0.count']} keyboardType="number-pad" maxLength={3} /><Field label="Batch" value={t.batch} onChangeText={(v) => set({ batch: v })} maxLength={40} autoComplete="off" /></>}
            <Button icon={Check} label="Save and sign" busy={busy} onPress={() => void save()} />
            <Button quiet label="Back" onPress={onBack} />
        </Card>
    );
}

function Open({ patient }: { patient: string }) {
    const { place } = useWork();
    const { api, signOut } = useSession();
    const router = useRouter();
    const refused = useRefused();
    const { data: page, setData, message, busy, again } = useLoad((a) => a.care(place.id, patient), refused);
    const [told, setTold] = useState<Message | null>(null);
    const [working, setWorking] = useState(false);
    const [form, setForm] = useState<'none' | 'measure' | 'treat' | 'urgent' | VitalSet>('none');
    const [urgent, setUrgent] = useState<{ urgency: Urgency; because: string }>({ urgency: 'normal', because: '' });
    const [picked, setPicked] = useState('pressure');
    const send: Send = async (work, done) => {
        setWorking(true); setTold(null);
        try { const now = await work(); setData(now); setTold(now.words ? { ...done, text: now.words } : done); return null; } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else if (!refused(e)) setTold(e.shown);
            return Object.keys(e.fields).length ? e.fields : { other: e.shown.text };
        } finally { setWorking(false); }
    };
    if (!page) return <Screen under={place.name} title="Vitals and treatment" message={message} busy={busy} again={again}>{null}</Screen>;
    const p = page.patient;
    const far = farOutside(page.sets);
    const drawable = Object.entries(trends).filter(([, t]) => trendOf(page.sets, t.keys).labels.length > 1);
    const shown = drawable.find(([k]) => k === picked) ?? drawable[0];
    const trend = shown && trendOf(page.sets, shown[1].keys);
    const tile = (key: MeasureKey) => {
        const found = newest(page.sets, key);
        const sign = found?.set.points[key] ?? 0;
        return { value: found ? (key === 'systolic' ? `${found.value}/${found.set.values.diastolic}` : numberText(found.value)) : 'None yet', note: found ? `${sign ? `${page.levels.words[sign]}. ` : ''}${day(found.set.at.slice(0, 10))}` : 'Not measured' };
    };
    return (
        <Screen under={place.name} title="Vitals and treatment" message={told ?? message} busy={busy} again={again}>
            <Panel>
                <T look="title">{p.name}</T>
                <T style={{ fontSize: 18 }}>{p.age} years old, born {day(p.birthDate)}</T>
                {form === 'none' && <><Button icon={HeartPulse} label="Measure" onPress={() => { setTold(null); setForm('measure'); }} /><Button quiet icon={Syringe} label="Treatment" onPress={() => { setTold(null); setForm('treat'); }} /></>}
            </Panel>
            {p.unchecked && <View style={{ backgroundColor: '#fff1cf', borderRadius: 20, padding: 15 }}><T look="strong">Check who this is.</T><T>Ask for the name and birth date before you go on.</T></View>}
            {page.told && <Card title="Written by the patient" note="Before the visit. Ask again before you rely on it.">{(Object.keys(healthQuestions) as (keyof Health)[]).map((k) => <View key={k} accessible><T look="mute">{healthQuestions[k].title}</T><T look="strong">{page.told![k] || 'Left empty. Please ask.'}</T></View>)}</Card>}
            {form === 'measure' && <Measure page={page} send={send} busy={working} onBack={() => setForm('none')} />}
            {typeof form === 'object' && <Measure key={form.id} page={page} old={form} send={send} busy={working} onBack={() => setForm('none')} />}
            {form === 'treat' && <Treat page={page} send={send} busy={working} onBack={() => setForm('none')} />}
            {page.place && form !== 'urgent' && <Button quiet icon={Siren} label={`How urgent? Number ${page.place.number}`} onPress={() => { setUrgent({ urgency: page.place!.urgency, because: page.place!.because ?? '' }); setForm('urgent'); }} />}
            {form === 'urgent' && <Card><UrgentChoice {...urgent} onChange={(c) => setUrgent((u) => ({ ...u, ...c }))} /><Button icon={Check} label="Change the queue" busy={working} onPress={() => void send(() => api.setUrgentHere(place.id, patient, urgent.urgency, urgent.because), { kind: 'done', title: 'The queue is changed', text: 'Your reason stands next to the name.' }).then((wrong) => { if (!wrong) setForm('none'); })} /><Button quiet label="Back" onPress={() => setForm('none')} /></Card>}
            {far && <View accessibilityRole="alert" style={{ backgroundColor: '#fde7ea', borderRadius: 20, padding: 15, flexDirection: 'row', gap: 11 }}><TriangleAlert size={26} color={status.bad} /><T look="strong" style={{ flex: 1 }}>{far}. {page.levels.words['3']}.</T></View>}
            {page.levels.test && <View style={{ backgroundColor: '#fff1cf', borderRadius: 20, padding: 15 }}><T look="strong">Test levels. No doctor has approved these signs. Use them only with made-up patients.</T></View>}
            <View style={{ backgroundColor: '#e8ecff', borderRadius: 20, padding: 15 }}><T>{!page.levels.on ? 'No warning signs. A doctor has not approved the levels yet. Judge each value yourself.' : p.age < page.levels.fromAge ? `No warning signs for children. The levels start at ${page.levels.fromAge} years.` : 'Signs are a help, not a diagnosis. No sign does not mean that all is well.'}</T></View>
            <Tiles tiles={[
                { area: 'store', icon: HeartPulse, label: 'Blood pressure', ...tile('systolic') }, { area: 'support', icon: Activity, label: 'Pulse', ...tile('pulse') },
                { area: 'day', icon: Thermometer, label: 'Temperature', ...tile('temperature') }, { area: 'setup', icon: Wind, label: 'Oxygen', ...tile('oxygen') },
            ]} />
            {shown && trend && (
                <Card title="Over time" note={`${shown[1].unit}. The scale does not start at 0.`}>
                    <Chips name="What to draw" options={Object.fromEntries(drawable.map(([k, t]) => [k, t.title]))} value={shown[0]} onChange={setPicked} />
                    <Trend key={shown[0] + trend.labels.length} labels={trend.labels} lines={trend.lines} names={shown[1].keys.length > 1 ? ['Upper', 'Lower'] : [shown[1].title]} from={trendFrom(trend.lines)} format={numberText} />
                </Card>
            )}
            <Card title="Measurements" note="Nothing is deleted. A mistake is crossed out.">
                {page.sets.length === 0 && <T>None yet.</T>}
                {page.sets.slice(0, 5).map((s) => (
                    <View key={s.id} style={{ gap: 7, borderRadius: 20, borderWidth: 1.5, borderColor: ink.line, padding: 13, backgroundColor: s.old || s.gone ? '#f1f4fa' : '#fff' }}>
                        <T look="head">{when(s.at)}</T>
                        <T look="mute">{s.by}{s.old ? '. Corrected, see the newer line' : s.gone ? '. Taken out' : ''}</T>
                        {shownValues(s.values, s.points).map((v) => <View key={v.key} accessible style={{ gap: 4 }}><View style={{ flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'space-between', columnGap: 12 }}><T look="mute">{v.title}</T><T look="strong" style={s.old ? { textDecorationLine: 'line-through' } : undefined}>{v.text}</T></View><Sign points={v.points} words={page.levels.words} /></View>)}
                        {s.note && <T>{s.note}</T>}
                        {s.why && <T look="strong">{s.gone ? 'Taken out' : 'Corrected'}: {s.why}</T>}
                        {!s.old && !s.gone && form === 'none' && <Button quiet icon={Pencil} label={`Correct ${when(s.at)}`} onPress={() => { setTold(null); setForm(s); }} />}
                    </View>
                ))}
            </Card>
            <Card title="Treatment">
                {page.treatments.length === 0 && <T>Nothing written down yet.</T>}
                {page.treatments.slice(0, 10).map((t) => <View key={t.id} accessible style={{ gap: 2, borderBottomWidth: 1, borderColor: ink.line, paddingBottom: 9 }}><T look="head" style={t.undone ? { textDecorationLine: 'line-through' } : undefined}>{t.what}</T><T look="mute">{when(t.at)}, {t.by}</T>{t.items.map((x, i) => <T key={i}>{x.count} × {x.name}{x.batch ? `, batch ${x.batch}` : ''}</T>)}{t.undone && <T look="strong">Taken back: {t.undone}</T>}</View>)}
            </Card>
            <Button quiet label="File of the patient" onPress={() => router.replace({ pathname: '/patient', params: { id: patient } })} />
        </Screen>
    );
}
