import { ApiError, type Message, type QueueInside, type QueueNow } from '@bwm/api';
import { areas, ink } from '@bwm/design';
import { urgencies, type Urgency } from '@bwm/domain/queue';
import { Button, Card, Chips, Columns, Panel, Screen, T, Tiles, useLoad, useSession } from '@bwm/mobile';
import { BellRing, Clock, DoorOpen, Hourglass, Plus, Siren, Stethoscope } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { Pressable, View } from 'react-native';
import { UrgentChoice, urgentLooks } from '../urgent';
import { useRefused, useWork } from '../work';

type Waiting = QueueNow['waiting'][number];
const min = (n: number) => (n < 60 ? `${n} min` : `${Math.floor(n / 60)} h ${n % 60} min`);

export default function Queue() {
    const { given } = useLocalSearchParams<{ given?: string }>();
    return <Live key={given ?? ''} given={given} />;
}

function Live({ given }: { given?: string }) {
    const { place, home } = useWork();
    const { api, signOut } = useSession();
    const router = useRouter();
    const refused = useRefused();
    const { data, setData, message, busy, again } = useLoad((a) => a.queue(place.id), refused);
    const [told, setTold] = useState<Message | null>(given ? { kind: 'done', title: `Number ${given}`, text: 'Tell the patient this number. It shows on the screen when it is called.' } : null);
    const [room, setRoom] = useState('');
    const [open, setOpen] = useState<{ id: string; urgency: Urgency; because: string } | null>(null);
    const [working, setWorking] = useState(false);
    const [all, setAll] = useState(false);
    const look = useRef(again);
    const still = useRef(true);
    useEffect(() => { look.current = again; still.current = !working; });
    useEffect(() => { const timer = setInterval(() => { if (still.current) void look.current(); }, 10_000); return () => clearInterval(timer); }, []);

    const send = async (work: () => Promise<QueueNow>, after?: Message) => {
        setWorking(true); setTold(null);
        try { setData(await work()); setOpen(null); setTold(after ?? null); } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else if (!refused(e)) { setTold(e.shown); if (e.status === 409) await again(); }
        } finally { setWorking(false); }
    };
    if (!data) return <Screen under={place.name} title="Queue" message={message} busy={busy} again={again}>{null}</Screen>;

    const works = data.people.some((p) => p.id === home.me.id);
    const forMe = data.waiting.filter((w) => w.anyone || w.personId === home.me.id);
    const shown = works && !all ? forMe : data.waiting;
    const next = shown[0];
    const free = data.rooms.filter((r) => !r.who);
    const to = free.find((r) => r.id === room) ?? free[0];
    const full = data.rooms.length > 0 && !to;
    const call = (w: Waiting) => void send(() => api.callPlace(place.id, w.id, to?.id ?? null), { kind: 'done', title: `Number ${w.number} is called`, text: to ? `Into ${to.name}.` : 'The screen shows your name.' });
    const done = (w: QueueInside) => void send(async () => { await api.stepVisit(place.id, w.visit, 'done'); return api.queue(place.id); });
    const n = data.numbers;
    const inside = [...data.rooms.flatMap((r) => (r.who ? [{ name: r.name, who: r.who }] : [])), ...data.elsewhere.map((who) => ({ name: who.person, who }))];
    return (
        <Screen under={place.name} title="Queue" message={told ?? message} busy={busy} again={again}>
            {data.waiting.filter((w) => w.urgency === 'now').map((w) => <View key={w.id} accessibilityRole="alert" style={{ flexDirection: 'row', alignItems: 'center', gap: 11, backgroundColor: '#fde7ea', borderRadius: 22, padding: 15 }}><Siren size={25} color="#c81c37" /><T look="head" style={{ flex: 1 }}>{w.patient} ({w.number}) needs help now.</T></View>)}
            <Panel>
                <T look="title">{next ? `Next: ${next.number}, ${next.patient}` : data.waiting.length ? 'Nobody waits for you' : 'Nobody is waiting'}</T>
                <T style={{ fontSize: 18 }}>{next ? `${next.service}. Waits ${min(next.waited)}${next.booked ? `, booked at ${next.booked}` : ', no appointment'}.` : 'Who arrives gets a number and shows here.'}</T>
                {next && data.rooms.length > 0 && (full ? <T look="strong">All rooms are in use.</T> : <Chips name="Into" options={Object.fromEntries(free.map((r) => [r.id, r.name]))} value={to?.id ?? ''} onChange={setRoom} />)}
                {next && !full && <Button icon={BellRing} label={`Call number ${next.number}`} busy={working} onPress={() => call(next)} />}
                <Button quiet={!!next} icon={Plus} label={next ? 'Somebody else is here' : 'Somebody is here'} onPress={() => router.push('/patients')} />
            </Panel>
            {inside.map(({ name, who }) => (
                <View key={who.id} style={{ gap: 9, borderRadius: 24, padding: 15, backgroundColor: areas.support.tint }}>
                    <View style={{ flexDirection: 'row', gap: 9, alignItems: 'center' }}><DoorOpen size={22} color={areas.support.base} /><T look="head" style={{ flex: 1 }}>{name}: {who.number}, {who.patient}</T></View>
                    <T look={who.inside > who.planned ? 'strong' : 'mute'}>{min(who.inside)} inside{who.inside > who.planned ? `, planned ${who.planned}` : ''}. {who.person}</T>
                    <Button label={`Visit of ${who.patient} is done`} busy={working} onPress={() => done(who)} />
                    <View style={{ flexDirection: 'row', gap: 9 }}><View style={{ flex: 1 }}><Button quiet label="Call again" busy={working} onPress={() => void send(() => api.callAgain(place.id, who.id), { kind: 'done', title: 'Called again', text: 'The number is on the screen once more.' })} /></View><View style={{ flex: 1 }}><Button quiet label="Not there" busy={working} onPress={() => void send(() => api.notThere(place.id, who.id), { kind: 'done', title: 'Back in the queue', text: 'The person keeps the number.' })} /></View></View>
                </View>
            ))}
            <T look="head" style={{ fontSize: 21 }}>Waiting</T>
            {works && data.waiting.length > forMe.length && <Button quiet label={all ? 'Only for me' : 'Show everybody'} onPress={() => setAll(!all)} />}
            {shown.length === 0 && <T>Nobody.</T>}
            {shown.map((w) => {
                const [area, Icon] = urgentLooks[w.urgency];
                const c = areas[area];
                const mine = open?.id === w.id ? open : null;
                return (
                    <View key={w.id} style={{ gap: 11, borderRadius: 22, borderWidth: 1.5, padding: 13, borderColor: w.urgency === 'normal' ? ink.line : c.light, backgroundColor: w.urgency === 'normal' ? '#fff' : c.tint }}>
                        <Pressable accessibilityRole="button" accessibilityLabel={`Open the visit of ${w.patient}`} onPress={() => router.push({ pathname: '/visit', params: { id: w.visit } })} style={{ flexDirection: 'row', gap: 13 }}>
                            <View style={{ alignSelf: 'flex-start', minWidth: 58, alignItems: 'center', borderRadius: 16, paddingVertical: 10, backgroundColor: w.urgency === 'normal' ? c.tint : '#fff' }}><T look="number" style={{ color: c.ink }}>{w.number}</T></View>
                            <View style={{ flex: 1, gap: 2 }}>
                                <T look="head">{w.patient}</T>
                                {w.urgency !== 'normal' && <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6 }}><Icon size={18} color={c.ink} /><T look="strong" style={{ color: c.ink, flex: 1 }}>{urgencies[w.urgency]}: {w.because}</T></View>}
                                {w.unchecked && <T look="strong">Check who this is</T>}
                                <T look="mute">Waits {min(w.waited)}{w.booked ? `, booked ${w.booked}` : ', no appointment'}. {w.anyone ? 'Anybody' : w.person}</T>
                                {w.skipped > 0 && <T look="mute">Was not there {w.skipped === 1 ? 'once' : `${w.skipped} times`}</T>}
                            </View>
                        </Pressable>
                        {mine ? (
                            <>
                                <UrgentChoice urgency={mine.urgency} because={mine.because} onChange={(change) => setOpen({ ...mine, ...change })} />
                                <Button label="Change the queue" busy={working} onPress={() => void send(() => api.setUrgent(place.id, w.id, mine.urgency, mine.because), { kind: 'done', title: 'The queue is changed', text: 'It is in the log, with your reason.' })} />
                                <Button quiet label="Back" onPress={() => setOpen(null)} />
                            </>
                        ) : (
                            <View style={{ flexDirection: 'row', gap: 9 }}><View style={{ flex: 1 }}><Button quiet icon={Siren} label="Urgent" onPress={() => setOpen({ id: w.id, urgency: w.urgency === 'normal' ? 'soon' : w.urgency, because: w.because ?? '' })} /></View>{!full && <View style={{ flex: 1 }}><Button quiet icon={BellRing} label={`Call ${w.number}`} busy={working} onPress={() => call(w)} /></View>}</View>
                        )}
                    </View>
                );
            })}
            <Tiles tiles={[
                { area: 'day', icon: Hourglass, value: String(n.waiting), label: 'Waiting now', note: n.waiting ? `Longest ${min(n.longest)}` : 'Nobody' },
                { area: 'store', icon: Siren, value: String(n.urgent), label: 'Cannot wait', note: n.urgent ? 'They go first' : 'All in order' },
                { area: 'control', icon: Clock, value: n.average === null ? 'None yet' : min(n.average), label: 'Average wait', note: 'Today, until called' },
                { area: 'money', icon: Stethoscope, value: String(n.seen), label: 'Seen today', note: `${n.walkIns} without appointment` },
            ]} />
            <Card title="When do people come?" note="People who arrived, per hour today"><Columns labels={data.hours.labels.map((l) => l.slice(0, 2))} values={data.hours.came} name="people" /></Card>
        </Screen>
    );
}
