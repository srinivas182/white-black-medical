import { roundHead } from '@bwm/domain/ward-round';
import { Button, Card, Panel, Screen, T, Tiles, useLoad } from '@bwm/mobile';
import { Clock, ClipboardCheck, ClipboardList, PhoneCall } from '@bwm/mobile/icons';
import { useFocusEffect, useRouter } from 'expo-router';
import { useCallback } from 'react';
import { View } from 'react-native';
import { box } from '../follow';
import { CallItem, NotTheAlarm } from '../ward-call';
import { useRefused, useWork } from '../work';

/** The round of today, and calls from the wards. It asks again by itself while somebody looks. */
export default function Ward() {
    const { place } = useWork();
    const router = useRouter();
    const { data, message, busy, again } = useLoad((a) => a.wardRound(place.id), useRefused());
    useFocusEffect(useCallback(() => { void again(); const t = setInterval(() => void again(), 30_000); return () => clearInterval(t); }, [])); // eslint-disable-line react-hooks/exhaustive-deps
    const b = data?.page;
    const open = b?.calls.filter((c) => c.state === 'open' || c.state === 'coming') ?? [];
    const head = b && roundHead(b);
    return (
        <Screen under={place.name} title="Round and calls" message={message} busy={busy && !b} again={again}>
            {b && head && <>
                <Panel area="centres"><T look="title">{head.title}</T><T>{head.text}</T><T look="mute">{`Fresh at ${b.at}`}</T></Panel>
                {open.length > 0 && <T look="head" style={{ fontSize: 21 }}>Calls from the wards</T>}
                {open.map((c) => <CallItem key={`${c.id}${c.state}${c.doctor.id}`} c={c} doctors={b.doctors} rule={b.rule} doctor={b.can.round} onDone={() => void again()} />)}
                <Tiles tiles={[{ area: 'money', icon: ClipboardCheck, value: `${b.rows.filter((r) => r.seen).length} of ${b.rows.length}`, label: 'Seen today' }, { area: 'day', icon: PhoneCall, value: String(open.filter((c) => c.state === 'open').length), label: 'No answer yet' }, { area: 'centres', icon: ClipboardList, value: String(b.rows.reduce((n, r) => n + r.tasks, 0)), label: 'Tasks open' }, { area: 'control', icon: Clock, value: b.middle === null ? 'None' : `${b.middle} min`, label: 'Usual answer', note: '14 days' }]} />
                <Card title="People on the wards" note="Who was not seen comes first">{b.rows.length === 0 && <T>Nobody has a bed now.</T>}{b.rows.map((r) => (
                    <View key={r.id} style={box}><T look="head">{r.name}</T><T>{`${r.place ?? 'No bed'}, day ${r.days + 1}`}</T><T look={r.seen ? 'mute' : 'strong'}>{r.seen ? `Seen ${r.seen.at}, ${r.seen.by}` : 'Not seen today'}</T>
                        {(r.fresh > 0 || r.tasks > 0) && <T>{[r.fresh > 0 && (r.fresh === 1 ? '1 new result' : `${r.fresh} new results`), r.tasks > 0 && (r.tasks === 1 ? '1 task open' : `${r.tasks} tasks open`)].filter(Boolean).join(', ')}</T>}
                        <Button quiet label="Open" about={r.name} onPress={() => router.push({ pathname: '/ward-stay', params: { stay: r.id } })} /></View>))}
                    {b.elsewhere > 0 && <T look="mute">{`${b.elsewhere} more on other wards.`}</T>}</Card>
                <NotTheAlarm />
                <T look="mute">Sets of orders and the times for an answer stand on the website.</T>
            </>}
            {!b && message && <Button label="Try again" onPress={() => void again()} />}
        </Screen>
    );
}
