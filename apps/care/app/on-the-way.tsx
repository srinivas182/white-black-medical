import { parts, waited } from '@bwm/domain/way';
import { Button, Card, Panel, Screen, T, useLoad } from '@bwm/mobile';
import { CircleAlert, ListChecks } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';
import { useRefused, useWork } from '../work';

/** Who is here, and whose turn it is. */
export default function OnTheWay() {
    const { place } = useWork();
    const router = useRouter();
    const { data, message, busy, again } = useLoad((a) => a.onTheWay(place.id), useRefused());
    const [all, setAll] = useState(false);
    const mine = data?.rows.filter((r) => r.mine) ?? [];
    const rows = all ? (data?.rows ?? []) : mine;
    return (
        <Screen under={place.name} title="On the way" message={message} busy={busy} again={again}>
            {data && <>
                <Panel><T look="title">{mine.length === 0 ? 'Nobody waits for you' : `${mine.length} ${mine.length === 1 ? 'person waits' : 'people wait'} for you`}</T><T>{`${data.rows.length} on the way now.`}</T></Panel>
                {data.rows.length > mine.length && <Button quiet label={all ? 'Show only my turn' : 'Show everybody'} onPress={() => setAll(!all)} />}
                {parts.map((p) => { const list = rows.filter((r) => r.part === p.key); return list.length === 0 ? null : <Card key={p.key} title={p.title}>{list.map((r) => (
                    <View key={r.visit} style={{ gap: 7, borderWidth: 1.5, borderColor: r.late || r.urgent ? '#c81e3a' : '#dfe3ee', borderRadius: 18, padding: 13 }}>
                        <T look="head">{r.patient}</T>
                        <T>{`${r.next}. ${r.who}.`}</T>
                        <T look={r.late ? 'strong' : 'mute'}>{`${r.urgent ? 'Cannot wait. ' : ''}${waited(r.minutes)}${r.late ? `, planned ${r.limit} min` : ''}. ${r.done} of ${r.of} steps`}</T>
                        <Button quiet icon={r.late ? CircleAlert : ListChecks} label={`Open the steps of ${r.patient}`} onPress={() => router.push({ pathname: '/steps', params: { id: r.visit } })} />
                    </View>
                ))}</Card>; })}
            </>}
        </Screen>
    );
}
