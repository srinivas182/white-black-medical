import { say as sayIt, say, t } from '@bwm/domain/words';
import { ApiError, type Message, type MyVisitFile } from '@bwm/api';
import { ink } from '@bwm/design';
import { checkInWords } from '@bwm/domain/queue';
import { healthQuestions, visitStates, type Health } from '@bwm/domain/visit';
import { Button, Card, Field, Panel, Screen, dayText, shortDay, T, useLoad, useSession } from '@bwm/mobile';
import { Ban, CalendarClock, CalendarDays, CalendarPlus, Check, DoorOpen, Pencil, ReceiptText, Video } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { View } from 'react-native';
import { LikelyCost } from '../cost';
import { Call, Emergency } from '../parts';
import { rands } from '../rands';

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
            <T look="strong">{t`Your number`}</T>
            <T look="title" accessibilityLiveRegion="assertive" style={{ fontSize: 72, lineHeight: 78 }}>{p.number}</T>
            <T look="title" accessibilityLiveRegion="polite">{p.called ? t`Go to ${p.where} now` : p.ahead === 0 ? t`You are next` : t`${p.ahead} ${p.ahead === 1 ? t`person` : t`people`} before you`}</T>
            <T style={{ fontSize: 18 }}>{p.called ? t`The doctor or nurse waits for you.` : t`${p.minutes ? t`About ${p.minutes} minutes. ` : ''}Your number shows here and on the screen when it is your turn.`}</T>
            {!p.called && <T look="mute">{t`Somebody who cannot wait may go first. Do you feel worse? Tell the desk at once.`}</T>}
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
        <Screen under={v?.centre ?? t`One moment`} title={t`Your visit`} message={said ?? message} busy={busy} again={again}>
            {v && (
                <>
                    <Panel>
                        <T look="title">{shortDay(v.day)}, {v.time}</T>
                        <T style={{ fontSize: 18 }}>{t`${v.who}, ${v.service} with ${v.staff}`}</T>
                        <T look="strong">{say(visitStates[v.state])}</T>
                        {v.mayChange && !cancelling && <Button icon={CalendarClock} label={t`Move`} onPress={() => router.push({ pathname: '/book', params: { centre: v.centreId, link: v.link, visit: v.id } })} />}
                        {v.mayChange && !cancelling && <Button quiet icon={Ban} label={t`Cancel`} onPress={() => setCancelling(true)} />}
                        {!v.ahead && <Button icon={CalendarPlus} label={t`Book again`} onPress={() => router.push({ pathname: '/book', params: { centre: v.centreId } })} />}
                    </Panel>
                    {v.video && v.state !== 'cancelled' && v.state !== 'missed' && <Card title={t`You stay at home`} note={t`This visit is online: video, voice, or only writing. You choose.`}><Button icon={Video} label={v.state === 'done' ? t`Read what was written` : t`Go to the online waiting room`} onPress={() => router.push({ pathname: '/online', params: { link, id } })} /></Card>}
                    {v.cost && <LikelyCost cost={v.cost.now} />}
                    {v.cost?.told && v.cost.now && v.cost.told.most !== v.cost.now.most && <T look="mute">{t`When you booked on ${dayText(v.cost.told.on)}, it was up to ${rands(v.cost.told.most)}.`}</T>}
                    {!!v.bill && <Button icon={ReceiptText} label={t`See the bill`} onPress={() => router.navigate({ pathname: '/bill', params: { link: v.link, id: v.bill! } })} />}
                    {v.queue && <InQueue place={v.queue} look={again} />}
                    {v.checkIn && v.checkIn !== 'now' && <Card title={say(checkInWords[v.checkIn])}>{null}</Card>}
                    {v.checkIn === 'now' && (
                        <Card title={t`Are you there?`} note={t`Type the 4 numbers from the screen in the waiting room. You can also go to the desk.`}>
                            <Field big label={t`Number of today`} value={code} onChangeText={setCode} keyboardType="number-pad" maxLength={6} autoComplete="off" />
                            <Button icon={DoorOpen} label={t`I am here`} busy={working} onPress={() => void attempt(async () => { setData(await api.arriveMine(link, id, code)); setSaid({ kind: 'done', title: t`You are checked in`, text: t`Sit down. Your number is below.` }); })} />
                        </Card>
                    )}
                    {cancelling && (
                        <Card title={t`Cancel this visit?`} note={t`Somebody else can have the time then.`}>
                            <Field label={t`Why? You can leave this empty`} value={why} onChangeText={setWhy} autoComplete="off" />
                            <Button icon={Ban} label={t`Yes, cancel my visit`} busy={working} onPress={() => void attempt(async () => { await api.cancelMine(link, id, why); router.replace({ pathname: '/visits', params: { told: 'cancelled' } }); })} />
                            <Button quiet label={t`Keep it`} onPress={() => setCancelling(false)} />
                        </Card>
                    )}
                    {!v.checked && v.ahead && !v.video && <Card title={t`Bring your ID`} note={t`The desk looks at it once. After that you can book more visits.`} >{null}</Card>}
                    {(v.mayFill || v.health) && (
                        <Card title={t`Before the visit`} note={t`Only the doctor and nurse read this, not the desk.`}>
                            {writing ? (
                                <>
                                    {!v.health && !!(v.own?.medicines || v.own?.allergies) && <T look="strong">{t`From your passport. Read it once more. The doctor gets it only when you send it.`}</T>}
                                    {keys.map((k) => <Field key={k} label={sayIt(healthQuestions[k].ask)} value={writing[k]} onChangeText={(t) => setHealth({ ...writing, [k]: t })} placeholder={sayIt(healthQuestions[k].hint)} multiline maxLength={1000} autoComplete="off" />)}
                                    <Button icon={Check} label={t`Give this to the doctor`} busy={working} onPress={() => void attempt(async () => { setData(await api.tellBefore(link, id, writing)); setHealth(null); setSaid({ kind: 'done', title: t`The doctor can read it now`, text: t`You can change it until the visit starts.` }); })} />
                                </>
                            ) : (
                                <>
                                    {keys.map((k) => <View key={k} accessible><T look="mute">{sayIt(healthQuestions[k].title)}</T><T look="strong">{v.health?.[k] || t`Left empty`}</T></View>)}
                                    {v.mayFill && <Button quiet icon={Pencil} label={t`Change`} onPress={() => setHealth(v.health)} />}
                                </>
                            )}
                        </Card>
                    )}
                    <Card title={v.centre} note={v.town}>
                        {!!v.phone && <Call label={v.phone} number={v.phone} colour={ink.text} />}
                        {v.state === 'booked' && !v.mayChange && <T>{t`To move or cancel, please call.`}</T>}
                    </Card>
                    {v.ahead && <Emergency numbers={v.emergency} />}
                </>
            )}
            <Button quiet icon={CalendarDays} label={t`All visits`} onPress={() => router.replace('/visits')} />
        </Screen>
    );
}
