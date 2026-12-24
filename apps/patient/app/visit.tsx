import { ApiError, type Message } from '@bwm/api';
import { ink } from '@bwm/design';
import { healthQuestions, visitStates, type Health } from '@bwm/domain/visit';
import { Button, Card, Field, Panel, Screen, shortDay, T, useLoad, useSession } from '@bwm/mobile';
import { Ban, CalendarClock, CalendarDays, CalendarPlus, Check, Pencil } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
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

function Open({ link, id, told }: { link: string; id: string; told?: string }) {
    const { data, setData, message, busy, again } = useLoad((a) => a.myVisit(link, id));
    const { api, signOut } = useSession();
    const router = useRouter();
    const [said, setSaid] = useState<Message | null>(told ? (words[told] ?? null) : null);
    const [working, setWorking] = useState(false);
    const [cancelling, setCancelling] = useState(false);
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
    const writing = v?.mayFill ? (health ?? (v.health ? null : { medicines: '', allergies: '', more: '' })) : null;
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
                    {cancelling && (
                        <Card title="Cancel this visit?" note="Somebody else can have the time then.">
                            <Field label="Why? You can leave this empty" value={why} onChangeText={setWhy} autoComplete="off" />
                            <Button icon={Ban} label="Yes, cancel my visit" busy={working} onPress={() => void attempt(async () => { await api.cancelMine(link, id, why); router.replace({ pathname: '/visits', params: { told: 'cancelled' } }); })} />
                            <Button quiet label="Keep it" onPress={() => setCancelling(false)} />
                        </Card>
                    )}
                    {!v.checked && v.ahead && <Card title="Bring your ID" note="The desk looks at it once. After that you can book more visits." >{null}</Card>}
                    {(v.mayFill || v.health) && (
                        <Card title="Before the visit" note="Only the doctor and nurse read this, not the desk.">
                            {writing ? (
                                <>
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
