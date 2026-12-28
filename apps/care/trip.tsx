import { ApiError, type Message } from '@bwm/api';
import { areas } from '@bwm/design';
import { newKey } from '@bwm/domain/bill';
import { awakeWords, ageOn, cardReasons, cardWords, handoverOf, lineWords, mayForget, nextTime, sexWords, tapGroups, taps, tripEnds, tripMeasures, tripView, whoWords, withoutCard, type CardReason, type KeptTrip, type LineKind, type NewLine, type Sex, type Tap, type TripEnd, type TripPage } from '@bwm/domain/trips';
import { Button, Card, Chips, Field, Panel, T, dayText, useSession } from '@bwm/mobile';
import { Check, CreditCard, Phone, QrCode, Send, Siren, Undo2, WifiOff } from '@bwm/mobile/icons';
import { Scan } from '@bwm/mobile/scan';
import { useCallback, useEffect, useRef, useState } from 'react';
import { AppState, Linking, Pressable, View } from 'react-native';
import { SvgXml } from 'react-native-svg';
import { readTrips, writeTrips, type TripBox } from './trip-box';

const call = (n: string) => void Linking.openURL(`tel:${n.replace(/[^\d+]/g, '')}`).catch(() => undefined);
/** No line, or our server has a bad moment: nothing is wrong with the tap itself. */
const later = (e: ApiError): boolean => e.status === 0 || e.status === 429 || e.status >= 500 || e.signedOut || e.needsSecondStep || e.tooOld;
type Kept = TripBox['trips'][number];

/** centre: null when the app was opened without internet. Then the phone goes on with what it knows. */
export function useTrips(centre: string | null) {
    const { api } = useSession();
    const [box, setBox] = useState<TripBox | null>(null);
    const [offline, setOffline] = useState(centre === null);
    const [told, setTold] = useState<Message | null>(null);
    const now = useRef<TripBox>({ me: null, trips: [] });
    const sending = useRef<Promise<void> | null>(null);
    const save = useCallback(async (change: Partial<TripBox>) => { now.current = { ...now.current, ...change }; const ok = await writeTrips(now.current); setBox(now.current); return ok; }, []);
    const put = useCallback((key: string, how: (t: Kept) => Kept) => save({ trips: now.current.trips.map((t) => (t.key === key ? how(t) : t)).filter((t) => !mayForget(t)) }), [save]);

    const once = useCallback(async () => {
        try {
            const at = centre ?? now.current.me?.centre.id;
            if (!at) return;
            // First what waits, then the news.
            for (const t of now.current.trips.filter((x) => x.waiting.length && x.by === now.current.me?.id)) {
                const lines = t.waiting;
                try {
                    const answer = await api.writeTrip(t.centre, { key: t.key, started: t.started, lines });
                    const sent = new Set(lines.map((l) => l.key));
                    await put(t.key, (x) => ({ ...x, page: answer.trip, waiting: x.waiting.filter((l) => !sent.has(l.key)), refused: [...x.refused, ...answer.refused.flatMap((r) => { const line = lines.find((l) => l.key === r.key); return line ? [{ line, why: r.why }] : []; })] }));
                } catch (e) {
                    if (!(e instanceof ApiError)) throw e;
                    if (later(e)) { setOffline(true); return; }
                    // The server does not take it as it is: the person has to know, and nothing is thrown away.
                    await put(t.key, (x) => ({ ...x, waiting: x.waiting.filter((l) => !lines.includes(l)), refused: [...x.refused, ...lines.map((line) => ({ line, why: e.shown.text }))] }));
                }
            }
            const pack = (await api.trips(at)).pack;
            setOffline(false);
            const kept = now.current.trips;
            await save({ me: { id: pack.meId, centre: pack.centre, emergency: pack.emergency }, trips: [
                ...kept.map((t) => { const page = pack.trips.find((p) => p.key === t.key); return page ? { ...t, page } : t; }).filter((t) => t.waiting.length > 0 || t.refused.length > 0 || t.by !== pack.meId || pack.trips.some((p) => p.key === t.key)),
                ...pack.trips.filter((p) => !kept.some((t) => t.key === p.key)).map((p): Kept => ({ key: p.key, started: p.started, page: p, waiting: [], refused: [], by: pack.meId, centre: pack.centre.id })),
            ] });
        } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (later(e)) setOffline(true); else setTold(e.shown);
        }
    }, [api, centre, put, save]);
    /** One at a time. Whoever asks while it runs waits for the same answer, and does not go on without it. */
    const again = useCallback((): Promise<void> => sending.current ??= once().finally(() => { sending.current = null; }), [once]);

    useEffect(() => {
        void readTrips().then((b) => { now.current = b; setBox(b); return again(); });
        const timer = setInterval(() => void again(), 15_000);
        const awake = AppState.addEventListener('change', (to) => { if (to === 'active') void again(); });
        return () => { clearInterval(timer); awake.remove(); };
    }, [again]);

    const full = (): false => { setTold({ kind: 'failed', title: 'This phone is full', text: 'We could not keep it. Write on paper, make some room, and tap again.' }); return false; };
    const begin = async (): Promise<string | null> => {
        // Tapped before the first answer is here, on a slow phone.
        if (!now.current.me) await again();
        const me = now.current.me;
        if (!me) { setTold({ kind: 'stopped', title: 'Open this page once with internet', text: 'Then a trip can begin anywhere. Write on paper now.' }); return null; }
        const at = new Date().toISOString();
        const trip: Kept = { key: newKey(), started: at, page: null, waiting: [], refused: [], by: me.id, centre: me.centre.id };
        const before = now.current.trips;
        // An empty line starts it at the server too: who it is, not known yet.
        trip.waiting = [{ key: newKey(), kind: 'who', body: { name: '', age: '', sex: 'unknown' }, at }];
        if (!(await save({ trips: [trip, ...before] }))) { now.current = { ...now.current, trips: before }; setBox(now.current); full(); return null; }
        void again();
        return trip.key;
    };
    /** First kept, then sent. */
    const say = async (key: string, kind: LineKind, body: Record<string, unknown>): Promise<boolean> => {
        setTold(null);
        const before = now.current.trips;
        const line: NewLine = { key: newKey(), kind, body, at: new Date().toISOString() };
        if (!(await put(key, (t) => ({ ...t, waiting: [...t.waiting, line] })))) { now.current = { ...now.current, trips: before }; setBox(now.current); return full(); }
        void again();
        return true;
    };
    /** Only with internet. What waits goes first. */
    const online = async <A,>(t: KeptTrip & { centre: string }, work: (id: string) => Promise<A>): Promise<A | null> => {
        setTold(null);
        const ran = sending.current !== null;
        await again();
        // It ran already when this was tapped, so it did not take the newest lines along.
        if (ran && now.current.trips.some((x) => x.key === t.key && (!x.page || x.waiting.length > 0))) await again();
        const id = now.current.trips.find((x) => x.key === t.key)?.page?.id;
        if (!id) { setTold({ kind: 'stopped', title: 'This needs internet', text: 'Go on with the trip. For the card, read the words on the paper.' }); return null; }
        try { return await work(id); } catch (e) { if (!(e instanceof ApiError)) throw e; setTold({ ...e.shown, text: Object.values(e.fields)[0] ?? e.shown.text }); return null; }
    };
    const mine = box?.trips.filter((t) => !box.me || t.by === box.me.id) ?? [];
    return {
        ready: box !== null, offline, told, me: box?.me ?? null, trips: mine, begin, say, again,
        card: async (t: Kept, code: string, reason: CardReason) => { const got = await online(t, (id) => api.openCard(t.centre, id, { code, reason })); if (got) await put(t.key, (x) => ({ ...x, page: got.trip })); return got !== null; },
        code: (t: Kept) => online(t, (id) => api.tripCode(t.centre, id)),
        drop: (key: string) => put(key, (t) => ({ ...t, refused: [] })),
    };
}
export type Trips = ReturnType<typeof useTrips>;

/** At least 76 points high: it is hit with one thumb, in a car that moves. */
function Big({ label, on, onPress, area = 'store' }: { label: string; on?: boolean; onPress: () => void; area?: keyof typeof areas }) {
    const c = areas[area];
    return <Pressable accessibilityRole="button" accessibilityLabel={label} accessibilityState={{ selected: !!on }} onPress={onPress} style={({ pressed }) => [{ flexGrow: 1, flexBasis: '45%', minHeight: 76, borderRadius: 20, borderWidth: 2, borderColor: c.base, backgroundColor: on ? c.base : c.tint, alignItems: 'center', justifyContent: 'center', padding: 10 }, pressed && { opacity: 0.6 }]}><T look="head" style={{ fontSize: 19, textAlign: 'center', color: on ? '#fff' : undefined }}>{label}</T></Pressable>;
}
const Grid = ({ children }: { children: React.ReactNode }) => <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 10 }}>{children}</View>;

type Tab = 'see' | 'do' | 'values' | 'words' | 'time';
function Record({ t, say }: { t: Kept; say: (kind: LineKind, body: Record<string, unknown>) => Promise<boolean> }) {
    const v = tripView(t);
    const [tab, setTab] = useState<Tab>('see');
    const [ask, setAsk] = useState<Tap | null>(null);
    const [words, setWords] = useState('');
    const [values, setValues] = useState<{ [key: string]: string }>({});
    const next = nextTime(v.lines);
    const last = v.lines.filter((l) => !l.gone).at(-1);
    const typed = Object.fromEntries(Object.entries(values).filter(([, x]) => x.trim()));
    return (
        <>
            {next && <Button area="store" icon={Siren} label={next.title} onPress={() => void say('tap', { tap: next.key })} />}
            {last && <View accessibilityLiveRegion="polite" style={{ flexDirection: 'row', alignItems: 'center', gap: 10, backgroundColor: '#e3f6ec', borderRadius: 18, padding: 10 }}><Check size={20} /><T look="strong" style={{ flex: 1 }}>{`${last.clock} ${lineWords(last)}`}</T><Pressable accessibilityRole="button" accessibilityLabel="Take it back" onPress={() => void say('undo', { key: last.key })} style={{ minWidth: 52, minHeight: 52, alignItems: 'center', justifyContent: 'center' }}><Undo2 size={24} /></Pressable></View>}
            <Chips name="Write down" options={{ see: tapGroups.see, do: tapGroups.do, values: 'Measured', words: 'Words', time: tapGroups.time }} value={tab} onChange={(k) => { setTab(k); setAsk(null); setWords(''); }} />
            {ask ? <Card title={ask.title}><Field label={ask.ask!} value={words} onChangeText={setWords} maxLength={300} autoFocus /><Button icon={Check} label={ask.title} onPress={() => { if (words.trim()) void say('tap', { tap: ask.key, words: words.trim() }).then((ok) => { if (ok) { setAsk(null); setWords(''); } }); }} /><Button quiet label="Back" onPress={() => setAsk(null)} /></Card>
                : tab === 'values' ? <Card title="Measured" note="Type only what you know">
                    {tripMeasures.map((m) => <Field key={m.key} big label={`${m.title}, ${m.unit}`} keyboardType="decimal-pad" value={values[m.key] ?? ''} onChangeText={(x) => setValues({ ...values, [m.key]: x })} error={x(m, values[m.key])} />)}
                    <Chips name="Awake" options={awakeWords} value={values.awake ?? ''} onChange={(k) => setValues({ ...values, awake: k })} />
                    <Button icon={Check} label="Write it down" onPress={() => { if (Object.keys(typed).length && !tripMeasures.some((m) => x(m, values[m.key])) && !!typed.systolic === !!typed.diastolic) void say('values', { values: typed }).then((ok) => { if (ok) setValues({}); }); }} />
                    {!!typed.systolic !== !!typed.diastolic && <T look="strong">Blood pressure has two numbers.</T>}
                </Card>
                : tab === 'words' ? <Card title="Words"><Field label="What happened, what is hurt, and where?" multiline maxLength={1000} value={words} onChangeText={setWords} /><Button icon={Check} label="Write it down" onPress={() => { if (words.trim()) void say('words', { words: words.trim() }).then((ok) => { if (ok) setWords(''); }); }} /></Card>
                : <Grid>{taps.filter((k) => k.group === tab).map((k) => <Big key={k.key} label={k.title} onPress={() => { if (k.ask) { setWords(''); setAsk(k); } else void say('tap', { tap: k.key }); }} />)}</Grid>}
        </>
    );
}
/** The limits only catch typing mistakes. */
function x(m: (typeof tripMeasures)[number], typed = ''): string | undefined {
    if (!typed.trim()) return undefined;
    const n = Number(typed.replace(',', '.'));
    return Number.isNaN(n) ? 'Type a number.' : n < m.min || n > m.max ? `Between ${m.min} and ${m.max}.` : undefined;
}

function WhoIs({ t, say, onDone }: { t: Kept; say: (kind: LineKind, body: Record<string, unknown>) => Promise<boolean>; onDone: () => void }) {
    const [w, setW] = useState(tripView(t).who);
    return <Card title="Who is it?" note="Leave empty what you do not know"><Chips name="Sex" options={sexWords} value={w.sex} onChange={(sex) => setW({ ...w, sex: sex as Sex })} /><Field label="Name" value={w.name} onChangeText={(name) => setW({ ...w, name })} autoComplete="off" /><Field label="Age, about" value={w.age} onChangeText={(age) => setW({ ...w, age })} autoComplete="off" /><Button icon={Check} label="Save who it is" onPress={() => void say('who', { ...w }).then((ok) => { if (ok) onDone(); })} /></Card>;
}

function CardPart({ t, trips }: { t: Kept; trips: Trips }) {
    const [reason, setReason] = useState<CardReason | ''>('');
    const [code, setCode] = useState('');
    const [wrong, setWrong] = useState<string | undefined>();
    const [busy, setBusy] = useState(false);
    const c = t.page?.card && Date.parse(t.page.card.until) > Date.now() ? t.page.card : null;
    const open = async (typed: string) => { if (!reason) { setWrong('Say why you open it. The patient sees the reason.'); return; } setBusy(true); setWrong(undefined); if (await trips.card(t, typed, reason)) setCode(''); setBusy(false); };
    if (!c) return (
        <Card title="Emergency card" note="In the wallet, on the phone or on the fridge">
            <Chips name="Why do you open it?" options={cardReasons} value={reason} onChange={(k) => { setReason(k as CardReason); setWrong(undefined); }} error={wrong} />
            <Scan label="The 12 numbers of the card" value={code} onChange={setCode} onCode={(got) => { setCode(got); void open(got); }} />
            <Button icon={CreditCard} label="Open the card" busy={busy} onPress={() => void open(code)} />
            <T look="mute">{`The patient gets a message, and sees your name and the reason. ${withoutCard}`}</T>
        </Card>
    );
    const part = (title: string, lines: string[], none: string) => <View accessible><T look="strong">{title}</T>{lines.length ? lines.map((l) => <T key={l} look="head" style={{ fontSize: 19 }}>{l}</T>) : <T>{none}</T>}</View>;
    const written = tripView(t).lines.some((l) => l.kind === 'card' && !l.gone);
    return (
        <Card title={c.name} note={`Born ${dayText(c.birthDate)}. Is this the person? Nobody has checked these words.`}>
            {part('Must not get', c.allergies, 'Nothing is written. That does not mean that there is nothing.')}{part('Takes', c.medicines, 'Nothing is written.')}{part('Has', c.illnesses, 'Nothing is written.')}{!!c.more && <T>{c.more}</T>}
            {!written && <Button icon={Check} label="Write it into the trip" onPress={() => void trips.say(t.key, 'card', { words: cardWords(c) })} />}
            {tripView(t).who.name !== c.name && <Button quiet label="It is this person" onPress={() => void trips.say(t.key, 'who', { name: c.name, age: ageOn(c.birthDate), sex: tripView(t).who.sex })} />}
            {c.contacts.map((p) => <Button key={p.phone} quiet icon={Phone} label={`Call ${p.name}${p.who ? `, ${p.who}` : ''}`} onPress={() => call(p.phone)} />)}
        </Card>
    );
}

function Sheet({ t }: { t: Kept }) {
    const h = handoverOf(tripView(t).lines);
    const rows = (title: string, list: { clock: string; text: string }[]) => list.length > 0 && <View style={{ gap: 4 }}><T look="strong">{title}</T>{list.map((r, i) => <T key={i}>{`${r.clock}  ${r.text}`}</T>)}</View>;
    return <Card title={whoWords(tripView(t).who)} note="Read this first">{h.card.map((c, i) => <T key={i} style={{ backgroundColor: '#fff1cf', borderRadius: 14, padding: 10 }}>{c}</T>)}{rows('What was done', h.did)}{h.measured.length > 0 && <View style={{ gap: 4 }}><T look="strong">Measured, the newest</T>{h.measured.map((m) => <T key={m.title}>{`${m.title} ${m.now}, at ${m.clock}${m.before ? `, before ${m.before}` : ''}`}</T>)}</View>}{rows('What the crew saw', h.saw)}{rows('In the words of the crew', h.said)}{rows('When', h.times)}</Card>;
}

function HandOver({ t, trips }: { t: Kept; trips: Trips }) {
    const v = tripView(t);
    const [way, setWay] = useState<'here' | 'link' | 'phone' | 'end' | ''>(v.to?.here ? 'here' : '');
    const [code, setCode] = useState<{ address: string; picture: string } | null>(null);
    const [p, setP] = useState({ name: '', job: '', place: '' });
    const [busy, setBusy] = useState(false);
    const say = (kind: LineKind, body: Record<string, unknown>) => trips.say(t.key, kind, body);
    return (
        <>
            <Grid><Big area="money" label="To our centre" on={way === 'here'} onPress={() => setWay('here')} /><Big area="money" label="To another hospital" on={way === 'link'} onPress={() => setWay('link')} /><Big area="money" label="On this phone" on={way === 'phone'} onPress={() => setWay('phone')} /><Big area="setup" label="No handover" on={way === 'end'} onPress={() => setWay('end')} /></Grid>
            {way === 'here' && <Card title={v.to?.here ? 'Our team knows that you come' : 'When will you be there?'} note={v.to?.here ? 'Somebody there opens the trip, reads it and takes over.' : 'Our team sees it at once.'}><Grid>{[5, 10, 20, 30].map((m) => <Big key={m} area="money" label={`${m} minutes`} onPress={() => void say('to', { here: true, minutes: m })} />)}</Grid>{v.to?.here && <Button quiet label="We go to another place" onPress={() => void say('to', { here: false, minutes: null })} />}</Card>}
            {way === 'link' && <Card title="The other person scans this" note="It works once, for 2 hours. No account is needed.">{code ? <><View accessible accessibilityRole="image" accessibilityLabel="Code for the person who takes over" style={{ alignSelf: 'center', width: 264, height: 264, backgroundColor: '#fff' }}><SvgXml xml={atob(code.picture.split(',')[1]!).replace(/^<\?xml[^>]*\?>/, '')} width="100%" height="100%" /></View><T testID="over-link" selectable look="mute">{code.address}</T></> : <Button icon={QrCode} label="Show the code" busy={busy} onPress={() => { setBusy(true); void trips.code(t).then((c) => { setBusy(false); if (c) setCode(c.code); }); }} />}<T>No internet? Use “On this phone”.</T></Card>}
            {way === 'phone' && <><T look="strong">Give this phone to the person who takes over.</T><Sheet t={t} /><Card title="I have read it, and I take over"><Field label="Your name" value={p.name} onChangeText={(name) => setP({ ...p, name })} autoComplete="off" /><Field label="Your work, for example nurse" value={p.job} onChangeText={(job) => setP({ ...p, job })} autoComplete="off" /><Field label="Hospital or clinic" value={p.place} onChangeText={(place) => setP({ ...p, place })} autoComplete="off" /><Button icon={Check} label="I take over" onPress={() => { if (Object.values(p).every((w) => w.trim().length > 1)) void say('handed', { name: p.name.trim(), job: p.job.trim(), place: p.place.trim() }); }} />{!Object.values(p).every((w) => w.trim().length > 1) && <T look="mute">All three have to be filled in.</T>}</Card></>}
            {way === 'end' && <Card title="Why does it end here?">{(Object.entries(tripEnds) as [TripEnd, string][]).map(([k, title]) => <Button key={k} quiet label={title} onPress={() => void say('end', { why: k })} />)}</Card>}
        </>
    );
}

/** One trip at a time, large, for one hand. */
export function TripScreen({ trips }: { trips: Trips }) {
    const [open, setOpen] = useState<string | null>(null);
    const [part, setPart] = useState<'now' | 'who' | 'card' | 'over'>('now');
    const [done, setDone] = useState<string | null>(null);
    const t = trips.trips.find((x) => x.key === open) ?? (trips.trips.length === 1 ? trips.trips[0] : undefined);
    const v = t && tripView(t);
    const waits = trips.trips.reduce((n, x) => n + x.waiting.length, 0);
    const over = v && v.state !== 'on';
    const taken = v?.takenBy ?? null;
    useEffect(() => { if (over) setDone(taken ? `${taken} has taken over` : 'The trip has ended'); }, [over, taken]);
    const begin = async () => { setDone(null); const key = await trips.begin(); if (key) { setOpen(key); setPart('now'); } };
    return (
        <>
            {trips.offline && <View accessible style={{ flexDirection: 'row', gap: 10, backgroundColor: '#fff1cf', borderRadius: 18, padding: 13 }}><WifiOff size={20} /><T look="strong" style={{ flex: 1 }}>No internet. Go on: this phone keeps every tap, locked, and sends it later.</T></View>}
            {trips.offline && waits > 0 && <View accessible style={{ flexDirection: 'row', gap: 10, backgroundColor: '#e7ebff', borderRadius: 18, padding: 13 }}><Send size={20} /><T look="strong" style={{ flex: 1 }}>{`${waits} ${waits === 1 ? 'tap waits' : 'taps wait'} to be sent`}</T></View>}
            {trips.trips.filter((x) => x.refused.length).map((x) => <Card key={`no${x.key}`} title="Not written down" note={x.refused[0]!.why}>{x.refused.map((r) => <T key={r.line.key}>{lineWords(r.line) || r.line.kind}</T>)}<Button quiet label="I have told the next person" onPress={() => void trips.drop(x.key)} /></Card>)}
            {done && <Panel area="money"><T look="title">{done}</T><T>{waits ? 'This phone sends it as soon as there is internet.' : 'Everything is written down. Thank you.'}</T></Panel>}
            {(!t || over) && trips.ready && <>
                {!done && <Panel area="store"><T look="title">No trip is open</T><T style={{ fontSize: 18 }}>Large buttons, one tap each. It works without internet too.</T></Panel>}
                <Button area="store" icon={Siren} label="Begin a trip" onPress={() => void begin()} />
                {trips.me?.emergency.map((n) => <Button key={n.number} quiet icon={Phone} label={`${n.title} ${n.number}`} onPress={() => call(n.number)} />)}
            </>}
            {!over && trips.trips.filter((x) => x !== t && tripView(x).state === 'on').map((x) => <Button key={x.key} quiet icon={Siren} label={`Open: ${whoWords(tripView(x).who)}${x.page ? `, trip ${x.page.number}` : ''}`} onPress={() => { setOpen(x.key); setPart('now'); }} />)}
            {t && v && !over && <>
                <Panel area="store"><T look="title">{whoWords(v.who)}</T><T>{t.page ? `Trip ${t.page.number}` : 'Kept on this phone'}{v.to?.here ? ', comes to our centre' : ''}</T></Panel>
                <Chips name="Part of the trip" options={{ now: 'Now', who: 'Who', card: 'Card', over: 'Hand over' }} value={part} onChange={(k) => setPart(k as typeof part)} />
                {part === 'now' && <Record key={t.key} t={t} say={(k, b) => trips.say(t.key, k, b)} />}
                {part === 'who' && <WhoIs key={t.key} t={t} say={(k, b) => trips.say(t.key, k, b)} onDone={() => setPart('now')} />}
                {part === 'card' && <CardPart t={t} trips={trips} />}
                {part === 'over' && <HandOver key={t.key} t={t} trips={trips} />}
                <Card title="Written down" note="The newest first">{v.lines.length ? [...v.lines].reverse().slice(0, 30).map((l) => <T key={l.key} style={l.gone ? { textDecorationLine: 'line-through', color: '#5b6278' } : undefined}>{`${l.clock}  ${lineWords(l)}`}</T>) : <T>Nothing yet.</T>}</Card>
            </>}
        </>
    );
}
export type { TripPage };
