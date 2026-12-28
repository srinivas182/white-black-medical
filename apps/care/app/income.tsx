import { land } from '@bwm/domain/place';
import { type Income } from '@bwm/api';
import { ink } from '@bwm/design';
import { BarList, Button, Card, Chips, Columns, Panel, Screen, T, Tiles, useLoad } from '@bwm/mobile';
import { Banknote, Hourglass, ReceiptText, Stethoscope, Sun } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Pressable, View } from 'react-native';
import { money } from '../patient-words';
import { useRefused, useWork } from '../work';

type Period = Income['period'];
const periods: Record<Period, string> = { day: 'Today', week: 'This week', month: 'This month' };

/** The short view for the owner. Safe, bank and paper are on the website. */
export default function IncomeScreen() {
    const [period, setPeriod] = useState<Period>('day');
    return <Shown key={period} period={period} onPeriod={setPeriod} />;
}

function Shown({ period, onPeriod }: { period: Period; onPeriod: (p: Period) => void }) {
    const { place } = useWork();
    const router = useRouter();
    const { data: d, message, busy, again } = useLoad((a) => a.income(place.id, period), useRefused());
    const more = d ? d.received.now - d.received.before : 0;
    return (
        <Screen under={place.name} title="Income" message={message} busy={busy} again={again}>
            <Chips name="Which days?" options={periods} value={period} onChange={onPeriod} />
            {d && (
                <>
                    <Panel>
                        <T style={{ fontSize: 18 }}>Received</T>
                        <T look="title" style={{ fontSize: 44, lineHeight: 50 }}>{money(d.received.now)}</T>
                        <T style={{ fontSize: 18 }}>{more === 0 ? 'The same' : `${money(Math.abs(more))} ${more > 0 ? 'more' : 'less'}`}{d.received.percent ? ` (${Math.abs(d.received.percent)}%)` : ''}. {d.before}: {money(d.received.before)}</T>
                    </Panel>
                    <Tiles tiles={[
                        { area: 'money', icon: Banknote, value: money(d.open.payers[1]?.value ?? 0), label: 'Medical aids owe', note: 'Of all days' },
                        { area: 'day', icon: ReceiptText, value: money(d.billed.now), label: 'Billed', note: `Before: ${money(d.billed.before)}` },
                        { area: 'support', icon: Stethoscope, value: String(d.visits.now), label: 'Visits done', note: `Before: ${d.visits.before}` },
                        { area: 'store', icon: Hourglass, value: money(d.open.total), label: 'Still open', note: `${d.open.count} ${d.open.count === 1 ? 'bill' : 'bills'}` },
                    ]} />
                    {period === 'day' && <Card title="Received per day" note="Rand, last 7 days"><Columns labels={d.line.labels} values={d.line.now.map((v) => Math.round(v / 100))} name={`${land().moneyName}`} /></Card>}
                    <Card title="How it came in"><BarList rows={d.ways} format={money} /></Card>
                    {d.doctors.length > 0 && <Card title="By doctor" note="Received"><BarList rows={d.doctors} format={money} /></Card>}
                    {d.open.count > 0 && <Card title="How old are open bills?"><BarList rows={d.open.ages} format={money} /></Card>}
                    {d.open.oldest.length > 0 && <T look="head" style={{ fontSize: 21 }}>Ask about these first</T>}
                    {d.open.oldest.map((b) => (
                        <Pressable key={b.id} accessibilityRole="button" accessibilityLabel={`Open bill ${b.number} of ${b.patient}`} onPress={() => router.push({ pathname: '/bill', params: { id: b.id } })} style={({ pressed }) => [{ borderRadius: 22, borderWidth: 1.5, borderColor: ink.line, padding: 15, gap: 2 }, pressed && { opacity: 0.6 }]}>
                            <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 12 }}><T look="head" style={{ flex: 1 }}>{b.patient}</T><T look="head">{money(b.open)}</T></View>
                            <T look="mute">Bill {b.number}, {b.days} {b.days === 1 ? 'day' : 'days'} old</T>
                        </Pressable>
                    ))}
                </>
            )}
            <Button quiet icon={Sun} label="My day" onPress={() => router.replace('/')} />
        </Screen>
    );
}
