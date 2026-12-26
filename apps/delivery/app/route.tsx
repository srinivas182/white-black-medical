import { coldWords, notGivenTitle, type DrivingDay, type Stop as Door } from '@bwm/domain/delivery';
import { Button, Card, Field, Panel, Screen, T, useSession } from '@bwm/mobile';
import { ArrowDown, ArrowUp, Check, MapPin, Navigation, Truck, Undo2 } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';
import { openMap } from '../map';
import { Scan } from '@bwm/mobile/scan';
import { useStep } from '../step';
import { useSteps } from '../steps';
import { Row, Stop, Tag } from '../tag';
import { useKept, useWork } from '../work';
import { boxes, by, money, shortDay } from '../words';

export default function Route() {
    const { place, home } = useWork();
    const { api } = useSession();
    const router = useRouter();
    const { data, setData, offline, message, busy, again } = useKept<{ route: DrivingDay }>('route', () => api.drivingDay(place.id));
    const { told, setTold, working, step } = useStep();
    const { waiting } = useSteps();
    const [label, setLabel] = useState('');
    const [warm, setWarm] = useState('');
    const r = data?.route;
    if (!r) return <Screen under={place.branch} title="Route" message={message} busy={busy} again={again}>{null}</Screen>;
    // Finished on this phone, but the server does not know it yet.
    const sent = new Set(waiting.map((s) => s.path.split('/')[1]));
    const stops = r.stops.filter((s) => !sent.has(s.id));
    const van = stops.filter((s) => !s.away);
    const road = stops.filter((s) => s.away);
    const load = async (text: string) => {
        const found = r.toLoad.find((b) => String(b.number) === text.replace(/^\s*BW/i, '').split('/')[0]!.trim());
        if (found?.cold && !warm) { setTold({ kind: 'stopped', title: 'This one is cold', text: 'Read the thermometer in the box and type the number.' }); setLabel(text); return; }
        const now = await step(() => api.loadBox(place.id, text, warm || null), { kind: 'done', title: 'It is in the van', text: 'Take the next one, or leave.' });
        if (now) { setData(now); setLabel(''); setWarm(''); }
    };
    const move = async (s: Door, by: -1 | 1) => {
        const at = road.indexOf(s); const other = road[at + by];
        if (!other) return;
        const next = road.map((x) => (x === s ? other : x === other ? s : x));
        setData({ route: { ...r, stops: [...van, ...next] } });
        if (!offline) void step(() => api.sortStops(place.id, next.map((x) => x.id)));
    };
    const go = async () => {
        const now = await step(() => api.leaveNow(place.id));
        if (!now) { void again(); return; }
        setData({ route: now.route });
        setTold(now.stay.length > 0 ? { kind: 'stopped', title: 'Something stays here', text: now.stay.join(' ') } : { kind: 'done', title: 'Drive safely', text: 'Each centre has got a code. They tell it to you at the door.' });
    };
    const first = road[0];
    return (
        <Screen under={place.branch} title="Route" message={told ?? message} busy={busy} again={again}>
            <Panel>
                <T look="title">{road.length > 0 ? `${road.length} ${road.length === 1 ? 'stop' : 'stops'} to go` : van.length > 0 ? `${van.length} in the van` : r.toLoad.length > 0 ? 'Load the van' : 'Nothing to drive now'}</T>
                <T style={{ fontSize: 18 }}>{first ? `Next: ${first.centre}` : van.length > 0 ? 'Leave when all is in. Then each centre gets its code.' : r.toLoad.length > 0 ? 'Scan each box, or type its number.' : 'What the warehouse has packed comes here.'}</T>
                {first && <Button icon={MapPin} label="I am at the next stop" onPress={() => router.push({ pathname: '/stop', params: { id: first.id } })} />}
                {!first && van.length > 0 && <Button icon={Truck} label="I leave now" busy={working} onPress={() => void go()} />}
            </Panel>
            {road.map((s, n) => (
                <Card key={s.id}>
                    <View style={{ flexDirection: 'row', gap: 10, alignItems: 'center' }}><View style={{ flex: 1 }}><T look="head" style={{ fontSize: 21 }}>{`${n + 1}. ${s.centre}`}</T><T>{s.address}</T></View></View>
                    {s.stop && <Stop words={s.stop} />}
                    <Row><Tag area="store" words={boxes(s.boxes)} />{s.collect !== null && <Tag area="money" words={`Collect ${money(s.collect)}`} />}{s.cold && <Tag area="control" words="Cold" />}{s.trips > 1 && <Tag area="support" words={`Trip ${s.trips}`} />}</Row>
                    <Button quiet icon={MapPin} label={`Open the stop at ${s.centre}`} onPress={() => router.push({ pathname: '/stop', params: { id: s.id } })} />
                    <Button quiet icon={Navigation} label="Show the way" onPress={() => openMap(s.address)} />
                    {road.length > 1 && <View style={{ flexDirection: 'row', gap: 9 }}>{n > 0 && <View style={{ flex: 1 }}><Button quiet icon={ArrowUp} label="Earlier" onPress={() => void move(s, -1)} /></View>}{n < road.length - 1 && <View style={{ flex: 1 }}><Button quiet icon={ArrowDown} label="Later" onPress={() => void move(s, 1)} /></View>}</View>}
                </Card>
            ))}
            {van.length > 0 && <Card title="In the van">{van.map((s) => <View key={s.id} style={{ gap: 8 }}><T look="head">{`BW${s.number}, ${s.centre}`}</T><T look="mute">{`${boxes(s.boxes)}. ${by(s.until)}`}</T><Button quiet icon={Undo2} label={`Take out BW${s.number}`} busy={working} onPress={() => void step(() => api.unloadBox(place.id, s.id)).then((now) => now && setData(now))} /></View>)}{first && <Button icon={Truck} label="Leave with these too" busy={working} onPress={() => void go()} />}</Card>}
            {home.new && !offline && r.toLoad.length > 0 && <Card title="Into the van" note="Scan the label, or type the number on the box">
                {r.toLoad.some((b) => b.cold) && <Field label="Temperature in the box, only for cold goods" value={warm} onChangeText={setWarm} keyboardType="numbers-and-punctuation" maxLength={5} placeholder={coldWords} />}
                <Scan label="Number on the box" hint="BW1024" value={label} onChange={setLabel} onCode={(c) => void load(c)} />
                <Button icon={Check} label="Put it into the van" busy={working} onPress={() => void load(label)} />
                {r.toLoad.map((b) => <View key={b.id}><T look="head">{`BW${b.number}, ${b.centre}`}</T><T look="mute">{[boxes(b.boxes), ...(b.cold ? ['keep cold'] : []), b.mine ? 'planned for you' : 'any driver', ...(b.day ? [shortDay(b.day)] : [])].join(', ')}</T></View>)}
            </Card>}
            {(r.done.length > 0 || sent.size > 0) && <Card title="Done today">
                {waiting.filter((s) => s.path.startsWith('stops/')).map((s) => <View key={s.key} style={{ gap: 5 }}><T look="head">{s.title}</T><Tag area="control" words="Waits for internet" /></View>)}
                {r.done.map((d) => <View key={d.id} style={{ gap: 5 }}><T look="head">{`${d.at ?? ''} ${d.centre}`}</T><Tag area={d.given ? (d.proof === 'wait' ? 'day' : 'money') : 'support'} words={d.given ? (d.proof === 'wait' ? 'The centre has to say yes' : 'Handed over') : notGivenTitle(d.why ?? '')} /></View>)}
            </Card>}
            {r.cash > 0 && <Card title={`${money(r.cash)} cash with you`}><T>Give it to the office. It goes to the vendor, never to somebody else.</T></Card>}
        </Screen>
    );
}
