import type { Message } from '@bwm/api';
import { coldWords, isCold, type PickFile, type PickItem } from '@bwm/domain/delivery';
import { Button, Card, Field, Panel, Screen, T, useLoad, useSession } from '@bwm/mobile';
import { ListChecks, PackageCheck, PackageX, Undo2 } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { Image, View } from 'react-native';
import { Scan } from '@bwm/mobile/scan';
import { useStep } from '../step';
import { Row, Tag } from '../tag';
import { boxes, by, day } from '../words';
import { useWork } from '../work';

export default function Pick() {
    const { id = '' } = useLocalSearchParams<{ id: string }>();
    return <One key={id} id={id} />;
}

/** One product: where to look, then the scan. The server knows the right batch. */
function Item({ i, first, busy, onScan, onShort }: { i: PickItem; /** The one to take now. */ first: boolean; busy: boolean; onScan: (code: string, amount: string) => Promise<boolean>; onShort: (there: string) => Promise<boolean> }) {
    const { api } = useSession();
    const [code, setCode] = useState('');
    const [amount, setAmount] = useState(String(i.amount - i.found));
    const [short, setShort] = useState<string | null>(null);
    const left = i.amount - i.found;
    const go = async (text: string) => { if (await onScan(text, i.machine ? '' : amount)) setCode(''); };
    const photo = i.photo ? api.picture(i.photo) : undefined;
    return (
        <Card>
            <View style={{ flexDirection: 'row', gap: 13, alignItems: 'center' }}>
                {photo && <Image source={{ uri: photo }} style={{ width: 72, height: 72, borderRadius: 16 }} resizeMode="cover" accessibilityElementsHidden importantForAccessibility="no" />}
                <View style={{ flex: 1 }}><T look="head">{i.name}</T><T look="mute">{`${i.unit}${i.code ? `, code ${i.code}` : ''}`}</T></View>
            </View>
            <Row><Tag area={left === 0 ? 'money' : 'day'} words={left === 0 ? `All ${i.amount} are here` : i.found > 0 ? `${i.found} of ${i.amount}` : `Take ${i.amount}`} />{i.batch !== '' && <Tag area="centres" words={`Batch ${i.batch}`} />}{i.ends && <Tag area="support" words={`Ends ${day(i.ends)}`} />}</Row>
            {i.serials.length > 0 && <T>{`Serial numbers: ${i.serials.join(', ')}`}</T>}
            {left > 0 && short === null && <>
                {!i.machine && i.amount > 1 && <Field label="How many do you have?" value={amount} onChangeText={(t) => setAmount(t.replace(/\D/g, ''))} keyboardType="number-pad" maxLength={6} />}
                <Scan label={i.machine ? 'Serial number of the machine' : i.batch ? `Batch on the box of ${i.name}` : `Batch of ${i.name}`} hint={i.machine ? 'SN on the plate' : 'LOT on the box'} value={code} onChange={setCode} onCode={(c) => void go(c)} />
                <Button quiet={!first} icon={ListChecks} label={i.machine ? 'This machine goes in' : i.batch ? `Batch ${i.batch} goes in` : `Goes in: ${i.name}`} busy={busy} onPress={() => void go(code)} />
                {i.counted && <Button quiet icon={PackageX} label="Not enough on the shelf" onPress={() => setShort('')} />}
            </>}
            {short !== null && <>
                <Field label={`How many of the ${i.amount} did you find?`} value={short} onChangeText={(t) => setShort(t.replace(/\D/g, ''))} keyboardType="number-pad" maxLength={6} />
                <T look="mute">The book is corrected with your name. We look for another batch at once.</T>
                <Button label="Correct the book" busy={busy} onPress={() => void onShort(short || '0').then((ok) => ok && setShort(null))} />
                <Button quiet label="Back" onPress={() => setShort(null)} />
            </>}
        </Card>
    );
}

function One({ id }: { id: string }) {
    const { place, leave, look } = useWork();
    const { api } = useSession();
    const router = useRouter();
    const { data, setData, message, busy, again } = useLoad((a) => a.pick(place.id, id), (e) => { if (e.status !== 404) return false; leave(); return true; });
    const { told, working, errors, step } = useStep();
    const [count, setCount] = useState('1');
    const [warm, setWarm] = useState('');
    const p: PickFile | undefined = data?.pick;
    if (!p) return <Screen under={place.branch} title="Pick" message={message} busy={busy} again={again}>{null}</Screen>;
    const send = async (which: 'scan' | 'short' | 'pack' | 'again', said: object, done?: Message) => { const r = await step(() => api.pickStep(place.id, id, which, said), done); if (r) setData(r); else if (which === 'short') void again(); return r !== null; };
    const left = p.items.filter((i) => i.found < i.amount);
    const ready = [...left, ...p.items.filter((i) => i.found >= i.amount)];
    if (p.stage !== 'pick') {
        return (
            <Screen under={p.centre} title={`Order ${p.number}`} message={told ?? message} busy={busy} again={again}>
                <Panel><T look="title">Write this on each box</T><T look="title" style={{ fontSize: 48, lineHeight: 56 }}>{p.label}</T><T style={{ fontSize: 18 }}>{`${boxes(p.boxes)}. The office can also print labels.`}</T></Panel>
                {p.cold && <Card title="Keep it cold"><T>{`Put it into the fridge until the driver comes: ${coldWords}.`}</T></Card>}
                <Button icon={ListChecks} label="Next order" onPress={() => { void look(); router.replace('/picks'); }} />
                {p.stage === 'packed' && <Button quiet icon={Undo2} label="Open the boxes again" busy={working} onPress={() => void send('again', {})} />}
            </Screen>
        );
    }
    return (
        <Screen under={p.centre} title={`Order ${p.number}`} message={told ?? message ?? (p.problem ? { kind: 'stopped', title: 'Look first', text: p.problem } : null)} busy={busy} again={again}>
            <Panel><T look="title">{left.length === 0 ? 'All of it is here' : `${left.length} of ${p.items.length} still to find`}</T><T style={{ fontSize: 18 }}>{`${by(p.until)}. What ends first goes first.`}</T></Panel>
            {left.length === 0 && <Card title="Close the boxes">
                <Field label="How many boxes?" value={count} onChangeText={(t) => setCount(t.replace(/\D/g, ''))} error={errors.boxes} keyboardType="number-pad" maxLength={3} />
                {p.cold && <Field label="Temperature in the box, °C" value={warm} onChangeText={setWarm} error={errors.degrees ?? (warm && !isCold(warm) ? `It has to be ${coldWords}` : undefined)} keyboardType="numbers-and-punctuation" maxLength={5} placeholder="4,5" />}
                <Button icon={PackageCheck} label="It is packed" busy={working} onPress={() => void send('pack', { boxes: count, degrees: p.cold ? warm : null })} />
            </Card>}
            {ready.map((i) => <Item key={`${i.id}-${i.found}`} i={i} first={i.id === left[0]?.id} busy={working} onScan={(code, amount) => send('scan', { item: i.id, code, amount: amount || null })} onShort={(there) => send('short', { item: i.id, there }, { kind: 'done', title: 'The book is right again', text: 'Here is the new list.' })} />)}
        </Screen>
    );
}
