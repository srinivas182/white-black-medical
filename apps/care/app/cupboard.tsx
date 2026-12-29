import { newKey } from '@bwm/domain/bill';
import { amountWords, canUse, earlier, findStock, stockLook, tap, type Cupboard as Box, type CupboardStock } from '@bwm/domain/ward-stock';
import { Button, Card, Chips, Field, Panel, Screen, T, useLoad, useSession } from '@bwm/mobile';
import { Check, Hand, Minus, Plus } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';
import { box } from '../follow';
import { ScanSays, useWardScan } from '../ward-scan';
import { Scan } from '@bwm/mobile/scan';
import { scanSays } from '@bwm/domain/ward-scan';
import { day } from '../patient-words';
import { useStep } from '../step';
import { useRefused, useWork } from '../work';
import { Second, Trip } from './cupboards';

const batch = (s: CupboardStock) => `${s.batch ? `Batch ${s.batch}` : 'No batch'}${s.ends ? `, ends ${day(s.ends)}` : ''}`;

function One({ id }: { id: string }) {
    const { place, home } = useWork();
    const { api } = useSession();
    const router = useRouter();
    const { data, message, busy, again } = useLoad((a) => a.cupboard(place.id, id), useRefused());
    const { step, told, working, errors, fixed } = useStep();
    const [does, setDoes] = useState<'' | 'take' | 'count'>('');
    const [stay, setStay] = useState('');
    const [picked, setPicked] = useState<Record<string, number>>({});
    const [find, setFind] = useState('');
    const [counted, setCounted] = useState<Record<string, { found: string; why: string }>>({});
    const [key, setKey] = useState(newKey());
    const c = data?.page;
    const scans = !!home.can.wardScan && !!home.new?.includes('ward-scans');
    const { last, typed, setTyped, send, words, clear } = useWardScan({ stay: stay || null, cupboard: stay ? id : null }, (s) => {
        if (s.result === 'patient' && s.patient && c?.patients.some((p) => p.id === s.patient?.stay)) setStay(s.patient.stay);
        const of = c?.stock.find((x) => x.id === s.stock);
        if (of && scanSays(s.result).look !== 'stop') setPicked((p) => tap(p, of, 1));
    });
    const end = () => { setDoes(''); setPicked({}); setCounted({}); setStay(''); setFind(''); setKey(newKey()); clear(); void again(); };
    const who = c?.patients.find((p) => p.id === stay);
    const take = () => void step(() => api.takeItems(place.id, stay, { cupboard: id, lines: Object.entries(picked).map(([stock, amount]) => ({ stock, amount })), key }), { kind: 'done', title: 'Written down', text: 'The cupboard has counted down.' }).then((r) => { if (r) end(); });
    const count = () => void step(() => api.cupboardCount(place.id, id, { key, lines: counted }), { kind: 'done', title: 'Counted', text: 'Thank you. It stands in the book.' }).then((r) => { if (r) end(); });
    const at = (s: string) => counted[s] ?? { found: '', why: '' };
    const taking = (b: Box) => <Card title="Take for a patient" note="Tap what you hold in your hand">
        {b.patients.length === 0 ? <T>Nobody lies on this ward now.</T> : <Chips name="For whom?" options={Object.fromEntries(b.patients.map((p) => [p.id, p.place ? `${p.name}, ${p.place}` : p.name]))} value={stay} onChange={setStay} />}
        {scans && b.patients.length > 0 && <><Scan label={who ? 'Code of the box' : 'Code of the band'} value={typed} error={words} onChange={setTyped} onCode={send} />{last && <ScanSays s={last} name={who?.name} />}{last?.thing && !last.stock && scanSays(last.result).look !== 'stop' && who && <T look="strong">This batch does not stand in the book of this cupboard. Nothing was added.</T>}</>}
        {who && <>
            {b.stock.filter(canUse).length > 6 && <Field label="Find" value={find} onChangeText={setFind} />}
            {findStock(b.stock.filter(canUse), find).map((s) => { const n = picked[s.id] ?? 0; const first = n > 0 ? earlier(b.stock, s) : null; return (
                <View key={s.id} style={{ ...box, ...(n > 0 && { borderColor: '#2b4acb' }) }}><T look="head">{s.name}</T><T look="mute">{`${batch(s)}. ${s.count} ${s.unit} here`}</T>
                    {s.state === 'soon' && <T look="strong">{stockLook.soon.words}</T>}{first && <T look="strong">{`Batch ${first.batch} ends earlier. Take that one, if you can.`}</T>}
                    {n > 0 && <T look="title">{amountWords(n, s.unit)}</T>}
                    {n < s.count && <Button quiet={n > 0} icon={Plus} label="One more" about={`${s.name}, ${s.batch}`} onPress={() => setPicked(tap(picked, s, 1))} />}{n > 0 && <Button quiet icon={Minus} label="One less" about={`${s.name}, ${s.batch}`} onPress={() => setPicked(tap(picked, s, -1))} />}</View>
            ); })}
            {b.locked && <T look="strong">Locked cupboard. Somebody else has to look at each line afterwards.</T>}
            {Object.keys(picked).length > 0 && <Button icon={Check} label={`Write down for ${who.name}`} busy={working} onPress={take} />}
        </>}
        <Button quiet label="Back" onPress={() => setDoes('')} />
    </Card>;
    const counting = (b: Box) => <Card title="Count" note="Type what you see. We do not show what should be there">
        {b.stock.map((s) => { const wrong = errors[`lines.${s.id}`]; return <View key={s.id} style={box}><T look="head">{s.name}</T><T look="mute">{batch(s)}</T>
            <Field label={`Counted, in ${s.unit}`} keyboardType="number-pad" maxLength={6} value={at(s.id).found} onChangeText={(v) => { setCounted({ ...counted, [s.id]: { ...at(s.id), found: v.replace(/\D/g, '') } }); fixed(`lines.${s.id}`); }} />
            {(wrong || at(s.id).why !== '') && <Field label="Why is it different?" maxLength={200} value={at(s.id).why} error={wrong} onChangeText={(why) => setCounted({ ...counted, [s.id]: { ...at(s.id), why } })} />}</View>; })}
        {Object.values(counted).some((x) => x.found !== '') && <Button label="I have counted" busy={working} onPress={count} />}<Button quiet label="Back" onPress={() => setDoes('')} />
    </Card>;
    return (
        <Screen under={place.name} title="Cupboard" message={told ?? message} busy={busy && !c} again={again}>
            {c && <>
                <Panel area="centres"><T look="title">{c.name}</T><T>{`${c.ward}${c.locked ? '. Locked, each line needs two names' : ''}`}</T></Panel>
                {does === 'take' && taking(c)}{does === 'count' && counting(c)}
                {does === '' && <>
                    {c.can.use && c.stock.length > 0 && <><Button icon={Hand} label="Take for a patient" onPress={() => setDoes('take')} /><Button quiet label="Count" onPress={() => setDoes('count')} /></>}
                    {c.receive.length > 0 && <Card title="To receive">{c.receive.map((t) => <Trip key={t.id} t={t} onDone={() => void again()} />)}</Card>}
                    {c.seconds.length > 0 && <Card title="Second name">{c.seconds.map((m) => <Second key={m.id} m={m} onDone={() => void again()} />)}</Card>}
                    <Card title="What lies here">{c.stock.length === 0 && <T>Nothing yet.</T>}{c.stock.map((s) => <View key={s.id} style={{ ...box, ...(!canUse(s) && { borderColor: '#c81c37' }) }}><T look="head">{`${amountWords(s.count, s.unit)}, ${s.name}`}</T><T look="mute">{batch(s)}</T>{s.state !== 'good' && <T look="strong">{stockLook[s.state].words}</T>}</View>)}</Card>
                    <T look="mute">This is not the record of giving a medicine. Sending things back is done on the website.</T>
                </>}
            </>}
            {!c && message && <Button label="Try again" onPress={() => void again()} />}
            <Button quiet label="All cupboards" onPress={() => router.navigate('/cupboards')} />
        </Screen>
    );
}

export default function Cupboard() {
    const { id } = useLocalSearchParams<{ id: string }>();
    return id ? <One key={id} id={id} /> : null;
}
