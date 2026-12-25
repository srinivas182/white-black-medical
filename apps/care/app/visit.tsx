import { ApiError, type Message, type VisitStep } from '@bwm/api';
import { healthQuestions, visitStates, visitSteps, type Health } from '@bwm/domain/visit';
import { Button, Card, Field, Panel, Screen, T, useLoad, useSession, visitLooks } from '@bwm/mobile';
import { Ban, CalendarClock, CalendarDays, HeartPulse, IdCard, ListOrdered, Package, ReceiptText, Video } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';
import { day } from '../patient-words';
import { useRefused, useWork } from '../work';

const order = ['booked', 'arrived', 'inside', 'done'];

export default function Visit() {
    const { id = '', done } = useLocalSearchParams<{ id: string; done?: string }>();
    return <Open key={id + (done ?? '')} id={id} done={done} />;
}

function Open({ id, done }: { id: string; done?: string }) {
    const { place, home } = useWork();
    const { api, signOut } = useSession();
    const router = useRouter();
    const refused = useRefused();
    const { data, setData, message, busy, again } = useLoad((a) => a.visit(place.id, id), refused);
    const [told, setTold] = useState<Message | null>(null);
    const [working, setWorking] = useState(false);
    const [cancelling, setCancelling] = useState(false);
    const [reason, setReason] = useState('');
    const v = data?.visit;
    const good: Message | null = v && done ? { kind: 'done', title: `${done === 'moved' ? 'Moved to' : 'Booked for'} ${day(v.day)} at ${v.time}`, text: `With ${v.person}.` } : null;

    const send = async (work: () => ReturnType<typeof api.visit>, after?: Message) => {
        setWorking(true); setTold(null);
        try { setData(await work()); setCancelling(false); setTold(after ?? null); } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else if (!refused(e)) setTold(e.shown);
        } finally { setWorking(false); }
    };
    const step = (to: VisitStep) => void send(() => api.stepVisit(place.id, id, to));
    const forward = v?.next.find((s) => order.indexOf(s) > order.indexOf(v.state));
    const rows: [string, string | null][] = v ? [['Service', `${v.service}, ${v.minutes} minutes`], ['With', v.person], ['Room', v.room], ['Reason', v.reason], ['Phone', v.phone], ['Arrived', v.arrivedAt], ['Went in', v.insideAt], ['Done', v.doneAt], ['Cancelled because', v.cancelledBecause]] : [];
    return (
        <Screen under={place.name} title="Visit" message={message ?? told ?? (v?.state === 'booked' ? good : null)} busy={busy} again={again}>
            {v && (
                <>
                    <Panel>
                        <T look="title">{v.patient}</T>
                        <T style={{ fontSize: 18 }}>{day(v.day)}, {v.time} to {v.until}</T>
                        <T look="strong" accessibilityLiveRegion="polite">{visitStates[v.state]}</T>
                        {home.can.book && forward && <Button icon={visitLooks[forward][1]} label={visitSteps[forward]} busy={working} onPress={() => step(forward)} />}
                        {v.state === 'done' && home.can.makeBills && <Button icon={ReceiptText} label={v.bill ? 'Open the bill' : 'Make the bill'} onPress={() => (v.bill ? router.push({ pathname: '/bill', params: { id: v.bill } }) : router.push({ pathname: '/new-bill', params: { patient: v.patientId, visit: v.id, service: v.serviceId, person: v.personId } }))} />}
                    </Panel>
                    {v.state === 'done' && data.package && (data.package.taken || (data.package.may && data.mayTake)) && (
                        <Card title={data.package.taken ? 'Paid with a package' : 'This patient has paid ahead'} note={`${data.package.name}, ${data.package.left} left`}>
                            <T>{data.package.taken ? 'No bill is needed.' : 'Take this visit from it. Then no bill is needed.'}</T>
                            {!data.package.taken && <Button icon={Package} label="Take it from the package" busy={working} onPress={() => void send(async () => { await api.takeFromPackage(place.id, id); return api.visit(place.id, id); }, { kind: 'done', title: 'Taken from the package', text: 'This visit needs no bill.' })} />}
                        </Card>
                    )}
                    {data.steps && <Card title={data.steps.next ? `Next: ${data.steps.next}` : 'All steps are done'} note={`${data.steps.who ? `${data.steps.who}. ` : ''}${data.steps.done} of ${data.steps.of} steps`}><Button quiet={!data.steps.next} icon={ListOrdered} label="Open the steps" onPress={() => router.push({ pathname: '/steps', params: { id: v.id } })} /></Card>}
                    {cancelling && (
                        <Card title="Cancel this visit?" note="The time becomes free for somebody else.">
                            <Field label="Reason" value={reason} onChangeText={setReason} autoComplete="off" />
                            <Button icon={Ban} label="Yes, cancel the visit" busy={working} onPress={() => void send(() => api.cancelVisit(place.id, id, reason), { kind: 'done', title: 'The visit is cancelled', text: 'The time is free again. The waiting list is on the website.' })} />
                            <Button quiet label="Keep it" onPress={() => setCancelling(false)} />
                        </Card>
                    )}
                    {home.can.care && <Button quiet icon={HeartPulse} label="Vitals and treatment" onPress={() => router.push({ pathname: '/care', params: { patient: v.patientId } })} />}
                    {v.video && home.can.online && v.state !== 'cancelled' && <Button icon={Video} label={home.can.notes ? 'Open the online room' : 'Online visits'} onPress={() => (home.can.notes ? router.push({ pathname: '/room', params: { id: v.id } }) : router.push('/online'))} />}
                    {v.unchecked && <Card title="Check who this is" note="Booked online. Nobody has looked at an ID yet."><Button icon={IdCard} label="Check now" onPress={() => router.push({ pathname: '/patient', params: { id: v.patientId } })} /></Card>}
                    {data.form?.filled && <Card title="Written by the patient" note={data.form.health ? 'Before the visit. Ask again before you rely on it.' : 'The doctor or nurse can read it.'}>{data.form.health && (Object.keys(healthQuestions) as (keyof Health)[]).map((k) => <View key={k} accessible><T look="mute">{healthQuestions[k].title}</T><T look="strong">{data.form!.health![k] || 'Left empty. Please ask.'}</T></View>)}</Card>}
                    <Card title="Details">{rows.filter(([, t]) => t).map(([k, t]) => <View key={k} accessible style={{ flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'space-between', columnGap: 14 }}><T look="mute">{k}</T><T look="strong">{t}</T></View>)}</Card>
                    {home.can.book && v.state === 'booked' && <Button quiet icon={CalendarClock} label="Move" onPress={() => router.push({ pathname: '/book', params: { patient: v.patientId, visit: v.id, service: v.serviceId } })} />}
                    {home.can.book && v.state === 'booked' && !cancelling && <Button quiet icon={Ban} label="Cancel the visit" onPress={() => setCancelling(true)} />}
                    {home.can.book && v.next.filter((s) => s !== forward).map((s) => <Button key={s} quiet busy={working} label={s === 'missed' ? visitSteps.missed : `Step back: ${visitSteps[s].toLowerCase()}`} onPress={() => step(s)} />)}
                    <Button quiet icon={CalendarDays} label="Diary of this day" onPress={() => router.replace({ pathname: '/diary', params: { day: v.day } })} />
                </>
            )}
        </Screen>
    );
}
