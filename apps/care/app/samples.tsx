import { newKey } from '@bwm/domain/bill';
import { keeps, loads, needs, sampleSays, shownSample, toTake, type Load } from '@bwm/domain/lab';
import { Button, Card, Chips, Field, Panel, Screen, T, Tiles, useLoad, useSession } from '@bwm/mobile';
import { CircleAlert, Clock, Syringe, Truck } from '@bwm/mobile/icons';
import { useFocusEffect, useRouter } from 'expo-router';
import { useCallback, useState } from 'react';
import { View } from 'react-native';
import { useStep } from '../step';
import { useRefused, useWork } from '../work';

const box = { gap: 9, borderWidth: 1.5, borderColor: '#dfe3ee', borderRadius: 18, padding: 13 } as const;
const inHours = (n: number): string => { const d = new Date(Date.now() + n * 3_600_000); const two = (x: number) => String(x).padStart(2, '0'); return `${d.getFullYear()}-${two(d.getMonth() + 1)}-${two(d.getDate())} ${two(d.getHours())}:${two(d.getMinutes())}`; };

/** The bag goes now. The code is written on it by hand, because a phone has no printer. */
function Pack({ l, busy, onPack }: { l: Load; busy: boolean; onPack: (carrier: string, expected: string, key: string) => void }) {
    const [open, setOpen] = useState(false);
    const [carrier, setCarrier] = useState('');
    const [hours, setHours] = useState('2');
    const [key] = useState(newKey);
    return (
        <View style={box}>
            <T look="head">{l.lab}</T><T>{`${l.rows.length} ${l.rows.length === 1 ? 'tube' : 'tubes'}, ${keeps[l.keep].toLowerCase()}`}</T>
            {open ? <><Field label="Who takes it along?" value={carrier} onChangeText={setCarrier} maxLength={80} /><Chips name="There at the latest in" options={{ 1: '1 hour', 2: '2 hours', 4: '4 hours', 8: '8 hours' }} value={hours} onChange={(h) => setHours(String(h))} /><Button label="It goes now" busy={busy} onPress={() => onPack(carrier, inHours(Number(hours)), key)} /><Button quiet label="Back" onPress={() => setOpen(false)} /></> : <Button icon={Truck} label="Pack a bag" about={`for ${l.lab}, ${keeps[l.keep].toLowerCase()}`} onPress={() => setOpen(true)} />}
        </View>
    );
}

/** For whoever takes samples: who is next, what goes along, and what went wrong. */
export default function Samples() {
    const { place } = useWork();
    const { api } = useSession();
    const router = useRouter();
    const { data, setData, message, busy, again } = useLoad((a) => a.labBoard(place.id), useRefused());
    const { step, told, working, errors } = useStep();
    const [code, setCode] = useState('');
    // Back from a patient: the list has changed.
    useFocusEffect(useCallback(() => { void again(); }, []));
    const b = data?.board;
    const next = b ? toTake(b.rows) : [];
    const bad = b ? b.rows.filter(needs) : [];
    const bags = b ? loads(b.rows.filter((r) => !r.own)) : [];
    const pack = async (l: Load, carrier: string, expected: string, key: string) => { const r = await step(() => api.labPack(place.id, { key, samples: l.rows.map((s) => s.id), carrier: carrier.trim(), expected }), { kind: 'done', title: 'The bag is on its way', text: 'Everybody at your centre sees it.' }); if (r) { setData({ board: r.board }); setCode(r.code); } };
    return (
        <Screen under={place.name} title="Samples" message={message ?? told} busy={busy} again={again}>
            {b && <>
                <Panel area="setup"><T look="title">{next.length ? `${next.length} ${next.length === 1 ? 'patient' : 'patients'} to see` : 'Nobody waits'}</T><T>{bad.length ? `${bad.length} ${bad.length === 1 ? 'sample needs' : 'samples need'} somebody.` : 'No sample is late or lost.'}</T></Panel>
                {code !== '' && <Card title="Write this on the bag" note="The laboratory opens it with this code"><T look="title" selectable>{shownSample(code)}</T><Button quiet label="I have written it down" onPress={() => setCode('')} /></Card>}
                <Tiles tiles={[{ area: 'day', icon: Syringe, value: String(b.numbers.wait), label: 'To take' }, { area: 'setup', icon: Truck, value: String(b.numbers.moving), label: 'On the way' }, { area: 'support', icon: Clock, value: String(b.numbers.late), label: 'Late' }, { area: 'store', icon: CircleAlert, value: String(b.numbers.problems), label: 'Refused or lost' }]} />
                <Card title="To take" note="Urgent first, then who waits longest">{next.length ? next.slice(0, 40).map((t) => <View key={t.patientId} style={box}><T look="head">{t.patient}</T><T>{`${t.urgent ? 'Urgent. ' : ''}${t.tubes} ${t.tubes === 1 ? 'tube' : 'tubes'}, file ${t.file}`}</T>{b.may.take && <Button icon={Syringe} label="Take" about={`samples of ${t.patient}`} onPress={() => router.push({ pathname: '/take', params: { patient: t.patientId } })} />}</View>) : <T>Nobody has to give a sample.</T>}</Card>
                {b.may.take && bags.length > 0 && <Card title="Ready to go">{errors.carrier && <T look="strong" accessibilityRole="alert">{errors.carrier}</T>}{errors.expected && <T look="strong" accessibilityRole="alert">{errors.expected}</T>}{bags.map((l) => <Pack key={`${l.key}:${l.rows.length}`} l={l} busy={working} onPack={(c, e, k) => void pack(l, c, e, k)} />)}</Card>}
                {bad.length > 0 && <Card title="Needs somebody" note="Decide on the website what happens now">{bad.slice(0, 20).map((s) => <View key={s.id} style={box}><T look="head">{s.patient}</T><T>{s.tests.join(', ')}</T><T look="strong">{`${sampleSays(s)}${s.problem ? `. ${s.problem}` : ''}`}</T></View>)}</Card>}
            </>}
        </Screen>
    );
}
