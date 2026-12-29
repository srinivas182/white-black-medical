import { moveWords, signed } from '@bwm/domain/shelf';
import { amountWords, cupboardHead, type CupboardLine, type CupboardTrip } from '@bwm/domain/ward-stock';
import { Button, Card, Field, Panel, Screen, T, Tiles, useLoad, useSession } from '@bwm/mobile';
import { CalendarClock, CircleHelp, Eye, Truck } from '@bwm/mobile/icons';
import { useFocusEffect, useRouter } from 'expo-router';
import { useCallback, useState } from 'react';
import { View } from 'react-native';
import { box } from '../follow';
import { day } from '../patient-words';
import { useStep } from '../step';
import { at } from '../ward-call';
import { useRefused, useWork } from '../work';

/** Count what came, then type the number. We do not fill it in. */
export function Trip({ t, onDone }: { t: CupboardTrip; onDone: () => void }) {
    const { place } = useWork();
    const { api } = useSession();
    const { step, told, working, errors, fixed } = useStep();
    const [n, setN] = useState('');
    const [words, setWords] = useState('');
    const less = n !== '' && Number(n) < t.amount;
    return (
        <View style={box}><T look="head">{t.name}</T><T look="mute">{`${t.batch ? `Batch ${t.batch}` : 'No batch'}${t.ends ? `, ends ${day(t.ends)}` : ''}`}</T><T>{`${t.from}, to ${t.to}. ${t.by}, ${at(t.at)}`}</T>
            <Field label={`Counted, in ${t.unit}`} keyboardType="number-pad" maxLength={6} value={n} onChangeText={(v) => { setN(v.replace(/\D/g, '')); fixed('received'); }} error={errors.received} />
            {less && <Field label={`${t.amount} were sent. What do you see?`} maxLength={200} value={words} onChangeText={(v) => { setWords(v); fixed('words'); }} error={errors.words} />}
            {told?.kind !== 'done' && told && !errors.received && !errors.words && <T look="strong">{told.text}</T>}
            <Button quiet={n === ''} label="Receive" about={t.name} busy={working} onPress={() => void step(() => api.cupboardReceive(place.id, t.id, n, words)).then((r) => { if (r) onDone(); })} /></View>
    );
}

export function Second({ m, onDone }: { m: CupboardLine; onDone: () => void }) {
    const { place } = useWork();
    const { api } = useSession();
    const { step, told, working } = useStep();
    return (
        <View style={box}><T look="head">{`${m.name}, ${signed(m.amount)} ${amountWords(m.amount, m.unit).replace(/^\S+ /, '')}`}</T><T>{`${moveWords[m.kind]}${m.patient ? `, ${m.patient}` : ''}${m.words ? `. ${m.words}` : ''}`}</T><T look="mute">{`${m.where}. ${m.by}, ${at(m.at)}`}</T>
            {told && <T look="strong">{told.text}</T>}
            <Button quiet icon={Eye} label="I have seen it too" about={m.name} busy={working} onPress={() => void step(() => api.cupboardSecond(place.id, m.id)).then((r) => { if (r) onDone(); })} /></View>
    );
}

/** Cupboards of the wards: what waits for me, and what runs low. */
export default function Cupboards() {
    const { place } = useWork();
    const router = useRouter();
    const { data, message, busy, again } = useLoad((a) => a.cupboards(place.id), useRefused());
    useFocusEffect(useCallback(() => { void again(); }, [])); // eslint-disable-line react-hooks/exhaustive-deps
    const b = data?.page;
    const head = b && cupboardHead(b);
    const sum = (f: (c: NonNullable<typeof b>['cupboards'][number]) => number) => b?.cupboards.reduce((n, c) => n + f(c), 0) ?? 0;
    return (
        <Screen under={place.name} title="Cupboards of the wards" message={message} busy={busy && !b} again={again}>
            {b && head && <>
                <Panel area={sum((c) => c.bad) > 0 ? 'store' : 'centres'}><T look="title">{head.title}</T><T>{head.text}</T></Panel>
                {b.receive.length > 0 && <Card title="To receive" note="Count it, then type the number">{b.receive.map((t) => <Trip key={t.id} t={t} onDone={() => void again()} />)}</Card>}
                {b.seconds.length > 0 && <Card title="Second name" note="Look into the cupboard before you tap">{b.seconds.map((m) => <Second key={m.id} m={m} onDone={() => void again()} />)}</Card>}
                {b.cupboards.length === 0 && <Card title="No cupboard yet"><T>Whoever runs the ward or the pharmacy opens the first one on the website.</T></Card>}
                {b.cupboards.map((c) => <View key={c.id} style={{ ...box, ...(c.bad > 0 && { borderColor: '#c81c37', backgroundColor: '#fff5f6' }) }}><T look="head">{c.name}</T><T look="mute">{`${c.ward}${c.locked ? ', locked, two names' : ''}`}</T>
                    {c.bad > 0 && <T look="strong">{`${c.bad} ${c.bad === 1 ? 'batch' : 'batches'} must go back to the shelf`}</T>}
                    <T>{c.low.length === 0 ? 'Enough of everything' : `Runs low: ${c.low.map((t) => `${t.name}, ${t.left} left`).join('. ')}`}</T>
                    <Button quiet={c.low.length === 0 && c.bad === 0} label="Open" about={c.name} onPress={() => router.push({ pathname: '/cupboard', params: { id: c.id } })} /></View>)}
                <Tiles tiles={[{ area: 'day', icon: CircleHelp, value: String(sum((c) => c.low.length)), label: 'Run low' }, { area: 'store', icon: CalendarClock, value: String(sum((c) => c.soon + c.bad)), label: 'End soon or go back' }, { area: 'support', icon: Truck, value: String(b.receive.length + b.away.length), label: 'On the way' }, { area: 'control', icon: Eye, value: String(b.seconds.length), label: 'Wait for your name' }]} />
            </>}
            {!b && message && <Button label="Try again" onPress={() => void again()} />}
        </Screen>
    );
}
