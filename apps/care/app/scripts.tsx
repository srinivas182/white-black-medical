import { stateWords, type ScriptState } from '@bwm/domain/script';
import { Button, Card, Chips, Panel, Screen, T, Tiles, useLoad } from '@bwm/mobile';
import { CircleQuestionMark, HeartPulse, ReceiptText, ScrollText } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { day } from '../patient-words';
import { useRefused, useWork } from '../work';

export default function Scripts() {
    const { place } = useWork();
    const router = useRouter();
    const { data, message, busy, again } = useLoad((a) => a.scripts(place.id), useRefused());
    const [only, setOnly] = useState<ScriptState | 'all'>('all');
    if (!data) return <Screen under={place.name} title="Prescriptions" message={message} busy={busy} again={again}>{null}</Screen>;
    const { numbers: n, questions } = data;
    const open = (id: string, patient: string) => router.push({ pathname: '/script', params: { id, patient } });
    return (
        <Screen under={place.name} title="Prescriptions" message={message} busy={busy} again={again}>
            <Panel area="money"><T look="title">{questions[0] ? `${questions[0].pharmacist} asks something` : n.open ? `${n.open} not collected yet` : 'Everything is collected'}</T>{data.mayWrite && <Button icon={HeartPulse} label="Choose a patient" onPress={() => router.navigate('/patients')} />}</Panel>
            {questions.map((q) => <Card key={q.id} title={`Prescription ${q.number}`} note={`${q.pharmacist}, ${q.pharmacy}`}><T>{q.words}</T><Button label={`Answer about prescription ${q.number}`} onPress={() => open(q.script, data.scripts.find((s) => s.id === q.script)?.patientId ?? '')} /></Card>)}
            <Tiles tiles={[
                { area: 'centres', icon: ScrollText, value: String(n.month), label: 'Written', note: 'Last 30 days' }, { area: 'day', icon: ReceiptText, value: String(n.open), label: 'Not collected' },
                { area: 'money', icon: HeartPulse, value: n.collected === null ? 'None' : `${n.collected}%`, label: 'Collected', note: 'All or a part' }, { area: 'support', icon: CircleQuestionMark, value: String(n.asks), label: 'Questions' },
            ]} />
            <Chips name="Show" options={{ all: 'All', ...stateWords }} value={only} onChange={(k) => setOnly(k as ScriptState | 'all')} />
            {data.scripts.filter((s) => only === 'all' || s.state === only).slice(0, 50).map((s) => <Card key={s.id} title={s.patient} note={`Number ${s.number}, ${day(s.day)}, ${s.by}`}><T>{s.what}</T><T look="strong">{stateWords[s.state]}</T><Button quiet label={`Open prescription ${s.number}`} onPress={() => open(s.id, s.patientId)} /></Card>)}
        </Screen>
    );
}
