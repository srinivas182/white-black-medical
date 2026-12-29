import { callClock, callSays, isLate, lineSays, urgencies, type CallRow, type CallRuleView, type CallStep, type Doctor, type Urgency } from '@bwm/domain/ward-round';
import { newKey } from '@bwm/domain/bill';
import { Button, Card, Chips, Field, T, useSession } from '@bwm/mobile';
import { Check, Phone, PhoneCall } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Linking, View } from 'react-native';
import { box } from './follow';
import { day } from './patient-words';
import { useStep } from './step';
import { useWork } from './work';

export const at = (iso: string) => `${day(iso.slice(0, 10))}, ${iso.slice(11)}`;
export const NotTheAlarm = () => <View style={{ backgroundColor: '#fde7ea', borderRadius: 20, padding: 14 }}><T look="strong">Somebody is in danger now?</T><T>Use the emergency call of your hospital. This page is not it.</T></View>;
const names = (doctors: Doctor[], not?: string) => Object.fromEntries(doctors.filter((d) => d.id !== not).map((d) => [d.id, `${d.name}${d.here ? ', on this ward now' : ''}`]));

/** One call. The same steps and words as on the website. */
export function CallItem({ c, doctors, rule, doctor, name = true, onDone }: { c: CallRow; doctors: Doctor[]; rule?: CallRuleView | null; /** Goes on rounds. */ doctor: boolean; /** Off on the page of this patient. */ name?: boolean; onDone: () => void }) {
    const { place } = useWork();
    const { api } = useSession();
    const router = useRouter();
    const { step, told, working, errors, fixed } = useStep();
    const [does, setDoes] = useState<'' | 'said' | 'pass' | 'off'>('');
    const [words, setWords] = useState('');
    const [to, setTo] = useState('');
    const [all, setAll] = useState(false);
    const late = isLate(c);
    const send = async (s: CallStep) => { if (await step(() => api.callStep(place.id, c.id, s, { ...(words.trim() && { words: words.trim() }), ...(s === 'pass' && to && { to }) }))) { setDoes(''); setWords(''); onDone(); } };
    const label = { said: 'What has the ward to do?', pass: 'Words for your colleague, if you want', off: 'Why does nobody have to come?' };
    return (
        <View style={{ ...box, ...(late && { borderColor: '#c81c37', backgroundColor: '#fff5f6' }) }}>
            {name && <T look="head">{c.name}</T>}
            <T look="strong">{`${callSays(c).words}. ${callClock(c)}`}</T>
            <T look="mute">{[name && c.place, urgencies[c.urgency].title, `${c.by}, ${at(c.at)}`].filter(Boolean).join('. ')}</T>
            <T>{`What happened: ${c.what}`}</T>{c.now && <T>{`Now: ${c.now}`}</T>}<T>{`Needed: ${c.ask}`}</T>
            {late && <View accessibilityRole="alert" style={{ gap: 7 }}><T look="strong">{rule ? `Call by phone now. Next is ${rule.name}.` : 'Call by phone now. Ask who is next.'}</T>{rule && <Button quiet icon={Phone} label={`Dial ${rule.phone}`} onPress={() => void Linking.openURL(`tel:${rule.phone}`).catch(() => undefined)} />}</View>}
            {told && told.kind !== 'done' && <T look="strong" accessibilityRole="alert">{Object.values(errors)[0] ?? told.text}</T>}
            {(c.state === 'open' || c.state === 'coming') && (does ? <>
                {does === 'pass' && <Chips name="Who takes it?" options={names(doctors, c.doctor.id)} value={to} onChange={(v) => { setTo(v); fixed('to'); }} />}
                <Field label={label[does]} value={words} onChangeText={(v) => { setWords(v); fixed('words'); }} maxLength={500} multiline />
                <Button label={does === 'said' ? 'Send the answer' : does === 'pass' ? 'Give it to this doctor' : 'Nobody has to come'} busy={working} onPress={() => void send(does)} /><Button quiet label="Back" onPress={() => setDoes('')} />
            </> : <>
                {doctor && !(c.state === 'coming' && c.mine) && <Button icon={Check} label="I come" about={c.name} busy={working} onPress={() => void send('coming')} />}
                <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>{doctor && <Button quiet label="Answer" about={c.name} onPress={() => setDoes('said')} />}{doctor && <Button quiet label="Give to a colleague" about={c.name} onPress={() => setDoes('pass')} />}{!(doctor && c.mine && c.state === 'open') && <><Button quiet label="The doctor was here" about={c.name} busy={working} onPress={() => void send('here')} /><Button quiet label="Not needed any more" about={c.name} onPress={() => setDoes('off')} /></>}</View>
            </>)}
            {all ? c.lines.map((l, i) => <View key={i}><T>{lineSays(l)}</T><T look="mute">{at(l.at)}</T></View>) : <Button quiet label={`Every step (${c.lines.length})`} about={c.name} onPress={() => setAll(true)} />}
            {name && <Button quiet label="Open the patient" about={c.name} onPress={() => router.push({ pathname: '/ward-stay', params: { stay: c.stay } })} />}
        </View>
    );
}

export function CallForm({ stay, doctors, onDone, onBack, start }: { stay: string; doctors: Doctor[]; onDone: () => void; onBack: () => void; /** Filled in from a score. Somebody reads it. */ start?: { what: string; now: string; urgency: string } }) {
    const { place } = useWork();
    const { api } = useSession();
    const { step, told, working, errors, fixed } = useStep();
    const [f, setF] = useState({ key: newKey(), doctor: '', urgency: start?.urgency ?? '', what: start?.what ?? '', now: start?.now ?? '', ask: '' });
    const set = (k: keyof typeof f) => (v: string) => { setF((x) => ({ ...x, [k]: v })); fixed(k); };
    return (
        <Card title="Call a doctor"><View style={{ gap: 14 }}>
            <NotTheAlarm />
            {start && <T><T look="strong">Filled in from what was measured. </T>Read it, and add what you see.</T>}
            <Chips name="How soon?" options={Object.fromEntries((Object.keys(urgencies) as Urgency[]).map((k) => [k, `${urgencies[k].title}: ${urgencies[k].words}`]))} value={f.urgency} onChange={set('urgency')} error={errors.urgency} />
            <Chips name="Which doctor?" options={names(doctors)} value={f.doctor} onChange={set('doctor')} error={errors.doctor} />
            <Field label="What happened, and since when?" value={f.what} onChangeText={set('what')} maxLength={500} multiline error={errors.what} />
            <Field label="How is the patient now? Can stay empty" value={f.now} onChangeText={set('now')} maxLength={500} multiline error={errors.now} />
            <Field label="What do you need?" value={f.ask} onChangeText={set('ask')} maxLength={300} multiline error={errors.ask} />
            {told && told.kind !== 'done' && Object.keys(errors).length === 0 && <T look="strong" accessibilityRole="alert">{told.text}</T>}
            <Button icon={PhoneCall} label="Call now" busy={working} onPress={() => void step(() => api.callDoctor(place.id, stay, f)).then((ok) => { if (ok) onDone(); })} />
            <Button quiet label="Back" onPress={onBack} />
        </View></Card>
    );
}
