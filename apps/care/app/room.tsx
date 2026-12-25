import { ends, knows, wants, type EndsAs, type KnowsBy } from '@bwm/domain/room';
import { Button, Card, Chips, Panel, RoomTalk, Screen, T, useRoomNow, useSession } from '@bwm/mobile';
import { CheckCheck, DoorOpen, NotebookPen, PhoneCall, ScrollText, Send, Video } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { Linking } from 'react-native';
import { day } from '../patient-words';
import { useRefused, useWork } from '../work';

export default function OnlineRoom() {
    const { id = '' } = useLocalSearchParams<{ id: string }>();
    return <One key={id} id={id} />;
}

const titles = <K extends string>(of: Record<K, string | { title: string }>) => Object.fromEntries(Object.entries(of).map(([k, v]) => [k, typeof v === 'string' ? v : (v as { title: string }).title])) as Record<K, string>;

function One({ id }: { id: string }) {
    const { place, home } = useWork();
    const { api } = useSession();
    const router = useRouter();
    const { room, told, errors, working, step, fixed } = useRoomNow((a) => a.room(place.id, id), useRefused());
    const [ending, setEnding] = useState(false);
    const [end, setEnd] = useState({ ended: '' as EndsAs | '', known: '' as KnowsBy | '', phone: 'no' });
    if (!room) return <Screen under={place.name} title="Online room" message={told}>{null}</Screen>;
    const p = room.patient;
    const name = p.name.split(' ')[0] ?? p.name;
    const reach = p.reach ?? p.phone;
    const talks = room.state === 'open' && room.calls && room.want !== null && room.want !== 'chat';
    const head: Record<typeof room.state, string> = { early: `Opens for the patient at ${room.opens}`, ask: `${name} is not here yet`, waits: room.there ? `${name} waits` : `${name} was here, but closed the page`, open: room.there ? `${name} is here` : `${name} has closed the page`, over: 'The visit is finished', closed: 'This visit is closed' };
    return (
        <Screen under={place.name} title="Online room" message={told}>
            <Panel area={room.state === 'open' ? 'money' : 'day'}>
                <T look="title">{head[room.state]}</T>
                {room.want && room.state !== 'over' && <T>{`Wants: ${wants[room.want].title.toLowerCase()}`}</T>}
                {room.ended && <T>{ends[room.ended].title}</T>}
                {room.state === 'waits' && <Button icon={DoorOpen} label={`Let ${name} in`} busy={working} onPress={() => void step((a) => a.letIn(place.id, id))} />}
                {talks && <Button icon={PhoneCall} area="money" label={room.want === 'video' ? 'Start the video' : 'Start talking'} busy={working} onPress={() => void step(async (a) => { await Linking.openURL((await a.roomCall(place.id, id)).link); return undefined; })} />}
                {['ask', 'early'].includes(room.state) && room.linked && <Button icon={Send} label="Send the link" busy={working} onPress={() => void step((a) => a.sendOnlineLink(place.id, id))} />}
            </Panel>
            <Card title={p.name} note={`${p.age} years old, born ${day(p.birthDate)}`}>
                {!!room.told?.allergies && <T look="strong">{`Allergies, says the patient: ${room.told.allergies}`}</T>}
                {!!room.place && <T>{`Is now at ${room.place}`}</T>}
                {!!reach && <Button quiet icon={PhoneCall} label={`Call ${reach}`} onPress={() => void Linking.openURL(`tel:${reach}`)} />}
                {home.can.prescribe && <Button quiet icon={ScrollText} label="Write a prescription" onPress={() => router.push({ pathname: '/script', params: { patient: p.id } })} />}
                <Button quiet icon={NotebookPen} label="Story and notes" onPress={() => router.push({ pathname: '/story', params: { patient: p.id } })} />
            </Card>
            <RoomTalk lines={room.lines} mayWrite={room.mayWrite} other={name} working={working} error={errors.words} photo={(line) => api.roomPhoto(place.id, id, line)} onSend={(words, key) => { const form = new FormData(); form.append('words', words); form.append('key', key); return step((a) => a.say(place.id, id, form)); }} />
            {room.state === 'open' && !ending && <Button icon={CheckCheck} label="Finish the visit" onPress={() => setEnding(true)} />}
            {['waits', 'open'].includes(room.state) && room.interpreter && <Card title={`Interpreter: ${room.interpreter.name}`} note={room.interpreter.language}><T>{{ asked: 'The patient has to say yes first.', no: 'The patient said no.', coming: 'The link is on its way.', here: 'Is ready to translate.' }[room.interpreter.state]}</T></Card>}
            {ending && room.state === 'open' && (
                <Card title="Finish the visit" note="Both sides go out of the call.">
                    <Chips name="How does it end?" options={titles(ends)} value={end.ended} error={errors.ended} onChange={(k) => { setEnd({ ...end, ended: k }); fixed('ended'); }} />
                    <Chips name="How do you know who this is?" options={titles(knows)} value={end.known} error={errors.known} onChange={(k) => { setEnd({ ...end, known: k }); fixed('known'); }} />
                    <Chips name="Did you talk by phone in the end?" options={{ no: 'No', yes: 'Yes' }} value={end.phone} onChange={(k) => setEnd({ ...end, phone: k })} />
                    <Button icon={CheckCheck} label="Yes, finish" busy={working} onPress={() => void step((a) => a.endOnline(place.id, id, { ended: end.ended, known: end.known || null, used: end.phone === 'yes' ? 'phone' : null })).then((ok) => ok && setEnding(false))} />
                    <Button quiet label="Go on with the visit" onPress={() => setEnding(false)} />
                </Card>
            )}
            <Button quiet icon={Video} label="Online visits" onPress={() => router.navigate('/online')} />
        </Screen>
    );
}
