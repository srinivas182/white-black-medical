import { codeWords } from '@bwm/domain/delivery';
import { payTitle, reasonTitle, returnTitle, type OfferFile, type OrderFile, type PayWayKey } from '@bwm/domain/order';
import { Button, Card, Chips, Field, Panel, Screen, T, useLoad, useSession } from '@bwm/mobile';
import { Ban, ClipboardList, PackageCheck, Phone } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { Linking, View } from 'react-native';
import { OrderTags } from '../buying';
import { day, money } from '../patient-words';
import { useStep } from '../step';
import { useRefused, useWork } from '../work';

export default function Order() {
    const { id = '', fresh } = useLocalSearchParams<{ id: string; fresh?: string }>();
    return <One key={id} id={id} fresh={fresh === 'yes'} />;
}

/** Another vendor that HQ found. Nothing moves without a yes. */
function Offer({ f, o, working, error, onYes, onNo }: { f: OfferFile; o: OrderFile; working: boolean; error?: string; onYes: (way: PayWayKey | '', understood: boolean) => void; onNo: (why: string) => void }) {
    const [way, setWay] = useState<PayWayKey | ''>(f.ways.length === 1 ? f.ways[0]! : '');
    const [read, setRead] = useState('no');
    const [why, setWhy] = useState<string | null>(null);
    if (f.stage !== 'open') return null;
    return (
        <Card title={`${f.vendor} can deliver it`} note={`Found by Black and White Medicals. Good until ${f.until}.`}>
            <T>{f.why}</T>
            {f.lines.map((l) => <View key={l.product.id}><T look="head">{`${l.amount} × ${l.product.name}`}</T><T look="mute">{`${money(l.product.price)}, ${l.product.unit}, there in ${l.product.days} days. In place of ${l.for}`}</T></View>)}
            <T look="title">{money(f.total)}</T><T look="mute">{`${o.vendor} asked ${money(o.total)}.`}</T>
            {f.may && (why === null ? <>
                <Chips name={`How do you pay ${f.vendor}?`} options={Object.fromEntries(f.ways.map((w) => [w, payTitle(w)]))} value={way} error={error} onChange={(w) => setWay(w as PayWayKey)} />
                {f.paid && <><T look="strong">{`You have paid ${o.vendor} already. That vendor has to give the money back to you. The new vendor is paid by itself. We hold no money.`}</T><Chips name="Have you read this?" options={{ no: 'Not yet', yes: 'Yes, I have read it' }} value={read} onChange={setRead} /></>}
                <Button label={`Yes, buy there for ${money(f.total)}`} busy={working} onPress={() => onYes(way, read === 'yes')} /><Button quiet label="No, thank you" onPress={() => setWhy('')} />
            </> : <><Field label="Why not? We look for something better" value={why} onChangeText={setWhy} error={error} maxLength={300} autoComplete="off" /><Button label="Stay with the first vendor" busy={working} onPress={() => onNo(why)} /><Button quiet label="Back" onPress={() => setWhy(null)} /></>)}
        </Card>
    );
}

function One({ id, fresh }: { id: string; /** It has just taken the place of a late order. */ fresh: boolean }) {
    const { place } = useWork();
    const { api } = useSession();
    const router = useRouter();
    const { data, setData, message, busy, again } = useLoad((a) => a.order(place.id, id), useRefused());
    const { told, working, errors, step } = useStep();
    const [why, setWhy] = useState<string | null>(null);
    const o = data?.order;
    if (!o) return <Screen under={place.name} title="Order" message={message} busy={busy} again={again}>{null}</Screen>;
    return (
        <Screen under={o.vendor} title={`Order ${o.number}`} message={told ?? message ?? (fresh ? { kind: 'done', title: 'The new order is out', text: 'The late one is cancelled.' } : null)} busy={busy} again={again}>
            <Panel>
                <OrderTags o={o} />
                <T look="title">{money(o.total)}</T>
                <T>{o.answerBy ? (o.late ? 'No answer yet, and the time is over. Wait a bit more, call them, or cancel free.' : `The vendor answers until ${o.answerBy}.`) : o.stage !== 'received' && o.deliverBy ? `There at the latest on ${day(o.deliverBy)}.${o.carrier ? ` With ${o.carrier}.` : ''}` : o.reason ?? payTitle(o.way)}</T>
                {o.may.receive && o.trip?.proof !== 'wait' && <Button icon={PackageCheck} label="It is here" busy={working} onPress={() => void step(() => api.receiveOrder(place.id, id), { kind: 'done', title: 'It arrived', text: 'Open it today. If something is broken or missing, say it on the website.' }).then((now) => now && setData(now))} />}
                {place && o.may.cancel && why === null && <Button quiet icon={Ban} label="Cancel free" onPress={() => setWhy('')} />}
            </Panel>
            {o.trip && <Card title={o.trip.proof === 'wait' && o.stage === 'on_way' ? 'Is it there?' : o.trip.stage === 'on_way' ? `${o.trip.driver ?? 'The driver'} is on the way` : o.trip.stage === 'done' ? 'Handed over' : 'It comes again'}>
                {o.trip.code && <><T>Tell the driver this code when the goods are in your hands. Never before, never by phone.</T><T look="title" selectable style={{ fontSize: 44, lineHeight: 52, textAlign: 'center' }}>{codeWords(o.trip.code)}</T></>}
                {o.trip.receiver && <T>{`${o.trip.receiver} took it, ${o.trip.at}.`}</T>}
                {o.trip.stage === 'back' && <T>{o.trip.why ? `${o.trip.why}. The vendor plans a new day, or calls you.` : 'The vendor plans a new day.'}</T>}
                {o.trip.short.map((s) => <T key={s.name + s.fault}>{`${s.amount} × ${s.name}: ${s.fault}`}</T>)}
                {o.trip.proof === 'wait' && o.stage === 'on_way' && <><Button icon={PackageCheck} label="Yes, it is here" busy={working} onPress={() => void step(() => api.receiveOrder(place.id, id), { kind: 'done', title: 'It arrived', text: 'Open it today. If something is broken or missing, say it on the website.' }).then((now) => now && setData(now))} /><Button quiet label="No, it is not here" busy={working} onPress={() => void step(() => api.notHere(place.id, id), { kind: 'done', title: 'The vendor knows it now', text: 'They have to call you.' }).then((now) => now && setData(now))} /></>}
            </Card>}
            {(o.machines ?? []).map((m) => <Card key={m.id} title={m.product} note={m.serial ? `Serial number ${m.serial}` : undefined}>
                <T>{m.stage === 'unsafe' ? `Do not use it. ${m.words ?? ''}` : m.stage !== 'done' ? (m.day ? `Do not use it yet. It is set up on ${day(m.day)}.` : 'Do not use it yet. The vendor plans a day.') : m.signed ? `Set up. Certificate ${m.number} is on the website.` : 'It was set up. Look at it, then sign.'}</T>
                {m.code && <><T>Your code for the technician, when it works:</T><T look="title" selectable style={{ fontSize: 36, lineHeight: 44, textAlign: 'center' }}>{codeWords(m.code)}</T></>}
                {m.stage === 'done' && !m.signed && <Button label="It works, we sign" busy={working} onPress={() => void step(() => api.signMachine(place.id, id, m.id), { kind: 'done', title: 'Signed', text: 'The certificate is complete.' }).then((now) => now && setData(now))} />}
            </Card>)}
            {o.instead && <Button quiet label={o.instead.of === 'next' ? `Now order ${o.instead.number} brings it` : `In place of order ${o.instead.number}`} onPress={() => router.push({ pathname: '/order', params: { id: o.instead!.id } })} />}
            {o.offer && !o.instead && <Offer key={o.offer.id} f={o.offer} o={o} working={working} error={errors.way ?? errors.reason}
                onYes={(way, understood) => void step(() => api.takeOffer(place.id, id, o.offer!.id, { total: o.offer!.total, way, understood }), { kind: 'done', title: 'The new order is out', text: 'The late one is cancelled.' }).then((now) => { if (now) router.replace({ pathname: '/order', params: { id: now.order.id, fresh: 'yes' } }); })}
                onNo={(reason) => void step(() => api.refuseOffer(place.id, id, o.offer!.id, reason), { kind: 'done', title: 'You stay with this vendor', text: 'We read why.' }).then((now) => now && setData(now))} />}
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
