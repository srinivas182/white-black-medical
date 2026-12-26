import { ways } from '@bwm/domain/lab-results';
import { labRules, plainSample, shownSample, tubes, type SampleRow } from '@bwm/domain/lab';
import { Button, Card, Choice, Chips, Field, Panel, Screen, T, useLoad, useSession } from '@bwm/mobile';
import { Check, TestTubes, UserCheck } from '@bwm/mobile/icons';
import { Scan } from '@bwm/mobile/scan';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';
import { useStep } from '../step';
import { useRefused, useWork } from '../work';

const box = { gap: 9, borderWidth: 1.5, borderColor: '#dfe3ee', borderRadius: 18, padding: 13 } as const;
const what = (s: SampleRow) => `${tubes[s.tube]}: ${s.tests.join(', ')}`;

function Tube({ s, code, busy, error, onTake }: { s: SampleRow; code: string; busy: boolean; error?: string; onTake: (code: string, sticker: boolean) => void }) {
    // Outside there is no printer, so the sticker of the laboratory comes first.
    const [kind, setKind] = useState<'sticker' | 'label'>('sticker');
    const [typed, setTyped] = useState('');
    const send = (c: string) => onTake(plainSample(c), kind === 'sticker');
    return (
        <View style={box}>
            <T look="head">{tubes[s.tube]}</T><T>{s.tests.join(', ')}</T>
            <Chips name="What is on the tube?" options={{ sticker: 'Sticker of the laboratory', label: 'Our label' }} value={kind} onChange={(k) => { setKind(k); setTyped(''); }} />
            <T>{kind === 'sticker' ? 'Write name and birth date on the tube with a pen too.' : `The label must say ${shownSample(code)}.`}</T>
            <Scan label={kind === 'sticker' ? 'Number on the sticker' : 'Label, or its last 4 signs'} value={typed} error={error} onChange={setTyped} onCode={(c) => { setTyped(c); send(c); }} />
            <Button icon={Check} label="It is taken" about={what(s)} busy={busy} onPress={() => send(typed)} />
        </View>
    );
}

/** First the person, then the tube. The birth date is not on this screen before the patient has said it. */
export default function Take() {
    const { patient = '' } = useLocalSearchParams<{ patient: string }>();
    const { place } = useWork();
    const { api } = useSession();
    const router = useRouter();
    const { data, setData, message, busy, again } = useLoad((a) => a.labTake(place.id, patient), useRefused());
    const { step, told, working, errors, fixed } = useStep();
    const [name, setName] = useState(false);
    const [way, setWay] = useState('');
    const [[d, m, y], setBorn] = useState<string[]>(['', '', '']);
    const [no, setNo] = useState(false);
    const [noWay, setNoWay] = useState(false);
    const [at, setAt] = useState('');
    const p = data?.page;
    const open = p?.samples.flatMap((s) => { const l = p.open.find((o) => o.id === s.id); return l ? [{ s, code: l.code }] : []; }) ?? [];
    const waiting = p?.samples.filter((s) => s.state !== 'taken' && !open.some((o) => o.s.id === s.id)) ?? [];
    const done = p?.samples.filter((s) => s.state === 'taken') ?? [];
    const born = d && m && y!.length === 4 ? `${y}-${m.padStart(2, '0')}-${d.padStart(2, '0')}` : '';
    const type = (i: number) => (v: string) => { setBorn((b) => b.map((x, n) => (n === i ? v.replace(/\D/g, '') : x))); fixed('born'); setNo(false); };
    const check = async () => { const r = await step(() => api.labCheck(place.id, patient, { born, name, way, samples: waiting.map((s) => s.id) })); if (r) { setData({ page: r.page }); setNo(!r.fits); } };
    const take = async (s: SampleRow, code: string, sticker: boolean) => { setAt(s.id); const r = await step(() => api.labTaken(place.id, s.id, code, sticker), { kind: 'done', title: 'Taken', text: 'This number belongs to this patient now.' }); if (r) setData(r); };
    return (
        <Screen under={place.name} title="Take samples" message={message ?? (no ? { kind: 'stopped', title: 'This is not the birth date in the file', text: 'Take nothing. Ask again, or look at the ID.' } : told)} busy={busy} again={again}>
            {p && <>
                <Panel area="day"><T look="title">{p.patient.name}</T><T>{`File ${p.patient.file}. ${open.length || waiting.length ? `${open.length || waiting.length} ${(open.length || waiting.length) === 1 ? 'tube' : 'tubes'} to take.` : 'Everything is taken.'}`}</T></Panel>
                {open.length === 0 && waiting.length > 0 && <Card title="Who is this?" note="Ask it openly. Do not say the name first.">
                    <T look="head">“What is your full name, and when were you born?”</T>
                    <Choice icon={UserCheck} area="money" on={name} title={`The patient said: ${p.patient.name}`} onPress={() => { setName(!name); fixed('name'); }} />
                    {errors.name && <T look="strong" accessibilityRole="alert">{errors.name}</T>}
                    <T look="strong">Birth date that the patient says</T>
                    <View style={{ flexDirection: 'row', gap: 10 }}><View style={{ flex: 1 }}><Field label="Day" value={d} onChangeText={type(0)} keyboardType="number-pad" maxLength={2} /></View><View style={{ flex: 1 }}><Field label="Month" value={m} onChangeText={type(1)} keyboardType="number-pad" maxLength={2} /></View><View style={{ flex: 1.4 }}><Field label="Year" value={y} onChangeText={type(2)} keyboardType="number-pad" maxLength={4} /></View></View>
                    {errors.born && <T look="strong" accessibilityRole="alert">{errors.born}</T>}
                    <Chips name="How do you know who it is?" options={ways} value={way} error={errors.way} onChange={(k) => { setWay(k); fixed('way'); }} />
                    {waiting.map((s) => <T key={s.id}>{what(s)}</T>)}
                    <Button icon={UserCheck} label="Check" busy={working} onPress={() => { if (way) void check(); else setNoWay(true); }} />
                    {noWay && !way && <T look="strong" accessibilityRole="alert">Choose how you know who it is.</T>}
                </Card>}
                {open.length > 0 && <Card title="Fill, label, read" note={`Stay with the patient. This counts until ${p.open[0]!.until.slice(11)}`}>{open.map(({ s, code }) => <Tube key={s.id} s={s} code={code} busy={working} error={at === s.id ? errors.code : undefined} onTake={(c, k) => void take(s, c, k)} />)}</Card>}
                {done.length > 0 && <Card title="Taken">{done.map((s) => <View key={s.id} style={{ flexDirection: 'row', gap: 10 }}><TestTubes size={22} /><T style={{ flex: 1 }}>{`${what(s)}. ${shownSample(s.code, s.sticker)}`}</T></View>)}</Card>}
                {!open.length && !waiting.length && <Button label="Next patient" onPress={() => router.navigate('/samples')} />}
                <T look="mute">{`A check counts for ${labRules.labelMinutes} minutes, and only for one patient at a time. This needs internet.`}</T>
            </>}
        </Screen>
    );
}
