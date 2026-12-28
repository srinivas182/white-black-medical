import { land } from '@bwm/domain/place';
import { ApiError, type DrawerLine, type Message } from '@bwm/api';
import { ink } from '@bwm/design';
import { drawerStates } from '@bwm/domain/drawer';
import { BarList, Button, Card, Columns, Field, Panel, Screen, T, Tiles, useLoad, useSession } from '@bwm/mobile';
import { Banknote, ReceiptText, Scale, Target, Vault } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Pressable, View } from 'react-native';
import { day, differs, money } from '../patient-words';
import { useRefused, useWork } from '../work';

export default function Cash() {
    const { place } = useWork();
    const { api, signOut } = useSession();
    const router = useRouter();
    const refused = useRefused();
    const { data, message, busy, again } = useLoad((a) => a.drawers(place.id), refused);
    const [amount, setAmount] = useState<string | null>(null);
    const [told, setTold] = useState<Message | null>(null);
    const [working, setWorking] = useState(false);
    const open = (id: string) => router.push({ pathname: '/drawer', params: { id } });
    const start = async () => {
        setWorking(true); setTold(null);
        try { await api.startDrawer(place.id, amount ?? String((data?.lastFloat ?? 0) / 100).replace('.', ',')); setTold({ kind: 'done', title: 'Your drawer is open', text: 'Cash that you take is added by itself.' }); await again(); } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else if (!refused(e)) setTold(e.shown);
        } finally { setWorking(false); }
    };
    const mine = data?.mine;
    const n = data?.numbers;
    const row = (d: DrawerLine) => (
        <Pressable key={d.id} accessibilityRole="button" accessibilityLabel={`Open the drawer of ${d.person}, ${day(d.day ?? d.openedDay)}`} onPress={() => open(d.id)} style={({ pressed }) => [{ borderRadius: 22, borderWidth: 1.5, borderColor: ink.line, padding: 15, gap: 2 }, pressed && { opacity: 0.6 }]}>
            <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 12 }}><T look="head" style={{ flex: 1 }}>{d.person}</T>{d.total !== null && <T look="head">{money(d.total)}</T>}</View>
            <T look="mute">{day(d.day ?? d.openedDay)}, {drawerStates[d.state].toLowerCase()}</T>
            {d.difference !== null && <T>{differs(d.difference)}</T>}
        </Pressable>
    );
    return (
        <Screen under={place.name} title="Cash-up" message={message ?? told} busy={busy} again={again}>
            {data && n && (
                <>
                    <Panel>
                        {mine && mine.state !== 'waiting' ? (
                            <>
                                <T look="title">{mine.state === 'open' ? 'Your drawer is open' : differs(mine.difference ?? 0)}</T>
                                <T style={{ fontSize: 18 }}>{mine.state === 'open' ? `Since ${mine.openedAt}, ${day(mine.openedDay)}` : 'Count again, or say why.'}</T>
                                <Button icon={Scale} label={mine.state === 'open' ? 'Count my drawer' : 'Look at it'} onPress={() => open(mine.id)} />
                            </>
                        ) : data.mayStart ? (
                            <>
                                <T look="title">Start your shift</T>
                                {mine && <T>Your last drawer waits for a yes.</T>}
                                <Field label={`Cash for change, in ${land().moneyName}`} value={amount ?? String(data.lastFloat / 100).replace('.', ',')} onChangeText={setAmount} keyboardType="decimal-pad" autoComplete="off" />
                                <Button icon={Vault} label="Start my drawer" busy={working} onPress={() => void start()} />
                            </>
                        ) : <T look="title">All drawers</T>}
                    </Panel>
                    {data.waiting.map((w) => (
                        <Card key={w.id} title={`${w.person}: ${differs(w.difference ?? 0)}`} note={w.reason ?? undefined}>
                            <Button quiet={!w.mayAnswer} label={w.mayAnswer ? 'Look and decide' : 'Waits for a yes'} onPress={() => open(w.id)} />
                        </Card>
                    ))}
                    <Tiles tiles={[
                        { area: 'money', icon: Banknote, value: money(n.toSafe), label: 'To the safe today', note: 'Without the change' },
                        { area: 'centres', icon: Vault, value: String(n.open), label: 'Open now' },
                        { area: 'support', icon: Target, value: n.closed ? `${n.right} of ${n.closed}` : '0', label: 'Drawers right', note: 'Last 30 days' },
                        { area: 'store', icon: Scale, value: money(n.difference), label: 'Difference', note: 'Last 30 days' },
                    ]} />
                    {data.open.length > 0 && <View style={{ gap: 10 }}><T look="head" style={{ fontSize: 21 }}>Still open</T>{data.open.map(row)}</View>}
                    <View style={{ gap: 10 }}><T look="head" style={{ fontSize: 21 }}>Last drawers</T>{data.history.length === 0 && <T>No drawer has been counted yet.</T>}{data.history.slice(0, 10).map(row)}</View>
                    <Card title="To the safe" note="Rand per day, last 7 days"><Columns labels={data.days.labels} values={data.days.values.map((v) => Math.round(v / 100))} name={`${land().moneyName}`} /></Card>
                    {data.people.length > 0 && <Card title="Drawers that were right" note="Per person, last 30 days"><BarList rows={data.people} max={100} format={(v) => `${v}%`} /></Card>}
                </>
            )}
            <Button quiet icon={ReceiptText} label="Bills" onPress={() => router.replace('/bills')} />
        </Screen>
    );
}
