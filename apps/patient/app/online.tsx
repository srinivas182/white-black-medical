import { say as sayIt, t as tr } from '@bwm/domain/words';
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
    if (!room) return <Screen under={tr`One moment`} title={tr`Online visit`} message={told}>{null}</Screen>;
    const pick = async (from: 'camera' | 'album') => {
        setBlocked('');
        try { const got = await takePhoto(from); if (got === 'no') setBlocked(tr`The camera is closed for this app. Open it in the settings of your phone, or choose a photo.`); else if (got) setPhoto(got); } catch { setBlocked(tr`This photo cannot be opened. Take it again.`); }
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
        early: [tr`The waiting room opens at ${room.opens}`, tr`Come back then. This page opens it by itself.`], ask: [tr`Read this first`, tr`It takes one minute. Then you wait here, not in a queue.`],
        waits: [room.there ? tr`${room.doctor} sees that you are here` : tr`You are in the waiting room`, tr`Leave this page open. You can write already.`],
        open: [room.want === 'chat' ? tr`${room.doctor} is in the chat` : tr`${room.doctor} is ready for you`, talks ? tr`Tap the button. The call opens in the browser of your phone.` : room.want === 'chat' ? tr`Write below. The answer comes here.` : tr`The doctor calls your phone. You can write here too.`],
        over: [tr`The visit is finished`, room.ended === 'come' ? tr`Please book a visit at the centre. The doctor needs to see you there.` : room.ended === 'help' ? tr`Go to the emergency now, or wait for the ambulance as the doctor said.` : room.ended === 'broken' ? tr`The line did not work. The centre calls you, or book a new time.` : tr`Read below what was written to you.`],
        closed: [tr`This visit is closed`, tr`The time is over, or it was cancelled. Please call the centre.`],
    };
    return (
        <Screen under={[room.doctor, room.registered].filter(Boolean).join(', ')} title={tr`Online visit`} message={told}>
            {room.state !== 'over' && <Emergency numbers={room.emergency} />}
            <Panel area={room.state === 'open' ? 'money' : undefined}><T look="title">{head[room.state][0]}</T><T>{head[room.state][1]}</T>{talks && <Button icon={PhoneCall} area="money" label={room.want === 'video' ? tr`Start the video` : tr`Start talking`} busy={working} onPress={talk} />}</Panel>
            {!asks && ['waits', 'open'].includes(room.state) && room.interpreter && room.interpreter.state !== 'no' && (room.interpreter.state === 'asked'
                ? <Card title={tr`May ${room.interpreter.name} translate for you?`} note={tr`${room.doctor} asks. ${room.interpreter.kind}, ${room.interpreter.language}`}><T>{tr`This person hears everything and must tell nobody. You can say no, and you can send the person out at any time.`}</T><Button icon={Check} label={tr`Yes, that is fine`} busy={working} onPress={() => void step((a) => a.letInterpreterIn(link, id, true))} /><Button quiet label={tr`No, thank you`} busy={working} onPress={() => void step((a) => a.letInterpreterIn(link, id, false))} /></Card>
                : <Card title={tr`${room.interpreter.name} translates`} note={room.interpreter.state === 'coming' ? tr`Will be here soon` : room.interpreter.language}><Button quiet label={tr`Send the interpreter out`} busy={working} onPress={() => void step((a) => a.endMyInterpreter(link, id))} /></Card>)}
            {asks && <>
                <Card title={tr`Before you begin`}>{consentPoints.map((p) => <View key={p.title} accessible><T look="strong">{sayIt(p.title)}</T><T>{sayIt(p.text)}</T></View>)}{room.paidAhead ? <T look="strong">{tr`You have paid ahead. This visit comes off ${room.paidAhead}.`}</T> : room.price !== null && <T look="strong">{tr`Price today: ${rands(room.price)}. You pay the centre, not us.`}</T>}</Card>
                <Chips name={tr`How do you want to talk?`} options={Object.fromEntries(room.ways.map((w) => [w, sayIt(wants[w].title)]))} value={t.want} error={errors.want} onChange={(w) => { setT({ ...t, want: w as Want }); fixed('want'); }} />
                {t.want !== '' && <T look="mute">{tr`${sayIt(wants[t.want].note)}. You can always write and send photos too.`}</T>}
                <Field label={tr`Where are you now? Street and town`} value={t.place} onChangeText={(place) => { setT({ ...t, place }); fixed('place'); }} error={errors.place} maxLength={200} placeholder={tr`So we can send help, if you need it`} />
                <Field label={tr`Another phone near you, if you want`} value={t.reach} onChangeText={(reach) => { setT({ ...t, reach }); fixed('reach'); }} error={errors.reach} keyboardType="phone-pad" maxLength={30} />
                <Chips name={tr`Do you agree to an online visit?`} options={{ no: tr`Not yet`, yes: tr`Yes, I have read it` }} value={agree} error={errors.agree} onChange={(a) => { setAgree(a); fixed('agree'); }} />
                <Button icon={Check} label={tr`Go to the waiting room`} busy={working} onPress={() => void step((a) => a.agreeOnline(link, id, { ...t, version: consentVersion, agree: agree === 'yes' })).then((ok) => ok && setChanging(false))} />
            </>}
            {!asks && ['waits', 'open', 'over'].includes(room.state) && (
                <RoomTalk lines={room.lines} mayWrite={room.mayWrite} other={room.doctor} working={working} error={errors.words ?? errors.picture} onSend={send} photo={(line) => api.photoMine(link, id, line)}>
                    {photo && <T look="strong">{tr`Your photo is ready. Tap Send.`}</T>}
                    {!!blocked && <T look="strong" accessibilityRole="alert">{blocked}</T>}
                    <Button quiet icon={Camera} label={tr`Take a photo`} onPress={() => void pick('camera')} />
                    <Button quiet icon={Album} label={tr`Choose a photo`} onPress={() => void pick('album')} />
                </RoomTalk>
            )}
            {!asks && room.mayWrite && <Card title={tr`Good to know`}><T>{tr`You said you are here: ${room.place}`}</T><T>{tr`Keep your ID and your medicines next to you.`}</T>{!!room.phone && <Call label={tr`If nothing works: ${room.phone}`} number={room.phone} colour={ink.text} />}<Button quiet label={tr`Change how we talk, or the place`} onPress={() => { setT({ want: room.want ?? '', place: room.place, reach: '' }); setChanging(true); }} /></Card>}
            <Button quiet icon={CalendarDays} label={tr`Back to the visit`} onPress={() => router.replace({ pathname: '/visit', params: { link, id } })} />
        </Screen>
    );
}
