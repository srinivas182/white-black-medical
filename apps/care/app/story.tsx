import { ApiError, type Message } from '@bwm/api';
import { ink, status } from '@bwm/design';
import { addPrompt, putInto } from '@bwm/domain/ai-note';
import { newKey } from '@bwm/domain/bill';
import { farNow, findInStory, longestPart, noteParts, valuesInWords, type NoteBody, type StoryPage } from '@bwm/domain/note';
import { imageSays, type ImageState } from '@bwm/domain/imaging';
import { sampleSays, type SampleState } from '@bwm/domain/lab';
import { byMonth, entryKinds, setsOf, type Entry, type EntryKind } from '@bwm/domain/passport';
import { numberText, trendFrom, trendOf, trends } from '@bwm/domain/vitals';
import { Button, Card, Chips, Field, Panel, Screen, StoryLine, T, Tiles, Trend, useLoad, useSession } from '@bwm/mobile';
import { BookHeart, CalendarDays, HeartPulse, MessageCircle, NotebookPen, ScrollText, Square, SquareCheckBig, Stethoscope } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Pressable, View } from 'react-native';
import { FollowItem } from '../follow';
import { QuickDraft, SecondDoctor } from '../note-help';
import { OrderHere, UnderResult } from '../orders';
import { day } from '../patient-words';
import { useRefused, useWork } from '../work';

const when = (at: string) => (at.length > 10 ? `${day(at.slice(0, 10))}, ${at.slice(11)}` : day(at));

export default function Story() {
    const { patient = '' } = useLocalSearchParams<{ patient: string }>();
    return <Open key={patient} patient={patient} />;
}

function Red({ children }: { children: ReactNode }) { return <View accessibilityRole="alert" style={{ backgroundColor: '#fde7ea', borderRadius: 20, padding: 14 }}><T look="strong" style={{ color: status.bad }}>{children}</T></View>; }

function Tick({ on, title, note, onPress }: { on: boolean; title: string; note: string; onPress: () => void }) {
    return <Pressable accessibilityRole="checkbox" accessibilityLabel={title} accessibilityState={{ checked: on }} aria-checked={on} onPress={onPress} style={{ minHeight: 54, flexDirection: 'row', gap: 12, borderRadius: 18, borderWidth: 1.5, borderColor: ink.line, padding: 13 }}>{on ? <SquareCheckBig size={25} color={ink.text} /> : <Square size={25} color={ink.mute} />}<View style={{ flex: 1 }}><T look="strong">{title}</T><T look="mute">{note}</T></View></Pressable>;
}

function Write({ page, onDone, onBack }: { page: StoryPage; onDone: () => Promise<void>; onBack: () => void }) {
    const { place } = useWork();
    const { api, signOut } = useSession();
    const [body, setBody] = useState<NoteBody>(page.draft?.body ?? {});
    const [help, setHelp] = useState(page.help?.mine?.id);
    const [template, setTemplate] = useState('');
    const prompts = page.templates?.find((t) => t.key === template)?.prompts;
    const [second, setSecond] = useState({ doctor: page.second?.doctors.length === 1 ? page.second.doctors[0]!.id : '', question: '', urgent: false });
    const [who, setWho] = useState({ closed: page.closedFirst, open: false });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [said, setSaid] = useState(page.draft ? `Kept as a draft, ${when(page.draft.at)}` : '');
    const [busy, setBusy] = useState(false);
    const [key] = useState(newKey);
    const waits = useRef<ReturnType<typeof setTimeout> | null>(null);
    const last = useRef<Promise<void>>(Promise.resolve());
    const typed = useRef<NoteBody | null>(null);
    const flush = () => {
        if (waits.current) clearTimeout(waits.current);
        waits.current = null;
        const words = typed.current;
        typed.current = null;
        if (words) last.current = last.current.then(() => api.keepNote(place.id, page.patient.id, words).then(() => setSaid('Kept as a draft'), () => setSaid('Not kept: no connection. Leave this screen open.')));
    };
    // The last words are kept when the screen closes.
    // eslint-disable-next-line react-hooks/exhaustive-deps
    useEffect(() => () => flush(), []);
    const type = (k: keyof NoteBody, text: string) => { const next = { ...body, [k]: text }; setBody(next); setErrors({}); typed.current = next; setSaid('Typing'); if (waits.current) clearTimeout(waits.current); waits.current = setTimeout(flush, 1200); };
    const today = valuesInWords(page.entries, page.today);
    const sign = async () => {
        setBusy(true); setErrors({});
        if (waits.current) clearTimeout(waits.current);
        typed.current = null;
        await last.current;
        try { await api.signNote(place.id, page.patient.id, { key, body, ...who, ...(help && { help }), ...(page.second && second) }); await onDone(); } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            typed.current = body; flush();
            if (e.signedOut) await signOut(); else setErrors(Object.keys(e.fields).length ? e.fields : { body: e.shown.text });
        } finally { setBusy(false); }
    };
    return (
        <Card title="Note" note="Fill in only what you need. Nobody else sees it before you sign.">
            {page.help && <QuickDraft patient={page.patient.id} offer={page.help} onTake={(taken, id) => { const next = putInto(body, taken); setBody(next); setHelp(id); typed.current = next; flush(); }} />}
            {!!page.templates?.length && <Chips name="Words to think of" options={Object.fromEntries(page.templates.map((t) => [t.key, t.title]))} value={template} onChange={(k) => setTemplate(k === template ? '' : k)} />}
            {noteParts.map((p) => <View key={p.key} style={{ gap: 8 }}><Field label={p.title} multiline maxLength={longestPart} value={body[p.key] ?? ''} placeholder={p.hint} onChangeText={(t) => type(p.key, t)} error={errors[`body.${p.key}`]} />{!!prompts?.[p.key]?.length && <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>{prompts[p.key]!.filter((x) => !body[p.key]?.includes(`${x}:`)).map((x) => <Pressable key={x} accessibilityRole="button" accessibilityLabel={`Add ${x}`} onPress={() => type(p.key, addPrompt(body[p.key] ?? '', x))} style={{ minHeight: 44, justifyContent: 'center', borderRadius: 22, borderWidth: 1.5, borderStyle: 'dashed', borderColor: ink.mute, paddingHorizontal: 14 }}><T>{`+ ${x}`}</T></Pressable>)}</View>}{p.key === 'found' && !!today && !body.found?.includes(today) && <Button quiet icon={HeartPulse} label="Add the values of today" onPress={() => type('found', [body.found, today].filter(Boolean).join('\n'))} />}</View>)}
            {page.orders && <OrderHere patient={page.patient.id} o={page.orders} today={page.today} reason={who.closed ? '' : (body.reason ?? '')} plan={body.plan ?? ''} onPlan={(text) => type('plan', text)} />}
            <Tick on={who.open && !who.closed} title="The patient can read all of it" note="Without this, only the part for the patient." onPress={() => setWho((w) => ({ closed: false, open: !w.open }))} />
            <Tick on={who.closed} title="Private: only I can read it" note="Colleagues see that it exists. Do not hide what they need for safe care." onPress={() => setWho((w) => ({ closed: !w.closed, open: false }))} />
            {page.second && <>
                <T look="strong">A doctor signs this too</T>
                {page.second.doctors.length === 0 ? <T look="strong" accessibilityRole="alert" style={{ color: status.bad }}>No doctor works here now. Ask the owner.</T> : <Chips name="Which doctor works with you today?" options={Object.fromEntries(page.second.doctors.map((d) => [d.id, d.name]))} value={second.doctor} error={errors.doctor} onChange={(doctor) => { setSecond((s) => ({ ...s, doctor })); setErrors({}); }} />}
                <Field label="Your question, if you have one" value={second.question} onChangeText={(question) => setSecond((s) => ({ ...s, question }))} maxLength={500} autoComplete="off" />
                <Tick on={second.urgent} title="It cannot wait" note="The doctor gets a message now." onPress={() => setSecond((s) => ({ ...s, urgent: !s.urgent }))} />
            </>}
            {!!errors.body && <T look="strong" accessibilityRole="alert" style={{ color: status.bad }}>{errors.body}</T>}
            <Button icon={NotebookPen} label="Sign the note" busy={busy} onPress={() => void sign()} />
            {!!said && <T look="mute" accessibilityLiveRegion="polite">{said}</T>}
            <Button quiet label="Close" onPress={onBack} />
        </Card>
    );
}

function Under({ e, busy, turn }: { e: Entry; busy: boolean; turn: (open: boolean) => void }) {
    const n = e.note;
    if (!n || n.locked) return null;
    return (
        <>
            {n.late && <T>Written later, on {when(n.signed)}: {n.late}</T>}
            {n.older[0] && <T>Corrected on {when(n.signed)}: {n.older[0].why}</T>}
            <T look="mute">{n.closed ? 'Only you can read it' : n.open ? 'The patient can read all of it' : 'For the care team'}</T>
            {n.mine && !n.closed && <Button quiet busy={busy} label={n.open ? 'Close for the patient' : 'Let the patient read it'} onPress={() => turn(!n.open)} />}
        </>
    );
}

function Open({ patient }: { patient: string }) {
    const { place, home } = useWork();
    const { api, signOut } = useSession();
    const router = useRouter();
    const { data: page, message, busy, again } = useLoad((a) => a.story(place.id, patient), useRefused());
    const [writing, setWriting] = useState(false);
    const [told, setTold] = useState<Message | null>(null);
    const [working, setWorking] = useState(false);
    const [only, setOnly] = useState<EntryKind | 'all'>('all');
    const [typed, setTyped] = useState('');
    const [picked, setPicked] = useState('pressure');
    const file = !home.can.patients ? <Button quiet label="The round" onPress={() => router.navigate('/ward')} /> : <Button quiet label="File of the patient" onPress={() => router.navigate({ pathname: '/patient', params: { id: patient } })} />;
    if (!page) return <Screen under={place.name} title="Story and notes" message={message} busy={busy} again={again}>{!busy && file}</Screen>;
    const turn = async (id: string, open: boolean) => {
        setWorking(true); setTold(null);
        try { await api.openNote(place.id, patient, id, open); await again(); setTold(open ? { kind: 'done', title: 'The patient can read it', text: 'In the health passport.' } : { kind: 'done', title: 'Closed for the patient', text: 'The part for the patient stays readable.' }); } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else setTold(e.shown);
        } finally { setWorking(false); }
    };
    const p = page.patient;
    const s = page.shared;
    const far = farNow(page.entries, page.levels.on);
    const notes = page.entries.filter((e) => e.kind === 'note');
    const visits = page.entries.filter((e) => e.kind === 'visit');
    const allergies = [...(page.told?.allergies ? [page.told.allergies] : []), ...(s?.allergies.map((a) => [a.name, a.what].filter(Boolean).join(', ')) ?? [])];
    const sets = setsOf(page.entries);
    const drawable = Object.entries(trends).filter(([, t]) => trendOf(sets, t.keys).labels.length > 1);
    const shown = drawable.find(([k]) => k === picked) ?? drawable[0];
    const trend = shown && trendOf(sets, shown[1].keys);
    const kinds = (Object.keys(entryKinds) as EntryKind[]).filter((k) => page.entries.some((e) => e.kind === k));
    const lines = findInStory(page.entries, typed).filter((e) => only === 'all' || e.kind === only);
    return (
        <Screen under={place.name} title="Story and notes" message={told ?? message} busy={busy} again={again}>
            <Panel><T look="title">{p.name}</T><T>{p.age} years old, born {day(p.birthDate)}, file {p.number}</T>{!writing && <Button icon={NotebookPen} label={page.draft ? 'Go on with your note' : 'Write a note'} onPress={() => { setTold(null); setWriting(true); }} />}</Panel>
            {!writing && home.talks != null && <Button quiet icon={MessageCircle} label="Ask a colleague" onPress={() => router.push({ pathname: '/ask', params: { patient } })} />}
            {!writing && home.can.prescribe && <Button quiet icon={ScrollText} label="Write a prescription" onPress={() => router.push({ pathname: '/script', params: { patient } })} />}
            {page.urgent && <Red>{page.urgent.urgency === 'now' ? 'Needs help now.' : 'Cannot wait long.'} {page.urgent.because}</Red>}
            {allergies.length > 0 && <Red>Allergies: {allergies.join('; ')}</Red>}
            {allergies.length === 0 && <View style={{ backgroundColor: '#fff1cf', borderRadius: 20, padding: 14 }}><T look="strong">Allergies are not known here. Ask before you give anything.</T></View>}
            {far.length > 0 && <Red>{far.join(', ')}. {page.levels.words['3']}.{page.levels.test ? ' Test levels, no doctor has approved them.' : ''}</Red>}
            {writing && <Write page={page} onBack={() => { setWriting(false); void again(); }} onDone={async () => { await again(); setWriting(false); setTold({ kind: 'done', title: 'Signed', text: 'With your name and the time. A signed note stays as it is.' }); }} />}
            <Tiles tiles={[
                { area: 'day', icon: NotebookPen, value: String(notes.length), label: 'Notes', note: notes[0] ? `Last ${day(notes[0].at.slice(0, 10))}` : 'None yet' },
                { area: 'centres', icon: Stethoscope, value: String(visits.length), label: 'Visits', note: visits[0] ? `Last ${day(visits[0].at.slice(0, 10))}` : 'None yet' },
                { area: 'control', icon: CalendarDays, value: page.next ? day(page.next.at.slice(0, 10)) : 'None', label: 'Next visit', note: page.next ? page.next.what : 'Nothing booked' },
                { area: 'store', icon: BookHeart, value: s ? 'Open' : 'Closed', label: 'Passport', note: s ? `Until ${s.until}` : 'The patient opens it' },
            ]} />
            {page.orders && page.orders.waiting.length > 0 && <Card title="Waits for a result">{page.orders.waiting.map((w) => <View key={w.id}><T look="strong">{w.what}{w.urgent ? ', urgent' : ''}</T><T look="mute">{`${w.kind === 'test' ? sampleSays({ state: w.state as SampleState, late: false }) : imageSays({ state: w.state as ImageState, late: false })}, ordered ${day(w.at)}`}</T></View>)}</Card>}
            {page.orders && page.orders.follow.length > 0 && <Card title="Do not forget">{page.orders.follow.map((r) => <FollowItem key={r.id} r={r} people={page.orders!.people} today={page.today} name={false} onDone={() => void again()} />)}</Card>}
            <Button quiet icon={BookHeart} label={s ? 'Open the health passport' : 'Ask for the health passport'} onPress={() => router.push({ pathname: '/passport', params: { patient } })} />
            {shown && trend && <Card title="Over time" note={`${shown[1].unit}. Judge each value yourself.`}><Chips name="What to draw" options={Object.fromEntries(drawable.map(([k, t]) => [k, t.title]))} value={shown[0]} onChange={setPicked} /><Trend key={shown[0] + trend.labels.length} labels={trend.labels} lines={trend.lines} names={shown[1].keys.length > 1 ? ['Upper', 'Lower'] : [shown[1].title]} from={trendFrom(trend.lines)} format={numberText} /></Card>}
            <T look="head" style={{ fontSize: 21 }}>The story</T>
            <Field label="Find in the story" value={typed} onChangeText={setTyped} maxLength={60} placeholder="A word, a name or a centre" autoComplete="off" />
            {kinds.length > 1 && <Chips name="Show" options={{ all: 'All', ...Object.fromEntries(kinds.map((k) => [k, entryKinds[k]])) }} value={only} onChange={(k) => setOnly(k as EntryKind | 'all')} />}
            {lines.length === 0 && <T>{typed ? 'Nothing found. Try a shorter word.' : 'Nothing yet.'}</T>}
            {byMonth(lines).map((m) => <View key={m.month} style={{ gap: 10 }}><T look="strong">{m.month}</T>{m.entries.map((e) => <StoryLine key={e.id} e={e} mine={false} paper={() => api.sharedPaper(place.id, patient, e.id)}>{e.kind === 'script' && e.centre === home.centre.name && <Button quiet label="Open the prescription" onPress={() => router.push({ pathname: '/script', params: { id: e.id, patient } })} />}{e.kind === 'test' && e.result && <UnderResult e={e} onDone={() => void again()} />}<SecondDoctor e={e} patient={patient} onDone={(m) => { setTold(m); void again(); }} /><Under e={e} busy={working} turn={(open) => void turn(e.id, open)} /></StoryLine>)}</View>)}
            <T look="mute">{page.orders ? '' : 'Laboratory results do not come in here yet. '}To correct a signed note, use the website. Everybody who opens this page is written down.</T>
            {file}
        </Screen>
    );
}
