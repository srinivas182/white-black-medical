import { ApiError, type Message } from '@bwm/api';
import { ink } from '@bwm/design';
import { byMonth, entryKinds, setsOf, type EntryKind } from '@bwm/domain/passport';
import { notShared, shareRules, type KnownBy, type ShareReason } from '@bwm/domain/share';
import { numberText, trendFrom, trendOf, trends } from '@bwm/domain/vitals';
import { Button, Card, Chips, Field, Panel, Screen, StoryLine, T, Trend, useLoad, useSession } from '@bwm/mobile';
import { DoorOpen, Send } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';
import { day } from '../patient-words';
import { useRefused, useWork } from '../work';

export default function Passport() {
    const { patient = '' } = useLocalSearchParams<{ patient: string }>();
    return <Open key={patient} patient={patient} />;
}

const waits = { asked: 'You asked today. The patient has not answered yet.', ready: 'The patient said yes and has a code. Ask for it.', refused: 'The patient said no. That is fine, and it changes nothing in your care.' };

function Open({ patient }: { patient: string }) {
    const { place } = useWork();
    const { api, signOut } = useSession();
    const router = useRouter();
    const { data, message, busy, again } = useLoad((a) => a.sharedPassport(place.id, patient), useRefused());
    const [f, setF] = useState<{ code: string; known: KnownBy | ''; reason: ShareReason | '' }>({ code: '', known: '', reason: '' });
    const [wrong, setWrong] = useState<Record<string, string>>({});
    const [told, setTold] = useState<Message | null>(null);
    const [working, setWorking] = useState(false);
    const [only, setOnly] = useState<EntryKind | 'all'>('all');
    const [picked, setPicked] = useState('pressure');
    const step = async (work: () => Promise<unknown>, done: Message) => {
        setWorking(true); setTold(null); setWrong({});
        try { await work(); await again(); setTold(done); } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else if (Object.keys(e.fields).length) setWrong(e.fields); else setTold(e.shown);
        } finally { setWorking(false); }
    };
    const back = <Button quiet label="Back to the file" onPress={() => router.navigate({ pathname: '/patient', params: { id: patient } })} />;
    if (!data) return <Screen under={place.name} title="Health passport" message={message} busy={busy} again={again}>{!busy && back}</Screen>;
    const s = data.share;
    if (!s) return (
        <Screen under={data.patient.name} title="Health passport" message={told ?? message} busy={busy} again={again}>
            <Card title="The patient has a code" note="In the app: Passport, Share. 8 numbers.">
                <Field big label="Code of the patient" keyboardType="number-pad" maxLength={11} value={f.code} onChangeText={(code) => { setF((o) => ({ ...o, code })); setWrong({}); }} error={wrong.code} />
                <Chips name="How do you know that it is this person?" options={shareRules.known} value={f.known} onChange={(known) => { setF((o) => ({ ...o, known: known as KnownBy })); setWrong({}); }} />
                {!!wrong.known && <T look="strong" accessibilityRole="alert" style={{ color: '#c81c37' }}>{wrong.known}</T>}
                <Button icon={DoorOpen} label="Open the passport" busy={working} onPress={() => void step(() => api.openPassport(place.id, patient, f.code, f.known), { kind: 'done', title: 'The passport is open', text: 'The patient sees your name.' })} />
            </Card>
            <Card title="Ask the patient" note="The question goes to the phone. The patient chooses.">
                {!data.mayAsk ? <T>This patient has not connected your centre in the app. Ask in person for a code.</T> : data.asked ? <T>{waits[data.asked]}</T> : <><Chips name="Why do you ask?" options={shareRules.reasons} value={f.reason} onChange={(reason) => { setF((o) => ({ ...o, reason: reason as ShareReason })); setWrong({}); }} />{!!wrong.reason && <T look="strong" accessibilityRole="alert" style={{ color: '#c81c37' }}>{wrong.reason}</T>}<Button quiet icon={Send} label="Ask" busy={working} onPress={() => void step(() => api.askPassport(place.id, patient, f.reason as ShareReason), { kind: 'done', title: 'The patient is asked', text: 'After a yes, the patient tells you a code of 8 numbers.' })} /></>}
            </Card>
            {back}
        </Screen>
    );
    const missing = notShared(s.shows);
    const sets = setsOf(s.entries);
    const drawable = Object.entries(trends).filter(([, t]) => trendOf(sets, t.keys).labels.length > 1);
    const shown = drawable.find(([k]) => k === picked) ?? drawable[0];
    const trend = shown && trendOf(sets, shown[1].keys);
    const kinds = (Object.keys(entryKinds) as EntryKind[]).filter((k) => s.entries.some((e) => e.kind === k));
    return (
        <Screen under={place.name} title="Health passport" message={told ?? message} busy={busy} again={again}>
            <Panel><T look="title">{data.patient.name}</T><T>Born {day(data.patient.birthDate)}. Open until {s.until}. The patient sees your name.</T></Panel>
            <View style={{ backgroundColor: '#fff1cf', borderRadius: 20, padding: 14 }}><T look="strong">This may not be all. Ask the patient too.</T><T>{missing.length > 0 ? `Not shared: ${missing.join(', ')}. ` : ''}Nothing is copied into your file: write down what counts for your care.</T></View>
            {s.shows.includes('basics') && <>
                <Card title="Allergies" note="In the words of the patient">{s.allergies.length === 0 ? <T>Nothing written down. That does not mean that there are none.</T> : s.allergies.map((a) => <View key={a.id} style={{ borderRadius: 18, backgroundColor: '#fde7ea', padding: 13 }}><T look="head">{a.name}</T>{!!a.what && <T>{a.what}</T>}</View>)}</Card>
                <Card title="Medicines" note="In the words of the patient, not checked">{s.medicines.length === 0 ? <T>Nothing written down.</T> : s.medicines.map((m) => <View key={m.id} style={{ borderRadius: 18, borderWidth: 1.5, borderColor: ink.line, backgroundColor: m.ended ? '#f1f4fa' : '#fff', padding: 13 }}><T look="head">{m.name}</T><T>{[m.how, m.since && `since ${day(m.since)}`, m.from && `from ${m.from}`].filter(Boolean).join(', ')}</T>{m.ended && <T look="mute">Stopped on {day(m.ended)}</T>}</View>)}</Card>
            </>}
            {shown && trend && <Card title="Over time" note={`${shown[1].unit}, from all centres. Machines and methods differ.`}><Chips name="What to draw" options={Object.fromEntries(drawable.map(([k, t]) => [k, t.title]))} value={shown[0]} onChange={setPicked} /><Trend key={shown[0] + trend.labels.length} labels={trend.labels} lines={trend.lines} names={shown[1].keys.length > 1 ? ['Upper', 'Lower'] : [shown[1].title]} from={trendFrom(trend.lines)} format={numberText} /></Card>}
            <T look="head" style={{ fontSize: 21 }}>The story</T>
            {s.entries.length === 0 && <T>Nothing here.</T>}
            {kinds.length > 1 && <Chips name="Show" options={{ all: 'All', ...Object.fromEntries(kinds.map((k) => [k, entryKinds[k]])) }} value={only} onChange={(k) => setOnly(k as EntryKind | 'all')} />}
            {byMonth(s.entries.filter((e) => only === 'all' || e.kind === only)).map((m) => <View key={m.month} style={{ gap: 10 }}><T look="strong">{m.month}</T>{m.entries.map((e) => <StoryLine key={e.id} e={e} mine={false} paper={() => api.sharedPaper(place.id, patient, e.id)} />)}</View>)}
            {back}
        </Screen>
    );
}
