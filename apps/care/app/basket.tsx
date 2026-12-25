import type { BasketPage, Delivery } from '@bwm/domain/order';
import { Button, Card, Field, Panel, Screen, T, useLoad, useSession } from '@bwm/mobile';
import { ClipboardList, Send, Store, Trash2, Wallet } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';
import { Amount, Sum } from '../buying';
import { money } from '../patient-words';
import { useStep } from '../step';
import { useRefused, useWork } from '../work';

export default function Basket() {
    const { place } = useWork();
    const router = useRouter();
    const { data, setData, message, busy, again } = useLoad((a) => a.basket(place.id), useRefused());
    const { told, working, errors, step } = useStep();
    const { api } = useSession();
    const b = data?.basket;
    const put = async (product: string, n: number) => { const now = await step(() => api.putInBasket(place.id, product, n)); if (now) setData(now); };
    return (
        <Screen under={place.name} title="Basket" message={told ?? message} busy={busy} again={again}>
            {b && b.count === 0 && <Panel><T look="title">Your basket is empty</T><T>Open a product and put it in. Only you see your basket.</T><Button icon={Store} label="Open the store" onPress={() => router.navigate('/store')} /></Panel>}
            {b && b.count > 0 && <Panel><Sum>{money(b.total)}</Sum><T>{b.vendors.length > 1 ? `${b.vendors.length} vendors, so ${b.vendors.length} orders. ` : ''}You pay the vendor, not us.</T></Panel>}
            {b && b.gone.length > 0 && <Card title="Not in the store any more" note="Take it out, then you can go on.">{b.gone.map((g) => <Button key={g.id} quiet icon={Trash2} label={`Take ${g.name} out`} busy={working} onPress={() => void put(g.id, 0)} />)}</Card>}
            {b?.vendors.map((v) => (
                <Card key={v.vendor.id} title={v.vendor.name} note={`Answers within ${v.answerDays} working ${v.answerDays === 1 ? 'day' : 'days'}`}>
                    {v.lines.map((l) => (
                        <View key={l.product.id} style={{ gap: 9 }}>
                            <View><T look="head">{l.product.name}</T><T look="mute">{money(l.product.price)} {l.product.unit}</T>{l.before !== null && <T look="strong">The price was {money(l.before)}</T>}</View>
                            <View style={{ flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', justifyContent: 'space-between', gap: 9 }}><Amount value={l.amount} least={1} name={l.product.name} onChange={(n) => void put(l.product.id, n)} /><T look="head">{money(l.sum)}</T></View>
                            <Button quiet icon={Trash2} label={`Take ${l.product.name} out`} onPress={() => void put(l.product.id, 0)} />
                        </View>
                    ))}
                </Card>
            ))}
            {b && b.count > 0 && <Ask b={b} working={working} errors={errors} send={async (ask) => { const made = await step(() => api.askToBuy(place.id, ask)); if (made) router.replace({ pathname: '/buy', params: { id: made.request.id } }); }} />}
            <Button quiet icon={ClipboardList} label="Orders" onPress={() => router.navigate('/orders')} />
        </Screen>
    );
}

function Ask({ b, working, errors, send }: { b: BasketPage; working: boolean; errors: Record<string, string>; send: (ask: Delivery & { why: string }) => Promise<void> }) {
    const [t, setT] = useState({ ...b.delivery, why: '' });
    const set = (key: keyof typeof t) => (v: string) => setT((o) => ({ ...o, [key]: v }));
    const who = b.approvers[0] ?? 'the owner';
    return (
        <Card title="Where does it go?">
            <Field label="Street, number and town" value={t.address} onChangeText={set('address')} error={errors.address} maxLength={300} multiline autoComplete="off" />
            <Field label="Who takes it in?" value={t.person} onChangeText={set('person')} error={errors.person} maxLength={120} autoComplete="off" />
            <Field label="Phone for the driver" value={t.phone} onChangeText={set('phone')} error={errors.phone} maxLength={30} keyboardType="phone-pad" autoComplete="off" />
            <Field label="Why do we need it?" value={t.why} onChangeText={set('why')} error={errors.why} maxLength={300} placeholder="Stays in your centre" autoComplete="off" />
            {!b.mayBuy && <T>{who} has to say yes. The vendor hears nothing before that.</T>}
            <Button icon={b.mayBuy ? Wallet : Send} label={b.mayBuy ? 'Go on to pay' : `Ask ${who}`} busy={working} onPress={() => void send(t)} />
        </Card>
    );
}
