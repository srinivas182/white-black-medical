import { ApiError, type Message } from '@bwm/api';
import { newKey } from '@bwm/domain/bill';
import { checkRules, walked, type WalkList as List, type WalkPack } from '@bwm/domain/checks';
import { everyWords } from '@bwm/domain/quality';
import { Button, Card, Chips, Field, Panel, T, Tiles, useSession } from '@bwm/mobile';
import { Camera, Check, ListChecks, Send, WifiOff } from '@bwm/mobile/icons';
import { useCallback, useEffect, useRef, useState } from 'react';
import { AppState, Image, View } from 'react-native';
import { day } from './patient-words';
import { addKept, photoWords, takePhoto } from './photo';
import { draft, readWalks, writeWalks, type KeptWalk, type Walk, type WalkBox, type WalkTick } from './walk-box';

/** No line, or our server has a bad moment: nothing is wrong with the walk itself. */
const later = (e: ApiError): boolean => e.status === 0 || e.status === 429 || e.status >= 500 || e.signedOut || e.needsSecondStep || e.tooOld;
const frameOf = { gap: 9, borderWidth: 1.5, borderColor: '#dfe3ee', borderRadius: 18, padding: 13 } as const;
const answers: Record<WalkTick, string> = { yes: 'Yes', no: 'No', none: 'Not here' };

function formOf(w: KeptWalk): { form: FormData; clean: () => void } {
    const form = new FormData();
    const files: (() => void)[] = [];
    form.append('key', w.key); form.append('at', w.at); form.append('place', w.place); form.append('words', w.words);
    for (const [k, v] of Object.entries(w.ticks)) form.append(`ticks[${k}]`, v);
    for (const [k, v] of Object.entries(w.notes)) if (w.ticks[k] === 'no' && v.trim()) form.append(`notes[${k}]`, v);
    for (const [k, v] of Object.entries(w.photos)) if (w.ticks[k] === 'no') files.push(addKept(form, `photos[${k}]`, v));
    if (w.clear) form.append('clear', '1');
    return { form, clean: () => files.forEach((f) => f()) };
}

/** centre: null when the app was opened without internet. Then the lists on the phone count. */
export function useWalks(centre: string | null) {
    const { api } = useSession();
    const [box, setBox] = useState<WalkBox | null>(null);
    const [offline, setOffline] = useState(centre === null);
    const [told, setTold] = useState<Message | null>(null);
    const [busy, setBusy] = useState(true);
    const now = useRef<WalkBox>({ pack: null, waiting: [] });
    const sending = useRef(false);
    const save = useCallback(async (change: Partial<WalkBox>) => { now.current = { ...now.current, ...change }; const ok = await writeWalks(now.current); setBox(now.current); return ok; }, []);
    const again = useCallback(async () => {
        if (sending.current) return;
        sending.current = true; setBusy(true);
        try {
            const at = centre ?? now.current.pack?.centre;
            let pack: WalkPack | null = null;
            if (at) try { pack = (await api.checks(at)).pack; setOffline(false); } catch (e) { if (!(e instanceof ApiError)) throw e; if (later(e)) setOffline(true); else { await save({ pack: null }); setTold(e.shown); } }
            const me = pack?.meId ?? now.current.pack?.meId;
            let sent = 0;
            for (const w of now.current.waiting.filter((x) => !x.no && x.by === me)) {
                const { form, clean } = formOf(w);
                try { await api.sendWalk(w.centre, w.list, form); sent++; await save({ waiting: now.current.waiting.filter((x) => x.key !== w.key) }); } catch (e) {
                    if (!(e instanceof ApiError)) throw e;
                    if (later(e)) { setOffline(true); break; }
                    await save({ waiting: now.current.waiting.map((x) => (x.key === w.key ? { ...x, no: e.shown.text } : x)) });
                } finally { clean(); }
            }
            if (sent) { setTold({ kind: 'done', title: sent === 1 ? 'The walk is saved' : `${sent} walks are saved`, text: 'What was not fine stands with the quality lead now.' }); if (at) pack = await api.checks(at).then((r) => r.pack).catch(() => pack); }
            if (pack) await save({ pack });
        } finally { sending.current = false; setBusy(false); }
    }, [api, centre, save]);
    useEffect(() => {
        void readWalks().then((b) => { now.current = b; setBox(b); return again(); });
        const timer = setInterval(() => { if (now.current.waiting.some((w) => !w.no)) void again(); }, 20_000);
        const awake = AppState.addEventListener('change', (to) => { if (to === 'active') void again(); });
        return () => { clearInterval(timer); awake.remove(); };
    }, [again]);
    /** First kept, then sent. */
    const keep = async (walk: Walk, name: string): Promise<boolean> => {
        const pack = now.current.pack;
        if (!pack) return false;
        setTold(null);
        const before = now.current.waiting;
        if (!(await save({ waiting: [...before, { ...walk, name, key: newKey(), at: new Date().toISOString(), centre: pack.centre, by: pack.meId, no: null }] }))) {
            now.current = { ...now.current, waiting: before };
            setBox(now.current);
            setTold({ kind: 'failed', title: 'This phone is full', text: 'We could not keep it. Make some room, or take a photo out, and tap again.' });
            return false;
        }
        void again();
        return true;
    };
    return { pack: box?.pack ?? null, waiting: box?.waiting.filter((w) => !w.no) ?? [], refused: box?.waiting.filter((w): w is KeptWalk & { no: string } => !!w.no) ?? [], ready: box !== null, offline, told, setTold, busy, again, keep, usePack: (pack: WalkPack) => save({ pack }), drop: (key: string) => save({ waiting: now.current.waiting.filter((w) => w.key !== key) }) };
}
export type Walks = ReturnType<typeof useWalks>;

/** One photo of a place or a thing. */
export function PhotoButton({ about, value, onChange }: { about: string; value: string | undefined; onChange: (photo: string | null) => void }) {
    const [no, setNo] = useState(false);
    const take = async () => { const uri = await takePhoto(); setNo(uri === 'no'); if (uri && uri !== 'no') onChange(await photoWords(uri)); };
    return (
        <View style={{ gap: 9 }}>
            {value ? <><Image source={{ uri: `data:image/jpeg;base64,${value}` }} accessibilityLabel={`Your photo: ${about}`} style={{ width: '100%', height: 190, borderRadius: 16 }} resizeMode="cover" /><Button quiet label="Take the photo out" about={about} onPress={() => onChange(null)} /></> : <Button quiet icon={Camera} label="Take a photo" about={about} onPress={() => void take()} />}
            {no && <T look="strong" accessibilityRole="alert" style={{ color: '#a3122a' }}>This phone does not let the app use the camera. Allow it in the settings of the phone.</T>}
        </View>
    );
}

export function ClearPhotos({ on, onChange }: { on: boolean; onChange: (on: boolean) => void }) {
    return <View style={{ backgroundColor: '#fff1cf', borderRadius: 18, padding: 13, gap: 9 }}><T>Look at the photos once more. No person, no name and no paper of a patient may be on them.</T><Chips name="Is that so?" options={{ yes: 'Yes, I looked' }} value={on ? 'yes' : ''} onChange={() => onChange(!on)} /></View>;
}

function DoWalk({ l, start, walks, me, onDone }: { l: List; start: Walk | null; walks: Walks; me: string; onDone: () => void }) {
    const [w, setW] = useState<Walk>(start ?? { list: l.id, place: '', ticks: {}, notes: {}, photos: {}, words: '', clear: false });
    const [wrong, setWrong] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const set = (change: Partial<Walk>) => { const next = { ...w, ...change }; setW(next); setWrong(null); void draft.write({ ...next, by: me }); };
    const { done, left } = walked(l.lines, w.ticks);
    const photos = Object.keys(w.photos).filter((k) => w.ticks[k] === 'no');
    const photo = (key: string, words: string | null) => { const { [key]: _, ...rest } = w.photos; set({ photos: words ? { ...rest, [key]: words } : rest, clear: false }); };
    const finish = async () => {
        const lacks = !w.place.trim() ? 'Say where you looked.' : left.length ? `${left.length} ${left.length === 1 ? 'point waits' : 'points wait'} for an answer: ${l.lines.find((x) => x.key === left[0])?.text}` : photos.length > checkRules.photosMost ? `At most ${checkRules.photosMost} photos in one walk.` : photos.length && !w.clear ? 'Look at the photos once more, and say so.' : null;
        if (lacks) { setWrong(lacks); return; }
        setBusy(true);
        const ok = await walks.keep({ ...w, photos: Object.fromEntries(photos.map((k) => [k, w.photos[k]!])) }, l.name);
        setBusy(false);
        if (ok) { await draft.write(null); onDone(); }
    };
    return (
        <>
            <Panel area="centres"><T look="title">{l.name}</T><T>{`${done} of ${l.lines.length} answered`}</T></Panel>
            <Card title="Where are you?"><Field label="Room or place" maxLength={60} value={w.place} onChangeText={(place) => set({ place })} />{l.places.length > 0 && <Chips name="Or choose" options={Object.fromEntries(l.places.map((p) => [p, p]))} value={w.place} onChange={(place) => set({ place })} />}</Card>
            {l.lines.map((x) => (
                <View key={x.key} style={frameOf}>
                    <Chips name={x.text} options={answers} value={w.ticks[x.key] ?? ''} onChange={(t) => set({ ticks: { ...w.ticks, [x.key]: t as WalkTick } })} />
                    {w.ticks[x.key] === 'no' && <><Field label="What is wrong? No names" maxLength={200} value={w.notes[x.key] ?? ''} onChangeText={(t) => set({ notes: { ...w.notes, [x.key]: t } })} /><PhotoButton about={x.text} value={w.photos[x.key]} onChange={(p) => photo(x.key, p)} /></>}
                </View>
            ))}
            <Field label="Anything to add? No names" multiline maxLength={1000} value={w.words} onChangeText={(words) => set({ words })} />
            {photos.length > 0 && <ClearPhotos on={w.clear} onChange={(clear) => set({ clear })} />}
            {wrong && <T look="strong" accessibilityRole="alert" style={{ color: '#a3122a' }}>{wrong}</T>}
            <Button icon={Check} label="Save the walk" busy={busy} onPress={() => void finish()} />
            <Button quiet label="Go on later" onPress={onDone} />
        </>
    );
}

/** The lists of the centre. Works without internet, once it was open with internet. */
export function WalkList({ walks, children }: { walks: Walks; children?: React.ReactNode }) {
    const [open, setOpen] = useState<string | null>(null);
    const [begun, setBegun] = useState<Walk | null>(null);
    const { pack, waiting } = walks;
    const me = pack?.meId;
    useEffect(() => { if (open === null) void draft.read().then((w) => setBegun(w && w.by === me ? w : null)); }, [open, me]);
    const list = pack?.lists.find((l) => l.id === open);
    if (pack && list) return <DoWalk key={list.id} l={list} start={begun?.list === list.id ? begun : null} walks={walks} me={pack.meId} onDone={() => setOpen(null)} />;
    const lists = pack ? [...pack.lists].sort((a, b) => Number(b.late) - Number(a.late)) : [];
    const late = lists.filter((l) => l.late).length;
    return (
        <>
            {walks.offline && <View accessible style={{ flexDirection: 'row', gap: 10, backgroundColor: '#fff1cf', borderRadius: 18, padding: 13 }}><WifiOff size={20} /><T look="strong" style={{ flex: 1 }}>No internet. You can still walk: this phone keeps it, locked, and sends it later.</T></View>}
            {waiting.length > 0 && <View accessible style={{ flexDirection: 'row', gap: 10, backgroundColor: '#e7ebff', borderRadius: 18, padding: 13 }}><Send size={20} /><T look="strong" style={{ flex: 1 }}>{`${waiting.length} ${waiting.length === 1 ? 'walk waits' : 'walks wait'} to be sent`}</T></View>}
            {walks.refused.map((w) => <Card key={w.key} title={`${w.name}, ${w.place}: not taken`} note={w.no}><T>{`Not fine: ${Object.values(w.ticks).filter((t) => t === 'no').length}. Do the walk again, or tell the quality lead.`}</T><Button quiet label="Take it off this phone" about={w.name} onPress={() => void walks.drop(w.key)} /></Card>)}
            {!pack && walks.ready && !walks.busy && <Panel area="day"><T look="title">No list on this phone</T><T>Open this page once where there is internet.</T></Panel>}
            {pack && <>
                {pack.walks && <><Panel area="centres"><T look="title">{late ? `${late} ${late === 1 ? 'walk is' : 'walks are'} due` : 'All walks are done'}</T><T>{late ? 'Ten minutes with open eyes.' : 'You can always look once more.'}</T></Panel>
                    <Tiles tiles={[{ area: 'centres', icon: ListChecks, value: String(late), label: 'Walks to do' }, { area: 'day', icon: Check, value: String(pack.tasks.length), label: 'Tasks for you' }]} /></>}
                {pack.walks && lists.map((l) => (
                    <View key={l.id} style={frameOf}><T look="head" style={{ fontSize: 20 }}>{l.name}</T><T look="mute">{`${l.lines.length} points. ${everyWords[l.every] ?? ''}. ${l.last ? `Last ${day(l.last)}, ${l.place}` : 'Never done yet'}`}</T>
                        <Button quiet={!l.late && begun?.list !== l.id} icon={ListChecks} label={begun?.list === l.id ? 'Go on' : 'Begin'} about={l.name} onPress={() => { void draft.read().then((w) => { setBegun(w && w.by === me ? w : null); setOpen(l.id); }); }} /></View>
                ))}
                {children}
            </>}
        </>
    );
}
