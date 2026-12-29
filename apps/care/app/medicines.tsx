import { medicineHead, medicineOrder, momentWords, waitWords, type MedicineRow } from '@bwm/domain/stay-medicines';
import { Button, Card, Chips, Panel, Screen, T, Tiles, useLoad } from '@bwm/mobile';
import { CircleHelp, Clock, Eye, Scale } from '@bwm/mobile/icons';
import { useFocusEffect, useRouter } from 'expo-router';
import { useCallback, useState } from 'react';
import { View } from 'react-native';
import { box } from '../follow';
import { useRefused, useWork } from '../work';

/** Medicines of the wards: whom to look at first, and why. */
export default function Medicines() {
    const { place } = useWork();
    const router = useRouter();
    const { data, message, busy, again } = useLoad((a) => a.wardMedicines(place.id), useRefused());
    useFocusEffect(useCallback(() => { void again(); const t = setInterval(() => void again(), 30_000); return () => clearInterval(t); }, [])); // eslint-disable-line react-hooks/exhaustive-deps
    const [picked, setPicked] = useState('');
    const b = data?.page;
    const mine = (r: MedicineRow) => (b?.can.order ? r.mine > 0 : b?.can.check ? r.open > 0 : true);
    const only = picked || (b?.rows.some(mine) ? 'mine' : 'all');
    const rows = medicineOrder(b?.rows.filter((r) => only === 'all' || mine(r)) ?? []);
    const head = b && medicineHead(b);
    const sum = (k: 'open' | 'asks') => b?.rows.reduce((n, r) => n + r[k], 0) ?? 0;
    return (
        <Screen under={place.name} title="Medicines of the wards" message={message} busy={busy && !b} again={again}>
            {b && head && <>
                <Panel area={b.rows.some((r) => r.allergy && r.open > 0) ? 'store' : 'centres'}><T look="title">{head.title}</T><T>{head.text}</T><T look="mute">{`Fresh at ${b.at.slice(11)}`}</T></Panel>
                <Chips name="Whom do you want to see?" options={{ mine: `Waits for you (${b.rows.filter(mine).length})`, all: `Everybody (${b.rows.length})` }} value={only} onChange={setPicked} />
                {rows.length === 0 && <Card title="Nobody here"><T>Nothing waits for you.</T></Card>}
                {rows.map((r) => <View key={r.id} style={{ ...box, ...(r.allergy && r.open > 0 && { borderColor: '#c81c37', backgroundColor: '#fff5f6' }) }}><T look="head">{r.name}</T><T look="mute">{r.place ?? 'No bed'}</T>
                    {r.allergy && r.open > 0 && <T look="strong">The same word stands in a medicine and in the allergies</T>}
                    {r.risk && r.risk.why.length > 0 && <T>{`${r.risk.points} ${r.risk.points === 1 ? 'point' : 'points'}${r.first ? ', look first' : ''}: ${r.risk.why.map((w) => w.words).join('. ')}`}</T>}
                    <T>{`${r.medicines === 0 ? 'No medicines yet' : `${r.medicines} ${r.medicines === 1 ? 'medicine' : 'medicines'}`}${r.open ? `, ${r.open} not looked at for ${waitWords(r.since ?? 0)}` : ''}${r.asks ? `, ${r.asks} ${r.asks === 1 ? 'question' : 'questions'} to a doctor` : ''}`}</T>
                    {r.needs && <T>{momentWords[r.needs].title}</T>}
                    <Button quiet={!mine(r)} label="Open" about={r.name} onPress={() => router.push({ pathname: '/stay-medicines', params: { stay: r.id } })} /></View>)}
                <Tiles tiles={[{ area: 'day', icon: Eye, value: String(sum('open')), label: 'Not looked at' }, { area: 'control', icon: CircleHelp, value: String(sum('asks')), label: 'Wait for a doctor' }, { area: 'support', icon: Scale, value: String(b.rows.filter((r) => r.needs).length), label: 'Lists to compare' }, { area: 'money', icon: Clock, value: b.middle === null ? 'None' : waitWords(b.middle), label: 'Until somebody looks', note: '14 days' }]} />
                <T look="mute">Points only help with the order. They say nothing about whether a medicine is right.</T>
            </>}
            {!b && message && <Button label="Try again" onPress={() => void again()} />}
        </Screen>
    );
}
