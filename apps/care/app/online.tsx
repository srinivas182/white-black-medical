import { wants } from '@bwm/domain/room';
import { Button, Card, Panel, Screen, T, Tiles, useLoad, useSession } from '@bwm/mobile';
import { CalendarDays, Clock, Send, Video } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useEffect } from 'react';
import { useStep } from '../step';
import { useRefused, useWork } from '../work';

const states = { coming: 'Not here yet', waits: 'Waits', open: 'In the visit', done: 'Done', missed: 'Did not come' } as const;

export default function Online() {
    const { place } = useWork();
    const { api } = useSession();
    const router = useRouter();
    const { data: d, setData, message, busy, again } = useLoad((a) => a.onlineVisits(place.id), useRefused());
    const { told, working, step } = useStep();
    // Looks again by itself, without the turning wheel.
    useEffect(() => { const t = setInterval(() => { api.onlineVisits(place.id).then(setData).catch(() => undefined); }, 8000); return () => clearInterval(t); }, [api, place.id, setData]);
    const first = d?.today.find((v) => v.state === 'waits');
    return (
        <Screen under={place.name} title="Online visits" message={told ?? message} busy={busy} again={again}>
            <Panel area="money"><T look="title">{first ? `${first.patient} waits for you` : 'Nobody waits online'}</T><T>{first ? `Booked for ${first.time} with ${first.person}.` : 'This page looks again by itself.'}</T>{first && d?.mayHold && <Button icon={Video} label="Open the room" onPress={() => router.push({ pathname: '/room', params: { id: first.id } })} />}</Panel>
            {d && !d.calls && <Card title="No call service yet"><T>Waiting room, chat and photos work. For the voice, call the patient by phone.</T></Card>}
            {d && <Tiles tiles={[{ area: 'day', icon: Clock, value: String(d.numbers.waiting), label: 'Wait now' }, { area: 'centres', icon: Video, value: String(d.numbers.today), label: 'Online today' }]} />}
            {d?.today.map((v) => (
                <Card key={v.id} title={v.patient} note={`${v.time}, ${v.person}`}>
                    <T look="strong">{`${states[v.state]}${v.waited ? ` for ${v.waited} min` : ''}${v.want ? `, wants: ${wants[v.want].title.toLowerCase()}` : ''}`}</T>
                    {d.mayHold && <Button quiet icon={Video} label={v.state === 'done' ? `Read the room of ${v.patient}` : `Open the room of ${v.patient}`} onPress={() => router.push({ pathname: '/room', params: { id: v.id } })} />}
                    {v.linked && ['coming', 'waits'].includes(v.state) && <Button quiet icon={Send} busy={working} label={`Send the link to ${v.patient}`} onPress={() => void step(() => api.sendOnlineLink(place.id, v.id), { kind: 'done', title: 'The link is on its way', text: 'The patient opens it on the phone and signs in.' })} />}
                </Card>
            ))}
            {d?.today.length === 0 && <Card title="No online visit today"><T>Patients book them like other visits.</T></Card>}
            <Button quiet icon={CalendarDays} label="Diary" onPress={() => router.replace('/diary')} />
        </Screen>
    );
}
