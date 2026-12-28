import { land } from '@bwm/domain/place';
import { ApiError, type DrawerFile, type Message } from '@bwm/api';
import { newKey } from '@bwm/domain/bill';
import { countTotal, drawerStates, piecesOf } from '@bwm/domain/drawer';
import { Button, Card, Field, Panel, Screen, T, useLoad, useSession } from '@bwm/mobile';
import { Check, RotateCcw, Scale, Vault } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { TextInput, View } from 'react-native';
import { ink } from '@bwm/design';
import { day, differs, money } from '../patient-words';
import { useRefused, useWork } from '../work';

type Answered = Promise<{ drawer: DrawerFile }>;
type Send = (work: () => Answered, words: (d: DrawerFile) => Message | null) => Promise<boolean>;

export default function Drawer() {
    const { id = '' } = useLocalSearchParams<{ id: string }>();
    return <Open key={id} id={id} />;
}

function Open({ id }: { id: string }) {
    const { place } = useWork();
    const { api, signOut } = useSession();
    const router = useRouter();
    const refused = useRefused();
    const { data, setData, message, busy, again } = useLoad((a) => a.drawer(place.id, id), refused);
    const [told, setTold] = useState<Message | null>(null);
    const [working, setWorking] = useState(false);
    const [recount, setRecount] = useState(false);
    const send: Send = async (work, words) => {
        setWorking(true); setTold(null);
        try { const next = await work(); setData(next); setRecount(false); setTold(words(next.drawer)); return true; } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else if (!refused(e)) setTold(e.shown);
            return false;
        } finally { setWorking(false); }
    };
    const d = data?.drawer;
    const c = d?.counted;
    const row = (k: string, cents: number, strong = false, key = k) => <View key={key} accessible style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 14 }}><T look={strong ? 'head' : 'mute'} style={{ flex: 1 }}>{k}</T><T look={strong ? 'head' : 'strong'}>{money(cents)}</T></View>;
    return (
        <Screen under={place.name} title="Drawer" message={message ?? told} busy={busy} again={again}>
            {d && (
                <>
                    <Panel>
                        <T look="title">{d.difference === null ? d.person : d.difference === 0 ? 'The drawer is right' : differs(d.difference)}</T>
                        <T style={{ fontSize: 18 }}>{d.difference !== null && `${d.person}. `}Open since {d.openedAt}, {day(d.openedDay)}</T>
                        <T look="strong">{drawerStates[d.state]}</T>
                        {c && <T>{money(c.toSafe)} to the safe, {money(d.float)} stays for change.</T>}
                    </Panel>
                    {d.note && d.state === 'counted' && <Card title="Sent back"><T>{d.note}</T></Card>}
                    {d.may.answer && <Answer drawer={d} busy={working} send={(yes, note) => send(() => api.answerDrawer(place.id, id, yes, note), () => (yes ? { kind: 'done', title: 'The drawer is finished', text: 'The difference and the reason stay in the history.' } : { kind: 'done', title: 'Sent back', text: 'The person sees your words and counts again.' }))} />}
                    {d.may.count && d.state === 'counted' && <Reason small={!!d.may.finish} busy={working} send={(why) => send(() => api.explainDrawer(place.id, id, why), (now) => (now.state === 'agreed' ? { kind: 'done', title: 'The drawer is finished', text: 'Your reason stays in the history.' } : { kind: 'done', title: 'Sent for a yes', text: 'The owner or practice manager looks at it.' }))} />}
                    {d.may.count && (d.state === 'open' || recount
                        ? <Count key={c?.counts.length ?? 0} drawer={d} busy={working} send={(key, pieces) => send(() => api.countDrawer(place.id, id, { key, pieces }), (n) => (n.difference === 0 ? { kind: 'done', title: 'The drawer is right', text: 'It is finished. Put the cash away.' } : { kind: 'stopped', title: differs(n.difference ?? 0), text: 'Count again, or say why.' }))} />
                        : <Button quiet icon={RotateCcw} label="Count again" onPress={() => { setTold(null); setRecount(true); }} />)}
                    {d.may.move && <Move busy={working} send={(move) => send(() => api.moveCash(place.id, id, move), () => ({ kind: 'done', title: 'Written down', text: 'A mistake? Write the same amount the other way.' }))} />}
                    {!c && d.moves.length > 0 && <Card title="Cash without a bill until now">{d.moves.map((m) => row(`${m.reason}, ${m.time}`, m.amount, false, m.id))}</Card>}
                    {c && <Card title="How we got there">{row('Cash for change at the start', d.float)}{row('Cash from patients', c.cash)}{d.moves.map((m) => row(`${m.reason}, ${m.time}`, m.amount, false, m.id))}{row('Should be there', c.expected, true)}{row('Counted', c.total, true)}</Card>}
                    {c && c.counts.length > 1 && <Card title="Counted more than once">{c.counts.map((n) => <T key={n.id}>{n.time}, {n.by}: {money(n.total)}</T>)}</Card>}
                    {c && c.ways.length > 0 && <Card title="All money of this shift" note="Compare Card with the slip of the card machine">{c.ways.map((w) => row(w.name, w.value))}</Card>}
                    {d.reason && d.state !== 'counted' && <Card title="Why it differed"><T>{d.reason}</T>{d.decidedBy && <T look="mute">{d.decidedBy} agreed.</T>}</Card>}
                </>
            )}
            <Button quiet icon={Vault} label="All drawers" onPress={() => router.replace('/cash')} />
        </Screen>
    );
}

function Count({ drawer: d, busy, send }: { drawer: DrawerFile; busy: boolean; send: (key: string, pieces: Record<string, number>) => Promise<boolean> }) {
    const [key] = useState(newKey);
    const [typed, setTyped] = useState<Record<string, string>>({});
    const total = countTotal(typed);
    return (
        <Card title={d.state === 'open' ? 'How many are in the drawer?' : 'Count again'} note="Leave empty what is not there. The cash for change counts too.">
            {d.pieces.map((c) => {
                const name = c < 100 ? `${c}c` : money(c);
                return (
                    <View key={c} style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
                        <T look="head" style={{ width: 64, fontSize: 20 }}>{name}</T>
                        <TextInput accessibilityLabel={`How many ${name}`} keyboardType="number-pad" value={typed[c] ?? ''} onChangeText={(t) => setTyped({ ...typed, [c]: t })} style={{ width: 90, minHeight: 48, borderRadius: 16, borderWidth: 1.5, borderColor: ink.mute, textAlign: 'center', fontSize: 18, color: ink.text, backgroundColor: '#fff' }} />
                        <T look="mute" style={{ flex: 1, textAlign: 'right' }}>{/^\d+$/.test(typed[c] ?? '') ? money(c * Number(typed[c])) : ''}</T>
                    </View>
                );
            })}
            <T look="title" accessibilityLiveRegion="polite">{total === null ? 'Whole numbers only' : `Together ${money(total)}`}</T>
            <Button icon={Scale} label="This is my count" busy={busy} onPress={() => { if (total !== null) void send(key, piecesOf(typed)); }} />
        </Card>
    );
}

function Reason({ small, busy, send }: { small: boolean; busy: boolean; send: (why: string) => Promise<boolean> }) {
    const [why, setWhy] = useState('');
    return <Card title="Say why" note={small ? 'This is a small difference. Your reason is enough.' : 'The owner or practice manager reads it and decides.'}><Field label="Reason" value={why} onChangeText={setWhy} placeholder="For example: gave wrong change" autoComplete="off" /><Button icon={Check} label={small ? 'Finish my drawer' : 'Send for a yes'} busy={busy} onPress={() => void send(why)} /></Card>;
}

function Answer({ drawer: d, busy, send }: { drawer: DrawerFile; busy: boolean; send: (yes: boolean, note: string) => Promise<boolean> }) {
    const [note, setNote] = useState<string | null>(null);
    return (
        <Card title="Do you agree?" note={`${d.person}: ${d.reason ?? ''}`}>
            {note === null ? <><Button icon={Check} label="Yes, finish it" busy={busy} onPress={() => void send(true, '')} /><Button quiet icon={RotateCcw} label="Count again" onPress={() => setNote('')} /></>
                : <><Field label="What should be looked at again?" value={note} onChangeText={setNote} autoComplete="off" /><Button icon={RotateCcw} label="Send back" busy={busy} onPress={() => void send(false, note)} /><Button quiet label="Back" onPress={() => setNote(null)} /></>}
        </Card>
    );
}

function Move({ busy, send }: { busy: boolean; send: (move: { key: string; amount: string; out: boolean; reason: string }) => Promise<boolean> }) {
    const [key, setKey] = useState(newKey);
    const [amount, setAmount] = useState('');
    const [reason, setReason] = useState('');
    const go = async (out: boolean) => { if (await send({ key, amount, out, reason })) { setKey(newKey()); setAmount(''); setReason(''); } };
    return (
        <Card title="Cash without a bill" note="For example milk, or change from the bank">
            <Field label={`Amount in ${land().moneyName}`} value={amount} onChangeText={setAmount} keyboardType="decimal-pad" autoComplete="off" />
            <Field label="What for?" value={reason} onChangeText={setReason} autoComplete="off" />
            <Button quiet label="Taken out" busy={busy} onPress={() => void go(true)} />
            <Button quiet label="Added" busy={busy} onPress={() => void go(false)} />
        </Card>
    );
}
