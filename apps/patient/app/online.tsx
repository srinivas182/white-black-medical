import { consentPoints, consentVersion, wants, type Want } from '@bwm/domain/room';
import { Button, Card, Chips, Field, Panel, RoomTalk, Screen, T, useRoomNow, useSession } from '@bwm/mobile';
import { CalendarDays, Camera, Check, Image as Album, PhoneCall } from '@bwm/mobile/icons';
import { ink } from '@bwm/design';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { Linking, View } from 'react-native';
import { rands } from '../rands';
import { Call, Emergency } from '../parts';
import { addPhoto, takePhoto, type Photo } from '../photo';

export default function Online() {
    const { link = '', id = '' } = useLocalSearchParams<{ link: string; id: string }>();
    return <Room key={id} link={link} id={id} />;
}


function Room({ link, id }: { link: string; id: string }) {
    const router = useRouter();
    const { api } = useSession();
    const { room, told, errors, working, step, fixed } = useRoomNow((a) => a.myRoom(link, id));
    const [t, setT] = useState({ want: '' as Want | '', place: '', reach: '' });
    const [agree, setAgree] = useState('no');
    const [changing, setChanging] = useState(false);
    const [photo, setPhoto] = useState<Photo | null>(null);
    const [blocked, setBlocked] = useState('');
    if (!room) return <Screen under="One moment" title="Online visit" message={told}>{null}</Screen>;
    const pick = async (from: 'camera' | 'album') => {
        setBlocked('');
        try { const got = await takePhoto(from); if (got === 'no') setBlocked('The camera is closed for this app. Open it in the settings of your phone, or choose a photo.'); else if (got) setPhoto(got); } catch { setBlocked('This photo cannot be opened. Take it again.'); }
    };
    const send = async (words: string, key: string) => {
        const form = new FormData();
        form.append('words', words); form.append('key', key);
        if (photo) await addPhoto(form, photo);
        const ok = await step((a) => a.sayMine(link, id, form));
        if (ok) setPhoto(null);
        return ok;
    };
    // The browser of the phone carries the call. The link works once and opens nothing else.
    const talk = () => void step(async (a) => { await Linking.openURL((await a.myCall(link, id)).link); return undefined; });
    const asks = room.state === 'ask' || changing;
    const talks = room.state === 'open' && room.calls && room.want !== null && room.want !== 'chat';
    const head: Record<typeof room.state, [string, string]> = {
        early: [`The waiting room opens at ${room.opens}`, 'Come back then. This page opens it by itself.'], ask: ['Read this first', 'It takes one minute. Then you wait here, not in a queue.'],
        waits: [room.there ? `${room.doctor} sees that you are here` : 'You are in the waiting room', 'Leave this page open. You can write already.'],
        open: [room.want === 'chat' ? `${room.doctor} is in the chat` : `${room.doctor} is ready for you`, talks ? 'Tap the button. The call opens in the browser of your phone.' : room.want === 'chat' ? 'Write below. The answer comes here.' : 'The doctor calls your phone. You can write here too.'],
        over: ['The visit is finished', room.ended === 'come' ? 'Please book a visit at the centre. The doctor needs to see you there.' : room.ended === 'help' ? 'Go to the emergency now, or wait for the ambulance as the doctor said.' : room.ended === 'broken' ? 'The line did not work. The centre calls you, or book a new time.' : 'Read below what was written to you.'],
        closed: ['This visit is closed', 'The time is over, or it was cancelled. Please call the centre.'],
    };
    return (
        <Screen under={[room.doctor, room.registered].filter(Boolean).join(', ')} title="Online visit" message={told}>
            {room.state !== 'over' && <Emergency numbers={room.emergency} />}
            <Panel area={room.state === 'open' ? 'money' : undefined}><T look="title">{head[room.state][0]}</T><T>{head[room.state][1]}</T>{talks && <Button icon={PhoneCall} area="money" label={room.want === 'video' ? 'Start the video' : 'Start talking'} busy={working} onPress={talk} />}</Panel>
            {!asks && ['waits', 'open'].includes(room.state) && room.interpreter && room.interpreter.state !== 'no' && (room.interpreter.state === 'asked'
                ? <Card title={`May ${room.interpreter.name} translate for you?`} note={`${room.doctor} asks. ${room.interpreter.kind}, ${room.interpreter.language}`}><T>This person hears everything and must tell nobody. You can say no, and you can send the person out at any time.</T><Button icon={Check} label="Yes, that is fine" busy={working} onPress={() => void step((a) => a.letInterpreterIn(link, id, true))} /><Button quiet label="No, thank you" busy={working} onPress={() => void step((a) => a.letInterpreterIn(link, id, false))} /></Card>
                : <Card title={`${room.interpreter.name} translates`} note={room.interpreter.state === 'coming' ? 'Will be here soon' : room.interpreter.language}><Button quiet label="Send the interpreter out" busy={working} onPress={() => void step((a) => a.endMyInterpreter(link, id))} /></Card>)}
            {asks && <>
                <Card title="Before you begin">{consentPoints.map((p) => <View key={p.title} accessible><T look="strong">{p.title}</T><T>{p.text}</T></View>)}{room.paidAhead ? <T look="strong">{`You have paid ahead. This visit comes off ${room.paidAhead}.`}</T> : room.price !== null && <T look="strong">{`Price today: ${rands(room.price)}. You pay the centre, not us.`}</T>}</Card>
                <Chips name="How do you want to talk?" options={Object.fromEntries(room.ways.map((w) => [w, wants[w].title]))} value={t.want} error={errors.want} onChange={(w) => { setT({ ...t, want: w as Want }); fixed('want'); }} />
                {t.want !== '' && <T look="mute">{wants[t.want].note}. You can always write and send photos too.</T>}
                <Field label="Where are you now? Street and town" value={t.place} onChangeText={(place) => { setT({ ...t, place }); fixed('place'); }} error={errors.place} maxLength={200} placeholder="So we can send help, if you need it" />
                <Field label="Another phone near you, if you want" value={t.reach} onChangeText={(reach) => { setT({ ...t, reach }); fixed('reach'); }} error={errors.reach} keyboardType="phone-pad" maxLength={30} />
                <Chips name="Do you agree to an online visit?" options={{ no: 'Not yet', yes: 'Yes, I have read it' }} value={agree} error={errors.agree} onChange={(a) => { setAgree(a); fixed('agree'); }} />
                <Button icon={Check} label="Go to the waiting room" busy={working} onPress={() => void step((a) => a.agreeOnline(link, id, { ...t, version: consentVersion, agree: agree === 'yes' })).then((ok) => ok && setChanging(false))} />
            </>}
            {!asks && ['waits', 'open', 'over'].includes(room.state) && (
                <RoomTalk lines={room.lines} mayWrite={room.mayWrite} other={room.doctor} working={working} error={errors.words ?? errors.picture} onSend={send} photo={(line) => api.photoMine(link, id, line)}>
                    {photo && <T look="strong">Your photo is ready. Tap Send.</T>}
                    {!!blocked && <T look="strong" accessibilityRole="alert">{blocked}</T>}
                    <Button quiet icon={Camera} label="Take a photo" onPress={() => void pick('camera')} />
                    <Button quiet icon={Album} label="Choose a photo" onPress={() => void pick('album')} />
                </RoomTalk>
            )}
            {!asks && room.mayWrite && <Card title="Good to know"><T>{`You said you are here: ${room.place}`}</T><T>Keep your ID and your medicines next to you.</T>{!!room.phone && <Call label={`If nothing works: ${room.phone}`} number={room.phone} colour={ink.text} />}<Button quiet label="Change how we talk, or the place" onPress={() => { setT({ want: room.want ?? '', place: room.place, reach: '' }); setChanging(true); }} /></Card>}
            <Button quiet icon={CalendarDays} label="Back to the visit" onPress={() => router.replace({ pathname: '/visit', params: { link, id } })} />
        </Screen>
    );
}
