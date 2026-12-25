import { payWays, type PayWayKey, type RequestFile } from '@bwm/domain/order';
import { Button, Card, Choice, Field, Panel, Screen, T, useLoad, useSession } from '@bwm/mobile';
import { Banknote, Check, ClipboardList, Landmark, Truck, X } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';
import { Amount, Sum } from '../buying';
import { money } from '../patient-words';
import { useStep } from '../step';
import { useRefused, useWork } from '../work';

export default function Buy() {
    const { id = '' } = useLocalSearchParams<{ id: string }>();
    return <One key={id} id={id} />;
}

function One({ id }: { id: string }) {
    const { place } = useWork();
    const { api } = useSession();
    const router = useRouter();
    const { data, setData, message, busy, again } = useLoad((a) => a.buyRequest(place.id, id), useRefused());
    const { told, working, errors, step } = useStep();
    const [amounts, setAmounts] = useState<Record<string, number>>({});
    const [chosen, setChosen] = useState<Record<string, PayWayKey>>({});
    const [no, setNo] = useState<string | null>(null);
    const [missing, setMissing] = useState(false);
    const r = data?.request;
    if (!r) return <Screen under={place.name} title="Buy" message={message} busy={busy} again={again}>{null}</Screen>;
    const waits = r.state === 'waiting';
    const of = (product: string, n: number) => amounts[product] ?? n;
    const wayOf = (v: RequestFile['vendors'][number]) => chosen[v.vendor.id] ?? (v.ways.length === 1 ? v.ways[0] : undefined);
    const open = r.vendors.filter((v) => v.lines.some((l) => of(l.product.id, l.amount) > 0));
    const total = waits ? r.vendors.flatMap((v) => v.lines).reduce((sum, l) => sum + of(l.product.id, l.amount) * l.product.price, 0) : r.total;
    const yes = async () => {
        const ways = Object.fromEntries(open.flatMap((v) => { const w = wayOf(v); return w ? [[v.vendor.id, w]] : []; }));
        if (Object.keys(ways).length < open.length) { setMissing(true); return; }
        const now = await step(() => api.approveBuying(place.id, id, { total, ways, amounts }), { kind: 'done', title: open.length === 1 ? 'The order is out' : `${open.length} orders are out`, text: 'Each vendor has to say yes now. Until then you can cancel free.' });
        if (now) setData(now); else void again();
    };
    const words = { waiting: r.mayAnswer ? (r.mine ? 'Check and buy' : `${r.asker} asks to buy`) : 'Waits for a yes', approved: 'Ordered', refused: 'The answer is no', withdrawn: 'Taken back' }[r.state];
    return (
        <Screen under={place.name} title="Buy" message={told ?? message} busy={busy} again={again}>
            <Panel><T look="title">{words}</T><Sum>{money(total)}</Sum>{!!(r.reason ?? r.why) && <T>{r.reason ?? r.why}</T>}<T look="mute">{r.asker}, {r.at}</T></Panel>
            {r.gone.length > 0 && <Card title="Not in the store any more"><T>{r.gone.map((g) => g.name).join(', ')}. Say no, and ask again without it.</T></Card>}
            {r.vendors.map((v) => (
                <Card key={v.vendor.id} title={v.vendor.name} note="One order">
                    {v.lines.map((l) => <View key={l.product.id} style={{ gap: 8 }}><T look="head">{l.product.name}</T>{l.before !== null && <T look="strong">The price was {money(l.before)}, now {money(l.product.price)}</T>}<View style={{ flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', justifyContent: 'space-between', gap: 9 }}>{r.mayAnswer ? <Amount value={of(l.product.id, l.amount)} least={0} name={l.product.name} onChange={(n) => setAmounts((a) => ({ ...a, [l.product.id]: n }))} /> : <T>{l.amount} ×</T>}<T look="head">{money(of(l.product.id, l.amount) * l.product.price)}</T></View></View>)}
                    {r.mayAnswer && <><T look="strong">How you pay {v.vendor.name}</T>{payWays.filter((w) => v.ways.includes(w.key)).map((w) => <Choice key={w.key} title={w.title} note={w.key === 'later' ? `Within ${v.payDays} days after it arrives` : w.note} icon={w.account ? Landmark : Banknote} area="money" on={wayOf(v) === w.key} onPress={() => { setChosen((o) => ({ ...o, [v.vendor.id]: w.key })); setMissing(false); }} />)}{missing && !wayOf(v) && <T look="strong" accessibilityRole="alert">Choose how you pay {v.vendor.name}.</T>}</>}
                </Card>
            ))}
            {r.done.length > 0 && <Card title={r.state === 'approved' ? 'What was ordered' : 'What was asked'}>{r.done.map((l) => <T key={l.name}>{`${l.amount} × ${l.name}, ${money(l.sum)}`}</T>)}</Card>}
            {r.orders.map((o) => <Button key={o.id} quiet icon={Truck} label={`Order ${o.number}, ${o.vendor}`} onPress={() => router.push({ pathname: '/order', params: { id: o.id } })} />)}
            {waits && <Card title="Where it goes"><T>{r.delivery.address}</T><T look="mute">{r.delivery.person}, {r.delivery.phone}</T></Card>}
            {r.mayAnswer && no === null && <><Button icon={Check} label={`Yes, order for ${money(total)}`} busy={working} onPress={() => void yes()} />{!r.mine && <Button quiet icon={X} label="No" onPress={() => setNo('')} />}</>}
            {no !== null && waits && <Card title="Why not?"><Field label="The person who asked can read it" value={no} onChangeText={setNo} error={errors.reason} maxLength={300} autoComplete="off" /><Button icon={X} label="Say no" busy={working} onPress={() => void step(() => api.refuseBuying(place.id, id, no), { kind: 'done', title: 'You said no', text: 'The person who asked can read why.' }).then((now) => now && setData(now))} /><Button quiet label="Back" onPress={() => setNo(null)} /></Card>}
            <Button quiet icon={ClipboardList} label="All orders" onPress={() => router.navigate('/orders')} />
        </Screen>
    );
}
