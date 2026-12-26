import { ApiError, type Message } from '@bwm/api';
import { newKey } from '@bwm/domain/bill';
import { answerLacks, openVisits, packIsOver, roundNeeds, roundStates, type RoundAnswer, type RoundNeed, type RoundPack, type RoundVisit } from '@bwm/domain/people-care';
import { Button, Card, Chips, Field, Panel, T, Tiles, useSession } from '@bwm/mobile';
import { Check, Clock, MapPinned, Phone, Send, Siren, WifiOff } from '@bwm/mobile/icons';
import { useCallback, useEffect, useRef, useState } from 'react';
import { AppState, Linking, View } from 'react-native';
import { readBox, writeBox, type Box, type Kept } from './round-box';

const call = (n: string) => void Linking.openURL(`tel:${n.replace(/[^\d+]/g, '')}`).catch(() => undefined);
/** No line, or our server has a bad moment: nothing is wrong with the answer itself. */
const later = (e: ApiError): boolean => e.status === 0 || e.status === 429 || e.status >= 500 || e.signedOut || e.needsSecondStep || e.tooOld;
const frameOf = { gap: 9, borderWidth: 1.5, borderColor: '#dfe3ee', borderRadius: 18, padding: 13 } as const;

/** centre: null when the app was opened without internet. Then the list on the phone counts. */
export function useRound(centre: string | null) {
    const { api } = useSession();
    const [box, setBox] = useState<Box | null>(null);
    const [offline, setOffline] = useState(centre === null);
    const [told, setTold] = useState<Message | null>(null);
    const [busy, setBusy] = useState(true);
    const now = useRef<Box>({ pack: null, waiting: [] });
    const sending = useRef(false);
    const save = useCallback(async (change: Partial<Box>) => { now.current = { ...now.current, ...change }; const ok = await writeBox(now.current); setBox(now.current); return ok; }, []);
    const again = useCallback(async () => {
        if (sending.current) return;
        sending.current = true; setBusy(true);
        try {
            const at = centre ?? now.current.pack?.centre.id;
            let pack: RoundPack | null = null;
            let refused: Message | null = null;
            if (at) try { pack = (await api.round(at)).pack; setOffline(false); } catch (e) { if (!(e instanceof ApiError)) throw e; if (later(e)) setOffline(true); else refused = e.shown; }
            const me = pack?.meId ?? now.current.pack?.meId;
            let sent = false;
            for (const w of now.current.waiting.filter((x) => !x.no && x.by === me)) {
                try { const { visit, name: _, centre: c, by: __, no: ___, ...said } = w; await api.answerRound(c, visit, said); sent = true; await save({ waiting: now.current.waiting.filter((x) => x.key !== w.key) }); } catch (e) {
                    if (!(e instanceof ApiError)) throw e;
                    if (later(e)) { setOffline(true); break; }
                    await save({ waiting: now.current.waiting.map((x) => (x.key === w.key ? { ...x, no: e.shown.text } : x)) });
                }
            }
            // After sending, the list is shorter.
            if (sent && at) pack = await api.round(at).then((r) => r.pack).catch(() => pack && { ...pack, visits: openVisits(pack, now.current.waiting) });
            if (pack) await save({ pack }); else if (refused) { await save({ pack: null }); setTold(refused); }
        } finally { sending.current = false; setBusy(false); }
    }, [api, centre, save]);
    useEffect(() => {
        void readBox().then((b) => { now.current = b; setBox(b); return again(); });
        const timer = setInterval(() => {
            // The list goes when its time is over, also while the page is open.
            if (now.current.pack && packIsOver(now.current.pack, new Date())) void save({ pack: null });
            if (now.current.waiting.some((w) => !w.no)) void again();
        }, 20_000);
        const awake = AppState.addEventListener('change', (to) => { if (to === 'active') void again(); });
        return () => { clearInterval(timer); awake.remove(); };
    }, [again, save]);
    /** First kept, then sent. */
    const answer = async (said: RoundAnswer): Promise<boolean> => {
        const pack = now.current.pack;
        if (!pack) return false;
        setTold(null);
        const before = now.current.waiting;
        if (!(await save({ waiting: [...before, { ...said, key: newKey(), at: new Date().toISOString(), centre: pack.centre.id, by: pack.meId, no: null }] }))) {
            now.current = { ...now.current, waiting: before };
            setBox(now.current);
            setTold({ kind: 'failed', title: 'This phone is full', text: 'We could not keep it. Make some room and tap again.' });
            return false;
        }
        void again();
        return true;
    };
    return { pack: box?.pack ?? null, waiting: box?.waiting.filter((w) => !w.no) ?? [], refused: box?.waiting.filter((w): w is Kept & { no: string } => !!w.no) ?? [], ready: box !== null, offline, told, busy, again, answer, drop: (key: string) => save({ waiting: now.current.waiting.filter((w) => w.key !== key) }) };
}

function Answer({ v, onSave, onBack }: { v: RoundVisit; onSave: (a: RoundAnswer) => Promise<boolean>; onBack: () => void }) {
    const [a, setA] = useState<RoundAnswer>({ visit: v.id, name: v.name, state: 'done', tasks: {}, words: '', need: 'none' });
    const [wrong, setWrong] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const set = (change: Partial<RoundAnswer>) => { setA((x) => ({ ...x, ...change })); setWrong(null); };
    const save = async () => { const lacks = answerLacks(a, v.tasks); if (lacks) { setWrong(lacks); return; } setBusy(true); await onSave(a.state === 'done' ? a : { ...a, tasks: {} }); setBusy(false); };
    return (
        <View style={{ gap: 14 }}>
            <Chips name="How was it?" options={roundStates} value={a.state} onChange={(state) => set({ state })} />
            {a.state === 'done' && v.tasks.map((t) => <Chips key={t.key} name={t.title} options={{ done: 'Yes', not: 'No' }} value={a.tasks[t.key] ?? ''} onChange={(x) => set({ tasks: { ...a.tasks, [t.key]: x } })} />)}
            <Chips name="Does the clinic have to do something?" options={roundNeeds} value={a.need} onChange={(need) => set({ need: need as RoundNeed })} />
            <Field label="What did you see and hear?" multiline maxLength={1500} value={a.words} onChangeText={(words) => set({ words })} />
            {wrong && <T look="strong" accessibilityRole="alert" style={{ color: '#a3122a' }}>{wrong}</T>}
            <Button icon={Check} label="Save this visit" busy={busy} onPress={() => void save()} />
            <Button quiet label="Back" onPress={onBack} />
        </View>
    );
}

/** The day of a health worker. Big words, one visit after the other, and it goes on without internet. */
export function RoundList({ round }: { round: ReturnType<typeof useRound> }) {
    const [open, setOpen] = useState<string | null>(null);
    const [cry, setCry] = useState<string | null>(null);
    const { pack, waiting } = round;
    const left = pack ? openVisits(pack, waiting) : [];
    const save = async (a: RoundAnswer) => { const ok = await round.answer(a); if (ok) { setOpen(null); setCry(a.need === 'now' ? a.name : null); } return ok; };
    return (
        <>
            {cry && pack && (
                <View accessibilityRole="alert" style={{ backgroundColor: '#fde7ea', borderRadius: 22, padding: 15, gap: 10 }}>
                    <T look="title">Now call</T><T>{`For ${cry}. Do not wait for the message: without internet nobody has it yet. Stay there.`}</T>
                    {pack.emergency.map((n) => <Button key={n.number} icon={Siren} label={`${n.title} ${n.number}`} onPress={() => call(n.number)} />)}
                    {!!pack.centre.phone && <Button quiet icon={Phone} label={`${pack.centre.name} ${pack.centre.phone}`} onPress={() => call(pack.centre.phone)} />}
                    <Button quiet label="I have called" onPress={() => setCry(null)} />
                </View>
            )}
            {round.offline && <View accessible style={{ flexDirection: 'row', gap: 10, backgroundColor: '#fff1cf', borderRadius: 18, padding: 13 }}><WifiOff size={20} /><T look="strong" style={{ flex: 1 }}>No internet. Go on: this phone keeps it, locked, and sends it later.</T></View>}
            {waiting.length > 0 && <View accessible style={{ flexDirection: 'row', gap: 10, backgroundColor: '#e7ebff', borderRadius: 18, padding: 13 }}><Send size={20} /><T look="strong" style={{ flex: 1 }}>{`${waiting.length} ${waiting.length === 1 ? 'visit waits' : 'visits wait'} to be sent`}</T></View>}
            {round.refused.map((w) => <Card key={w.key} title={`${w.name}: not taken`} note={w.no}><T>{w.words}</T><Button quiet label="I have told the clinic" onPress={() => void round.drop(w.key)} /></Card>)}
            {!pack && round.ready && !round.busy && <Panel area="day"><T look="title">No list on this phone</T><T>{round.offline ? 'A list stays for one day. Go where there is internet, and open it again.' : 'Nothing is planned for you.'}</T></Panel>}
            {pack && <>
                <Panel area="day"><T look="title">{left.length ? `${left.length} ${left.length === 1 ? 'visit' : 'visits'} today` : 'All done. Thank you'}</T><T>{left[0] ? `Next: ${left[0].name}` : 'Everything is written down.'}</T></Panel>
                <Tiles tiles={[{ area: 'centres', icon: MapPinned, value: String(left.length), label: 'To go' }, { area: 'support', icon: Clock, value: new Date(pack.until).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' }), label: 'List stays until', note: 'Then it goes by itself' }]} />
                {left.map((v) => (
                    <View key={v.id} style={frameOf}>
                        <T look="head" style={{ fontSize: 21 }}>{v.name}</T><T look="mute">{`${v.age} years${v.day < pack.day ? '. From an earlier day' : ''}`}</T>
                        <T look="strong">{v.address}</T><T>{v.why}</T>
                        {!!v.careful && <T style={{ backgroundColor: '#fff1cf', borderRadius: 12, padding: 9 }}>{`Careful: ${v.careful}`}</T>}
                        {open === v.id ? <Answer v={v} onSave={save} onBack={() => setOpen(null)} /> : <>
                            {v.tasks.map((t) => <T key={t.key}>{`•  ${t.title}`}</T>)}
                            <Button icon={Check} label="Write down the visit" about={v.name} onPress={() => setOpen(v.id)} />
                            {!!v.phone && <Button quiet icon={Phone} label="Call" about={v.name} onPress={() => call(v.phone!)} />}
                        </>}
                    </View>
                ))}
            </>}
        </>
    );
}
