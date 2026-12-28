import { callNow } from '@bwm/domain/place';
import { harms, incidentKinds, type HarmKey, type IncidentKind } from '@bwm/domain/safety';
import { status } from '@bwm/design';
import { Button, Card, Chips, Field, Panel, Screen, T, useSession } from '@bwm/mobile';
import { Send, ShieldAlert } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { useStep } from '../step';
import { useWork } from '../work';

const today = () => new Date(Date.now() + 2 * 36e5).toISOString().slice(0, 10);

export default function Report() {
    const { place } = useWork();
    const { api } = useSession();
    const router = useRouter();
    const { told, working, errors, step, fixed } = useStep();
    const [t, setT] = useState({ kind: '' as IncidentKind | '', harm: '' as HarmKey | '', words: '', place: '' });
    const [named, setNamed] = useState('yes');
    const [sent, setSent] = useState<number | null>(null);
    const wrong = (text?: string) => !!text && <T look="strong" accessibilityRole="alert" style={{ color: status.bad }}>{text}</T>;
    if (sent !== null) return <Screen under={place.name} title="Report something"><Panel><T look="title">Thank you for telling us</T><T>{`It has number ${sent}.${named === 'no' ? ' Your name is not kept.' : ' You see under Safety what happens with it.'}`}</T><Button icon={ShieldAlert} label="Back to Safety" onPress={() => router.replace('/safety')} /></Panel></Screen>;
    return (
        <Screen under={place.name} title="Report something" message={told}>
            <Card title="First help the person"><T>This page can wait. For an emergency call {callNow()}.</T></Card>
            <Chips name="What was it about?" options={Object.fromEntries(incidentKinds.map((k) => [k.key, k.title]))} value={t.kind} onChange={(k) => { setT({ ...t, kind: k as IncidentKind }); fixed('kind'); }} />{wrong(errors.kind)}
            <Chips name="How bad was it?" options={Object.fromEntries(harms.map((h) => [h.key, h.title]))} value={t.harm} onChange={(k) => { setT({ ...t, harm: k as HarmKey }); fixed('harm'); }} />{wrong(errors.harm)}
            <Field label="What happened today?" multiline value={t.words} onChangeText={(words) => { setT({ ...t, words }); fixed('words'); }} error={errors.words} maxLength={2000} placeholder="What you saw, not who is to blame" autoComplete="off" />
            <Field label="Where" value={t.place} onChangeText={(p) => setT({ ...t, place: p })} error={errors.place} maxLength={120} autoComplete="off" />
            <Chips name="With your name?" options={{ yes: 'Yes', no: 'Without my name' }} value={named} onChange={setNamed} />
            {named === 'no' && <T look="mute">We keep it nowhere. Nobody can ask you back. Your words can still tell who you are.</T>}
            <Button icon={Send} label="Send the report" busy={working} onPress={() => void step(() => api.reportIncident(place.id, { ...t, day: today(), patient: null, named: named === 'yes' })).then((r) => r && setSent(r.number))} />
            <T look="mute">For another day, or about one patient, use the website.</T>
        </Screen>
    );
}
