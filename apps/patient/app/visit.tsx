import { ApiError, type Message, type MyVisitFile } from '@bwm/api';
import { ink } from '@bwm/design';
import { checkInWords } from '@bwm/domain/queue';
import { healthQuestions, visitStates, type Health } from '@bwm/domain/visit';
import { Button, Card, Field, Panel, Screen, shortDay, T, useLoad, useSession } from '@bwm/mobile';
import { Ban, CalendarClock, CalendarDays, CalendarPlus, Check, DoorOpen, Pencil, Video } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { View } from 'react-native';
import { Call, Emergency } from '../parts';

const keys = Object.keys(healthQuestions) as (keyof Health)[];
const words: Record<string, Message> = {
    booked: { kind: 'done', title: 'Your visit is booked', text: 'Tell the doctor about medicines and allergies below. It saves time.' },
    moved: { kind: 'done', title: 'Your visit is moved', text: 'The centre sees the new time.' },
};

export default function Visit() {
    const { link = '', id = '', told } = useLocalSearchParams<{ link: string; id: string; told?: string }>();
    return <Open key={id + (told ?? '')} link={link} id={id} told={told} />;
}

/** Looks again by itself, so nobody has to ask the desk. */
function InQueue({ place: p, look }: { place: NonNullable<MyVisitFile['queue']>; look: () => Promise<void> }) {
    const again = useRef(look);
    useEffect(() => { again.current = look; });
    useEffect(() => { const timer = setInterval(() => void again.current(), 10_000); return () => clearInterval(timer); }, []);
    return (
        <Panel area={p.called ? 'money' : 'support'}>
            <T look="strong">Your number</T>
            <T look="title" accessibilityLiveRegion="assertive" style={{ fontSize: 72, lineHeight: 78 }}>{p.number}</T>
            <T look="title" accessibilityLiveRegion="polite">{p.called ? `Go to ${p.where} now` : p.ahead === 0 ? 'You are next' : `${p.ahead} ${p.ahead === 1 ? 'person' : 'people'} before you`}</T>
            <T style={{ fontSize: 18 }}>{p.called ? 'The doctor or nurse waits for you.' : `${p.minutes ? `About ${p.minutes} minutes. ` : ''}Your number shows here and on the screen when it is your turn.`}</T>
            {!p.called && <T look="mute">Somebody who cannot wait may go first. Do you feel worse? Tell the desk at once.</T>}
        </Panel>
    );
}

function Open({ link, id, told }: { link: string; id: string; told?: string }) {
    const { data, setData, message, busy, again } = useLoad((a) => a.myVisit(link, id));
    const { api, signOut } = useSession();
    const router = useRouter();
    const [said, setSaid] = useState<Message | null>(told ? (words[told] ?? null) : null);
    const [working, setWorking] = useState(false);
    const [cancelling, setCancelling] = useState(false);
    const [code, setCode] = useState('');
    const [why, setWhy] = useState('');
    const [health, setHealth] = useState<Health | null>(null);
    const v = data?.visit;
    const attempt = async (work: () => Promise<void>) => {
        setWorking(true); setSaid(null);
        try { await work(); } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else setSaid(e.shown);
        } finally { setWorking(false); }
    };
    const writing = v?.mayFill ? (health ?? (v.health ? null : { medicines: v.own?.medicines ?? '', allergies: v.own?.allergies ?? '', more: '' })) : null;
    return (
        <Screen under={v?.centre ?? 'One moment'} title="Your visit" message={said ?? message} busy={busy} again={again}>
            {v && (
                <>
                    <Panel>
                        <T look="title">{shortDay(v.day)}, {v.time}</T>
                        <T style={{ fontSize: 18 }}>{v.who}, {v.service} with {v.staff}</T>
                        <T look="strong">{visitStates[v.state]}</T>
                        {v.mayChange && !cancelling && <Button icon={CalendarClock} label="Move" onPress={() => router.push({ pathname: '/book', params: { centre: v.centreId, link: v.link, visit: v.id } })} />}
                        {v.mayChange && !cancelling && <Button quiet icon={Ban} label="Cancel" onPress={() => setCancelling(true)} />}
                        {!v.ahead && <Button icon={CalendarPlus} label="Book again" onPress={() => router.push({ pathname: '/book', params: { centre: v.centreId } })} />}
                    </Panel>
                    {v.video && v.state !== 'cancelled' && v.state !== 'missed' && <Card title="You stay at home" note="This visit is online: video, voice, or only writing. You choose."><Button icon={Video} label={v.state === 'done' ? 'Read what was written' : 'Go to the online waiting room'} onPress={() => router.push({ pathname: '/online', params: { link, id } })} /></Card>}
                    {v.queue && <InQueue place={v.queue} look={again} />}
                    {v.checkIn && v.checkIn !== 'now' && <Card title={checkInWords[v.checkIn]}>{null}</Card>}
                    {v.checkIn === 'now' && (
                        <Card title="Are you there?" note="Type the 4 numbers from the screen in the waiting room. You can also go to the desk.">
                            <Field big label="Number of today" value={code} onChangeText={setCode} keyboardType="number-pad" maxLength={6} autoComplete="off" />
                            <Button icon={DoorOpen} label="I am here" busy={working} onPress={() => void attempt(async () => { setData(await api.arriveMine(link, id, code)); setSaid({ kind: 'done', title: 'You are checked in', text: 'Sit down. Your number is below.' }); })} />
                        </Card>
                    )}
                    {cancelling && (
                        <Card title="Cancel this visit?" note="Somebody else can have the time then.">
                            <Field label="Why? You can leave this empty" value={why} onChangeText={setWhy} autoComplete="off" />
                            <Button icon={Ban} label="Yes, cancel my visit" busy={working} onPress={() => void attempt(async () => { await api.cancelMine(link, id, why); router.replace({ pathname: '/visits', params: { told: 'cancelled' } }); })} />
                            <Button quiet label="Keep it" onPress={() => setCancelling(false)} />
                        </Card>
                    )}
                    {!v.checked && v.ahead && !v.video && <Card title="Bring your ID" note="The desk looks at it once. After that you can book more visits." >{null}</Card>}
                    {(v.mayFill || v.health) && (
                        <Card title="Before the visit" note="Only the doctor and nurse read this, not the desk.">
                            {writing ? (
                                <>
                                    {!v.health && !!(v.own?.medicines || v.own?.allergies) && <T look="strong">From your passport. Read it once more. The doctor gets it only when you send it.</T>}
                                    {keys.map((k) => <Field key={k} label={healthQuestions[k].ask} value={writing[k]} onChangeText={(t) => setHealth({ ...writing, [k]: t })} placeholder={healthQuestions[k].hint} multiline maxLength={1000} autoComplete="off" />)}
                                    <Button icon={Check} label="Give this to the doctor" busy={working} onPress={() => void attempt(async () => { setData(await api.tellBefore(link, id, writing)); setHealth(null); setSaid({ kind: 'done', title: 'The doctor can read it now', text: 'You can change it until the visit starts.' }); })} />
                                </>
                            ) : (
                                <>
                                    {keys.map((k) => <View key={k} accessible><T look="mute">{healthQuestions[k].title}</T><T look="strong">{v.health?.[k] || 'Left empty'}</T></View>)}
                                    {v.mayFill && <Button quiet icon={Pencil} label="Change" onPress={() => setHealth(v.health)} />}
                                </>
                            )}
                        </Card>
                    )}
                    <Card title={v.centre} note={v.town}>
                        {!!v.phone && <Call label={v.phone} number={v.phone} colour={ink.text} />}
                        {v.state === 'booked' && !v.mayChange && <T>To move or cancel, please call.</T>}
                    </Card>
                    {v.ahead && <Emergency numbers={v.emergency} />}
                </>
            )}
            <Button quiet icon={CalendarDays} label="All visits" onPress={() => router.replace('/visits')} />
        </Screen>
    );
}
