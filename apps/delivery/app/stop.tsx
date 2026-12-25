import type { Message } from '@bwm/api';
import { coldWords, isCold, notGiven, type DrivingDay, type Fault, type Stop as Door, type StopItem } from '@bwm/domain/delivery';
import { Button, Card, Chips, Field, Panel, Screen, T, useSession } from '@bwm/mobile';
import { Check, Navigation, PackageX, Phone, Undo2 } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';
import { call, openMap } from '../map';
import { CodeField, PhotoField, SpotField } from '../proof';
import type { Spot } from '../spot';
import { useStep } from '../step';
import { useSteps } from '../steps';
import { Row, Stop, Tag } from '../tag';
import { useKept, useWork } from '../work';
import { boxes, money } from '../words';

export default function StopPage() {
    const { id = '' } = useLocalSearchParams<{ id: string }>();
    return <Load key={id} id={id} />;
}

function Load({ id }: { id: string }) {
    const { place } = useWork();
    const { api } = useSession();
    const { waiting } = useSteps();
    const router = useRouter();
    const { data, setData, message, busy, again } = useKept<{ route: DrivingDay }>('route', () => api.drivingDay(place.id));
    const stop = data?.route.stops.find((s) => s.id === id);
    const kept = waiting.some((s) => s.path.startsWith(`stops/${id}/`));
    if (!stop || kept || !stop.away) return <Screen under={place.branch} title="Stop" message={message} busy={busy} again={again}>{(data || kept) && <><Panel><T look="title">This stop is finished</T></Panel><Button label="Back to the route" onPress={() => router.replace('/route')} /></>}</Screen>;
    return <One s={stop} onRoute={(route) => setData({ route })} message={message} />;
}

/** All pieces are there, or say what is not. */
function Pieces({ i, given, fault, error, onGiven, onFault }: { i: StopItem; given: number; fault?: Fault; error?: string; onGiven: (n: number) => void; onFault: (f: Fault) => void }) {
    const [open, setOpen] = useState(false);
    return (
        <View style={{ gap: 9 }}>
            <T look="head">{`${i.amount} × ${i.name}`}</T><T look="mute">{`${i.unit}${i.serials.length ? `, serial ${i.serials.join(', ')}` : ''}`}</T>
            {!open ? <Button quiet label={`Not all good: ${i.name}`} onPress={() => setOpen(true)} /> : <>
                <Field label={`How many of the ${i.amount} are good?`} value={String(given)} onChangeText={(t) => onGiven(Math.min(i.amount, Number(t.replace(/\D/g, '') || 0)))} keyboardType="number-pad" maxLength={6} />
                {given < i.amount && <Chips<Fault> name={`What about the other ${i.amount - given}?`} options={{ missing: 'Missing', broken: 'Broken' }} value={fault ?? ''} error={error} onChange={onFault} />}
            </>}
        </View>
    );
}

function One({ s, onRoute, message }: { s: Door; onRoute: (r: DrivingDay) => void; message: Message | null }) {
    const { place, home, look } = useWork();
    const router = useRouter();
    const { send } = useSteps();
    const { told, setTold, working, errors, step, fixed } = useStep();
    const [back, setBack] = useState(false);
    const [given, setGiven] = useState<Record<string, number>>({});
    const [faults, setFaults] = useState<Record<string, Fault>>({});
    const [name, setName] = useState('');
    const [code, setCode] = useState('');
    const [photo, setPhoto] = useState<string | null>(null);
    const [spot, setSpot] = useState<Spot | null>(null);
    const [paid, setPaid] = useState('');
    const [warm, setWarm] = useState('');
    const [why, setWhy] = useState('');
    const [words, setWords] = useState('');
    const good = (i: StopItem) => given[i.id] ?? i.amount;
    const short = s.items.some((i) => good(i) < i.amount);
    const stop = (title: string, text: string) => setTold({ kind: 'stopped', title, text });

    const finish = async (path: string, title: string, said: Parameters<typeof send>[0]['said']) => {
        const done = await step(() => send({ crew: place.id, path: `stops/${s.id}/${path}`, title, said, photo }));
        if (!done) return;
        const answer = done.answer as { route?: DrivingDay } | null;
        if (answer?.route) { onRoute(answer.route); void look(); }
        router.replace('/route');
    };
    const hand = () => {
        // The phone says no by itself where it can: at the door there may be no internet.
        if (!name.trim()) return stop('Who took it?', 'Type the name of the person in front of you.');
        if (s.items.every((i) => good(i) === 0)) return stop('Nothing is handed over', 'Choose "I could not hand it over".');
        if (s.items.some((i) => good(i) < i.amount && !faults[i.id])) return stop('What is wrong?', 'Say if it is missing or broken.');
        if (s.cold && !isCold(warm)) return stop(warm ? 'Do not hand it over' : 'Read the thermometer', warm ? `It has to be ${coldWords} in the box. Bring it back, and call the office.` : `Type the temperature in the box. It has to be ${coldWords}.`);
        if (s.collect !== null && !paid) return stop('Did they pay?', `${money(s.collect)} is to pay now.`);
        if (code.length !== 6 && !photo) return stop('A code, or a photo', 'Ask for the 6 numbers that the centre got. If they do not find them, take a photo of the goods at their place.');
        return void finish('done', `${s.centre}: handed over`, { name: name.trim(), code: code.length === 6 ? code : null, given: Object.fromEntries(s.items.map((i) => [i.id, String(good(i))])), faults: Object.fromEntries(s.items.filter((i) => good(i) < i.amount).map((i) => [i.id, faults[i.id]!])), paid: paid || null, degrees: s.cold ? warm : null, words: null, ...(spot ?? {}) });
    };

    return (
        <Screen under={`BW${s.number}`} title={s.centre} message={told ?? message}>
            <Panel>
                <T style={{ fontSize: 18 }}>{s.address}</T>
                <T look="strong">{s.person}{s.note ? `. ${s.note}` : ''}</T>
                <Row><Tag area="store" words={boxes(s.boxes)} />{s.collect !== null && <Tag area="money" words={`Collect ${money(s.collect)}`} />}{s.cold && <Tag area="control" words={`Keep ${coldWords}`} />}</Row>
                <Button quiet icon={Navigation} label="Show the way" onPress={() => openMap(s.address)} />
                <Button quiet icon={Phone} label={`Call ${s.person}`} onPress={() => call(s.phone)} />
            </Panel>
            {s.stop && <Stop words={s.stop} />}
            {!back && !s.stop && <>
                <Card title="What you hand over">{s.items.map((i) => <Pieces key={i.id} i={i} given={good(i)} fault={faults[i.id]} onGiven={(n) => setGiven({ ...given, [i.id]: n })} onFault={(f) => setFaults({ ...faults, [i.id]: f })} />)}</Card>
                {s.collect !== null && <Card title={`Collect ${money(s.collect)}`} note="For the vendor. Give a receipt."><Chips name="How did they pay?" options={{ card: 'By card', cash: 'In cash', ...(short ? { later: 'Not now, something is missing' } : {}) } as Record<string, string>} value={paid} error={errors.paid} onChange={setPaid} /></Card>}
                <Card title="Who takes it?">
                    <Field label="Name" value={name} onChangeText={(t) => { setName(t); fixed('name'); }} error={errors.name} maxLength={120} autoComplete="off" />
                    {s.cold && <Field label="Temperature in the box, °C" value={warm} onChangeText={setWarm} error={errors.degrees} keyboardType="numbers-and-punctuation" maxLength={5} placeholder="4,5" />}
                    <CodeField value={code} error={errors.code} onChange={(t) => { setCode(t); fixed('code'); }} />
                    <T look="mute">The centre got it when you left. Give them the goods first, then ask.</T>
                    <PhotoField value={photo} label={code.length === 6 ? 'Photo of the goods, if you want' : 'No code? Take a photo of the goods'} onChange={setPhoto} />
                    <T look="mute">Only the goods. No people, no papers, no screens.</T>
                    <SpotField value={spot} onChange={setSpot} />
                    <Button icon={Check} label="It is handed over" busy={working} onPress={hand} />
                </Card>
                <Button quiet icon={PackageX} label="I could not hand it over" onPress={() => { setBack(true); setTold(null); }} />
            </>}
            {(back || s.stop) && <Card title="Why does it come back?">
                <Chips name="Choose one" options={Object.fromEntries(notGiven.map((w) => [w.key, w.title]))} value={why} error={errors.why} onChange={setWhy} />
                <Field label="Anything else? If you want" value={words} onChangeText={setWords} error={errors.words} maxLength={300} autoComplete="off" />
                <PhotoField value={photo} label="Photo of the door, if you want" onChange={setPhoto} />
                <Button icon={PackageX} label="I bring it back" busy={working} onPress={() => (why ? void finish('back', `${s.centre}: comes back`, { why, words: words.trim() || null }) : stop('Say why', 'Choose one of the reasons.'))} />
                {!s.stop && <Button quiet icon={Undo2} label="Back" onPress={() => setBack(false)} />}
            </Card>}
            <Button quiet icon={Phone} label="Call the office" onPress={() => call(home.office)} />
        </Screen>
    );
}
