import { stateWords, type ScriptState } from '@bwm/domain/script';
import { ApiError } from '@bwm/api';
import { Button, Card, Chips, Field, Panel, Screen, T, Tiles, useLoad, useSession } from '@bwm/mobile';
import { CircleQuestionMark, HeartPulse, ReceiptText, ScrollText } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { day } from '../patient-words';
import { useRefused, useWork } from '../work';

/** Patients who ask for the next one. A yes is only a new signed prescription. */
function Asks({ onWrite }: { onWrite: (patient: string, ask: string) => void }) {
    const { place } = useWork();
    const { api } = useSession();
    const { data, again } = useLoad((a) => a.repeats(place.id).catch((e: unknown) => { if (e instanceof ApiError && !e.signedOut) return null; throw e; }), useRefused());
    const [open, setOpen] = useState<{ id: string; to: 'no' | 'come' } | null>(null);
    const [words, setWords] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const send = async () => { if (!open) return; setBusy(true); try { await api.answerRepeat(place.id, open.id, open.to, words); setOpen(null); setWords(''); await again(); } catch (e) { if (!(e instanceof ApiError)) throw e; setError(e.fields.words ?? e.shown.text); } finally { setBusy(false); } };
    // Not every centre has it.
    return data?.asks.map((a) => (
        <Card key={a.id} title={`${a.patient} asks for a new one`} note={a.late ? 'Waits too long' : `Answer until ${day(a.until.slice(0, 10))}`}>
            <T look="strong">{a.names.join(', ')}</T><T>{a.words ? `Something has changed: “${a.words}”` : 'Nothing has changed, says the patient.'}</T>
            {open?.id === a.id ? <><Field label={open.to === 'no' ? 'Why not? The patient reads this' : 'Why, and when? The patient reads this'} value={words} onChangeText={(v) => { setWords(v); setError(''); }} error={error} maxLength={300} /><Button label={open.to === 'no' ? 'Say no' : 'Ask to come first'} busy={busy} onPress={() => void send()} /><Button quiet label="Back" onPress={() => setOpen(null)} /></>
                : <>{data.mayWrite && <Button icon={ScrollText} label={`Yes, write it for ${a.patient}`} onPress={() => onWrite(a.patientId, a.id)} />}<Button quiet label={`${a.patient} should come first`} onPress={() => { setWords(''); setOpen({ id: a.id, to: 'come' }); }} />{data.mayWrite && <Button quiet label={`No to ${a.patient}`} onPress={() => { setWords(''); setOpen({ id: a.id, to: 'no' }); }} />}</>}
        </Card>
    )) ?? null;
}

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
            <Asks onWrite={(patient, ask) => router.push({ pathname: '/script', params: { patient, ask } })} />
            <Tiles tiles={[
                { area: 'centres', icon: ScrollText, value: String(n.month), label: 'Written', note: 'Last 30 days' }, { area: 'day', icon: ReceiptText, value: String(n.open), label: 'Not collected' },
                { area: 'money', icon: HeartPulse, value: n.collected === null ? 'None' : `${n.collected}%`, label: 'Collected', note: 'All or a part' }, { area: 'support', icon: CircleQuestionMark, value: String(n.asks), label: 'Questions' },
            ]} />
            <Chips name="Show" options={{ all: 'All', ...stateWords }} value={only} onChange={(k) => setOnly(k as ScriptState | 'all')} />
            {data.scripts.filter((s) => only === 'all' || s.state === only).slice(0, 50).map((s) => <Card key={s.id} title={s.patient} note={`Number ${s.number}, ${day(s.day)}, ${s.by}`}><T>{s.what}</T><T look="strong">{stateWords[s.state]}</T><Button quiet label={`Open prescription ${s.number}`} onPress={() => open(s.id, s.patientId)} /></Card>)}
        </Screen>
    );
}
