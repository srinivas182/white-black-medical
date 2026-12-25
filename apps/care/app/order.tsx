import { payTitle, reasonTitle, returnTitle } from '@bwm/domain/order';
import { Button, Card, Field, Panel, Screen, T, useLoad, useSession } from '@bwm/mobile';
import { Ban, ClipboardList, PackageCheck, Phone } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { Linking, View } from 'react-native';
import { OrderTags } from '../buying';
import { day, money } from '../patient-words';
import { useStep } from '../step';
import { useRefused, useWork } from '../work';

export default function Order() {
    const { id = '' } = useLocalSearchParams<{ id: string }>();
    return <One key={id} id={id} />;
}

function One({ id }: { id: string }) {
    const { place } = useWork();
    const { api } = useSession();
    const router = useRouter();
    const { data, setData, message, busy, again } = useLoad((a) => a.order(place.id, id), useRefused());
    const { told, working, errors, step } = useStep();
    const [why, setWhy] = useState<string | null>(null);
    const o = data?.order;
    if (!o) return <Screen under={place.name} title="Order" message={message} busy={busy} again={again}>{null}</Screen>;
    return (
        <Screen under={o.vendor} title={`Order ${o.number}`} message={told ?? message} busy={busy} again={again}>
            <Panel>
                <OrderTags o={o} />
                <T look="title">{money(o.total)}</T>
                <T>{o.answerBy ? `The vendor answers until ${o.answerBy}.` : o.stage !== 'received' && o.deliverBy ? `There at the latest on ${day(o.deliverBy)}.${o.carrier ? ` With ${o.carrier}.` : ''}` : o.reason ?? payTitle(o.way)}</T>
                {o.may.receive && <Button icon={PackageCheck} label="It is here" busy={working} onPress={() => void step(() => api.receiveOrder(place.id, id), { kind: 'done', title: 'It arrived', text: 'Open it today. If something is broken or missing, say it on the website.' }).then((now) => now && setData(now))} />}
                {place && o.may.cancel && why === null && <Button quiet icon={Ban} label="Cancel free" onPress={() => setWhy('')} />}
            </Panel>
            {why !== null && o.may.cancel && <Card title="Why do you cancel?" note={o.may.cancelWhy ?? undefined}><Field label="The vendor can read it" value={why} onChangeText={setWhy} error={errors.reason} maxLength={300} autoComplete="off" /><Button icon={Ban} label="Cancel the order" busy={working} onPress={() => void step(() => api.cancelOrder(place.id, id, why), { kind: 'done', title: 'Cancelled', text: 'The vendor gets a message.' }).then((now) => { if (now) { setData(now); setWhy(null); } })} /><Button quiet label="Back" onPress={() => setWhy(null)} /></Card>}
            <Card title="Goods">{o.lines.map((l) => <View key={l.id}><T look="head">{l.name}</T><T look="mute">{`${l.amount} × ${money(l.price)}, ${l.unit}${l.batch ? `, batch ${l.batch}` : ''}`}</T></View>)}</Card>
            {o.toPay > 0 && ['accepted', 'on_way', 'received'].includes(o.stage) && <Card title={`To pay: ${money(o.toPay)}`} note={payTitle(o.way)}><T>{o.payBy ? `Until ${day(o.payBy)}. ` : ''}The bank account of the vendor stands on the website.</T></Card>}
            {o.returns.map((r) => <Card key={r.id} title={reasonTitle(r.reason)} note={returnTitle(r.stage)}><T>{r.judge ?? r.how ?? r.answer ?? r.words}</T></Card>)}
            <Button quiet icon={Phone} label={`Call ${o.contact.name}`} onPress={() => void Linking.openURL(`tel:${o.contact.phone}`)} />
            <Card title="What happened">{o.events.map((e) => <View key={e.id}><T><T look="strong">{e.actor}</T> {e.text}</T><T look="mute">{e.at}</T></View>)}</Card>
            <Button quiet icon={ClipboardList} label="All orders" onPress={() => router.navigate('/orders')} />
        </Screen>
    );
}
