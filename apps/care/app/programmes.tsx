import { lateWords, planRows, stateWords, type PlanRow } from '@bwm/domain/programmes';
import { Button, Card, Chips, Field, Panel, Screen, T, Tiles, useLoad, useSession } from '@bwm/mobile';
import { CalendarClock, CalendarHeart, Phone, TriangleAlert } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Linking, View } from 'react-native';
import { day } from '../patient-words';
import { useStep } from '../step';
import { useRefused, useWork } from '../work';

const box = { gap: 7, borderWidth: 1.5, borderColor: '#dfe3ee', borderRadius: 18, padding: 13 } as const;

function One({ r, calls, busy, onCalled }: { r: PlanRow; calls: Record<string, string>; busy: boolean; onCalled: (result: string, words: string) => void }) {
    const router = useRouter();
    const [open, setOpen] = useState(false);
    const [result, setResult] = useState('');
    const [words, setWords] = useState('');
    return (
        <View style={box}>
            <T look="head">{r.patient}</T>
            <T>{`${r.title}: ${r.step}`}</T>
            <T look="strong">{r.booked ? `Has a visit on ${day(r.booked)}` : r.state === 'late' ? lateWords(r.days) : stateWords[r.state]}</T>
            {r.called && <T look="mute">{`Last call: ${r.called.words}. ${day(r.called.at)}, ${r.called.by}`}</T>}
            {open ? <>
                {r.phone && <Button icon={Phone} label={`Dial ${r.phone}`} onPress={() => void Linking.openURL(`tel:${r.phone}`).catch(() => undefined)} />}
                <Chips name="What came of it?" options={calls} value={result} onChange={setResult} />
                <Field label="More about it, if you want" value={words} onChangeText={setWords} maxLength={200} />
                <Button label="Write it down" busy={busy} onPress={() => onCalled(result, words)} /><Button quiet label="Back" onPress={() => setOpen(false)} />
            </> : <>{r.state === 'late' && !r.booked && <Button icon={Phone} label={`Call ${r.patient}`} onPress={() => setOpen(true)} />}<Button quiet label={`File of ${r.patient}`} onPress={() => router.push({ pathname: '/patient', params: { id: r.patientId } })} /></>}
        </View>
    );
}

/** Who is due and who is late. What was done is written down on the website. */
export default function Programmes() {
    const { place } = useWork();
    const { api } = useSession();
    const { data, setData, message, busy, again } = useLoad((a) => a.programmes(place.id), useRefused());
    const { step, told, working } = useStep();
    const [only, setOnly] = useState<'call' | 'due' | 'all'>('call');
    const b = data?.board;
    const rows = b ? planRows(b.rows, only, '') : [];
    const toCall = b ? planRows(b.rows, 'call', '').length : 0;
    const called = async (id: string, result: string, words: string) => { const r = await step(() => api.calledPlan(place.id, id, result, words.trim()), { kind: 'done', title: 'Written down', text: 'The others see that you called.' }); if (r) setData(r); };
    return (
        <Screen under={place.name} title="Care programmes" message={message ?? told} busy={busy} again={again}>
            {b && <>
                <Panel area="support"><T look="title">{toCall ? `${toCall} to call` : 'Nobody is forgotten'}</T><T>{toCall ? 'They are late and have no visit booked.' : 'Who is late has a visit already.'}</T></Panel>
                <Tiles tiles={[{ area: 'day', icon: CalendarClock, value: String(b.numbers.due), label: 'Due now' }, { area: 'support', icon: TriangleAlert, value: String(b.numbers.late), label: 'Late' }, { area: 'centres', icon: CalendarHeart, value: String(b.numbers.booked), label: 'Have a visit' }, { area: 'money', icon: CalendarHeart, value: String(b.numbers.on), label: 'On a programme' }]} />
                <Card title="Who"><Chips name="Which ones?" options={{ call: 'To call', due: 'Due now', all: 'All' }} value={only} onChange={(v) => setOnly(v as typeof only)} />{rows.slice(0, 60).map((r) => <One key={r.id} r={r} calls={b.calls} busy={working} onCalled={(result, words) => void called(r.id, result, words)} />)}{rows.length === 0 && <T>Nobody here. Good.</T>}</Card>
            </>}
        </Screen>
    );
}
