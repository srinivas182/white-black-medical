import { land } from '@bwm/domain/place';
import { ink } from '@bwm/design';
import { Button, Card, Columns, Panel, Screen, T, Tiles, useLoad } from '@bwm/mobile';
import { Banknote, Hourglass, Store, TrendingUp, Truck } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { Pressable } from 'react-native';
import { OrderTags } from '../buying';
import { money } from '../patient-words';
import { useRefused, useWork } from '../work';

export default function Orders() {
    const { place } = useWork();
    const router = useRouter();
    const { data: d, message, busy, again } = useLoad((a) => a.orders(place.id), useRefused());
    const waiting = d ? d.requests.filter((r) => r.mayAnswer).length + d.orders.filter((o) => o.todo).length : 0;
    return (
        <Screen under={place.name} title="Orders" message={message} busy={busy} again={again}>
            {d && <Panel><T look="title">{waiting === 0 ? 'Nothing waits for you' : `${waiting} ${waiting === 1 ? 'thing waits' : 'things wait'} for you`}</T><T>You get a message when a vendor answers.</T></Panel>}
            {d && <Tiles tiles={[
                { area: 'day', icon: Hourglass, value: String(d.numbers.asked), label: 'Waiting for a yes' }, { area: 'store', icon: Truck, value: String(d.numbers.running), label: 'On their way' },
                { area: 'support', icon: Banknote, value: money(d.numbers.toPay), label: 'To pay' }, { area: 'money', icon: TrendingUp, value: money(d.numbers.month), label: 'This month' },
            ]} />}
            {!!d?.requests.length && <Card title="Asked to buy">{d.requests.map((r) => <Button key={r.id} quiet={!r.mayAnswer} label={`${r.asker}, ${money(r.total)}`} onPress={() => router.push({ pathname: '/buy', params: { id: r.id } })} />)}</Card>}
            {d && d.orders.length === 0 && <T>No orders yet. Open the store and put something in the basket.</T>}
            {d?.orders.map((o) => (
                <Pressable key={o.id} accessibilityRole="button" accessibilityLabel={`Order ${o.number}, ${o.vendor}, ${money(o.total)}`} onPress={() => router.push({ pathname: '/order', params: { id: o.id } })} style={({ pressed }) => [{ borderRadius: 22, borderWidth: 1.5, borderColor: ink.line, padding: 15, gap: 7 }, pressed && { opacity: 0.6 }]}>
                    <T look="head">{o.vendor}</T><T look="mute">Number {o.number}, {o.at}</T><T look="head">{money(o.total)}</T><OrderTags o={o} />{o.todo && <T look="strong">For you: {o.todo}</T>}
                </Pressable>
            ))}
            {d && d.months.values.some((v) => v > 0) && <Card title="Bought per month" note={`In ${land().moneyName}, without cancelled orders`}><Columns labels={d.months.labels} values={d.months.values.map((v) => Math.round(v / 100))} name={`${land().moneyName}`} /></Card>}
            <Button quiet icon={Store} label="Store" onPress={() => router.navigate('/store')} />
        </Screen>
    );
}
