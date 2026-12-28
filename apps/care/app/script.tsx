import { land } from '@bwm/domain/place';
import { ApiError, type Message } from '@bwm/api';
import { ink, status } from '@bwm/design';
import { newKey } from '@bwm/domain/bill';
import { emptyItem, forms, inWords, mostItems, mostRepeats, schedules, shownCode, signedWords, stateWords, stops, withSchedule, type FormKey, type PrescribePage, type Schedule, type ScriptItem, type ScriptWarning, type StopKey } from '@bwm/domain/script';
import { Button, Card, Chips, Field, Panel, Screen, T, useLoad, useSession } from '@bwm/mobile';
import { Check, Plus, ScrollText, Trash2 } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { View } from 'react-native';
import { day } from '../patient-words';
import { useRefused, useWork } from '../work';

const titles = <K extends string>(of: Record<K, { title: string }>) => Object.fromEntries(Object.entries(of).map(([k, v]) => [k, (v as { title: string }).title])) as Record<K, string>;

export default function Script() {
    const { patient = '', id = '', ask = '' } = useLocalSearchParams<{ patient: string; id: string; ask: string }>();
    return id ? <Read key={id} id={id} patient={patient} /> : <Write key={patient + ask} patient={patient} ask={ask} />;
}

function Numbers({ page, onDone }: { page: PrescribePage; onDone: () => Promise<void> }) {
    const { place } = useWork();
    const { api } = useSession();
    const [f, setF] = useState({ qualification: page.prescriber?.qualification ?? '', registration: page.prescriber?.registration ?? '', practice: page.prescriber?.practice ?? '', credential: page.prescriber?.credential ?? '' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const type = (k: keyof typeof f) => (v: string) => { setF((o) => ({ ...o, [k]: v })); setErrors({}); };
    const save = async () => { setBusy(true); try { await api.saveMyNumbers(place.id, f); await onDone(); } catch (e) { if (!(e instanceof ApiError)) throw e; setErrors(Object.keys(e.fields).length ? e.fields : { qualification: e.shown.text }); } finally { setBusy(false); } };
    return (
        <Card title="Your registration" note="The law wants this on every prescription. You fill it in once.">
            <Field label="Qualification" value={f.qualification} onChangeText={type('qualification')} error={errors.qualification} maxLength={80} placeholder="MBChB" autoComplete="off" />
            <Field label={`Number at the ${land().offices.council.name}`} value={f.registration} onChangeText={type('registration')} error={errors.registration} maxLength={14} placeholder="MP 0123456" autoComplete="off" />
            <Field label="Practice number. You can leave it empty" value={f.practice} onChangeText={type('practice')} error={errors.practice} maxLength={9} autoComplete="off" />
            <Field label="Account at the signature service, if you have one" value={f.credential} onChangeText={type('credential')} error={errors.credential} maxLength={200} autoComplete="off" />
            <Button icon={Check} label="Save my numbers" busy={busy} onPress={() => void save()} />
        </Card>
    );
}

function Medicine({ i, n, errors, change, remove }: { i: ScriptItem; n: number; errors: Record<string, string>; change: (i: ScriptItem) => void; remove?: () => void }) {
    const err = (k: string) => errors[`items.${n}.${k}`];
    const most = mostRepeats(i.schedule);
    return (
        <Card title={i.name.trim() || `Medicine ${n + 1}`}>
            <Field label="Name on the box" value={i.name} onChangeText={(name) => change({ ...i, name })} error={err('name')} maxLength={80} autoComplete="off" />
            <Field label="Strength" value={i.strength} onChangeText={(strength) => change({ ...i, strength })} error={err('strength')} maxLength={40} placeholder="500 mg" autoComplete="off" />
            <Chips name="What is it?" options={titles(forms)} value={i.form} error={err('form')} onChange={(form) => change({ ...i, form: form as FormKey })} />
            <Field label={`How many each time${i.form ? ` (${forms[i.form].unit})` : ''}`} value={i.quantity} onChangeText={(q) => change({ ...i, quantity: q.replace(/\D/g, '') })} error={err('quantity')} maxLength={4} keyboardType="number-pad" autoComplete="off" />
            <Field label="How to take it" value={i.how} onChangeText={(how) => change({ ...i, how })} error={err('how')} maxLength={200} placeholder="In words that the patient understands" autoComplete="off" />
            <Chips name="Schedule on the box" options={titles(schedules)} value={i.schedule} error={err('schedule')} onChange={(s) => change(withSchedule(i, s as Schedule))} />
            {most > 0 && <Chips name="Repeats after the first time" options={Object.fromEntries(Array.from({ length: most + 1 }, (_, k) => [`r${k}`, k === 0 ? 'None' : String(k)]))} value={`r${i.repeats}`} error={err('repeats')} onChange={(r) => change({ ...i, repeats: r.slice(1) })} />}
            {Number(i.repeats) > 0 && <Field label={i.schedule === '5' ? 'Days between two times. The law wants this' : 'Days between two times. Then the patient gets a reminder'} value={i.every} onChangeText={(v) => change({ ...i, every: v.replace(/\D/g, '') })} error={err('every')} maxLength={2} keyboardType="number-pad" placeholder="28" autoComplete="off" />}
            {!!i.quantity && !!i.form && <T look="strong">The pharmacy may give: {inWords(i)}.</T>}
            {remove && <Button quiet icon={Trash2} label={`Take out medicine ${n + 1}`} onPress={remove} />}
        </Card>
    );
}

function Write({ patient, ask }: { patient: string; /** The question of a patient, see Repeats. */ ask: string }) {
    const { place } = useWork();
    const { api, signOut } = useSession();
    const router = useRouter();
    const { data, message, busy, again } = useLoad((a) => a.scriptForm(place.id, patient, ask), useRefused());
    const [changedItems, setItems] = useState<ScriptItem[] | null>(null);
    const items = changedItems ?? (data?.start?.items.length ? data.start.items : [emptyItem()]);
    const [typed, setTyped] = useState<{ allergies?: string; takes?: string; address?: string }>({});
    const [pin, setPin] = useState('');
    const [chosen, setChosen] = useState<'service' | 'paper' | null>(null);
    const [numbers, setNumbers] = useState(false);
    const [warnings, setWarnings] = useState<ScriptWarning[]>([]);
    const [looked, setLooked] = useState(false);
    const [reasons, setReasons] = useState<Record<string, string>>({});
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [told, setTold] = useState<Message | null>(null);
    const [working, setWorking] = useState(false);
    const [key] = useState(newKey);
    const turn = useRef(0);
    const page = data?.form;
    const f = { allergies: typed.allergies ?? page?.told ?? '', takes: typed.takes ?? page?.takes ?? '', address: typed.address ?? page?.address ?? '' };
    const way = chosen ?? (page?.signer && page.prescriber?.credential ? 'service' : 'paper');
    const named = items.filter((i) => i.name.trim().length > 1).map((i) => ({ name: i.name, strength: i.strength }));
    const question = JSON.stringify({ items: named, allergies: f.allergies, takes: f.takes });
    const some = named.length > 0;
    // While the doctor types: a warning at the end comes too late.
    useEffect(() => {
        const mine = ++turn.current;
        if (!some) { setWarnings([]); setLooked(false); return; }
        const timer = setTimeout(() => void api.checkScript(place.id, patient, JSON.parse(question)).then((r) => { if (turn.current === mine) { setWarnings(r.warnings); setLooked(true); } }, () => { if (turn.current === mine) setLooked(false); }), 700);
        return () => clearTimeout(timer);
    }, [question, some, api, place.id, patient]);
    if (!page) return <Screen under={place.name} title="New prescription" message={message} busy={busy} again={again}>{null}</Screen>;
    const p = page.patient;
    const head = <Panel area="money"><T look="title">{p.name}</T><T>{p.age} years old, born {day(p.birthDate)}</T></Panel>;
    const back = <Button quiet label="Story of the patient" onPress={() => router.navigate({ pathname: '/story', params: { patient } })} />;
    if (p.unchecked) return <Screen under={place.name} title="New prescription">{head}<T look="strong">First check who this is. Look at the ID.</T>{back}</Screen>;
    if (!page.prescriber || numbers) return <Screen under={place.name} title="New prescription" message={message}>{head}<Numbers page={page} onDone={async () => { await again(); setNumbers(false); }} />{back}</Screen>;
    const set = (c: typeof typed) => { setTyped((o) => ({ ...o, ...c })); setErrors({}); };
    const open = warnings.filter((w) => w.stops && (reasons[w.id] ?? '').trim().length < 3);
    const sign = async () => {
        setWorking(true); setTold(null);
        try {
            const got = await api.signScript(place.id, patient, { items, ...f, way, pin, reasons, key, ...(ask && { ask }) });
            if (got.signed) router.replace({ pathname: '/script', params: { id: got.signed, patient } }); else { setWarnings(got.warnings); setTold(got.message); }
        } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else { setErrors(e.fields); setTold(e.shown); }
        } finally { setPin(''); setWorking(false); }
    };
    return (
        <Screen under={place.name} title="New prescription" message={told ?? message} busy={busy}>
            {head}
            {data.start && <Card title="The patient asks for this again"><T look="strong">{data.start.names.join(', ')}</T><T>{data.start.words ? `Something has changed: “${data.start.words}”` : 'Nothing has changed, says the patient.'}</T><T look="mute">Your signature is the yes. Look at everything first.</T></Card>}
            {page.before.length > 0 && <Card title="Written before" note="Tap to use it again, then check it.">{page.before.map((b) => <Button key={b.name + b.strength} quiet label={`${b.name} ${b.strength}`} onPress={() => { const { day: _, ...i } = b; const free = items.findIndex((o) => !o.name.trim()); setItems(free >= 0 ? items.map((o, k) => (k === free ? i : o)) : [...items, i]); }} />)}</Card>}
            {items.map((i, n) => <Medicine key={n} i={i} n={n} errors={errors} change={(c) => { setItems(items.map((o, k) => (k === n ? c : o))); setErrors({}); }} remove={items.length > 1 ? () => setItems(items.filter((_, k) => k !== n)) : undefined} />)}
            {items.length < mostItems && <Button quiet icon={Plus} label="Another medicine" onPress={() => setItems([...items, emptyItem()])} />}
            <Card title="Ask the patient" note="Filled in from what was written before. Ask again.">
                <Field label="Allergies" multiline value={f.allergies} onChangeText={(allergies) => set({ allergies })} error={errors.allergies} maxLength={500} />
                {!f.allergies.trim() && <Button quiet label="I asked: none known" onPress={() => set({ allergies: 'Asked, none known' })} />}
                <Field label="Other medicines now, also from a shop or a healer" multiline value={f.takes} onChangeText={(takes) => set({ takes })} error={errors.takes} maxLength={500} />
                <Field label="Home address of the patient" value={f.address} onChangeText={(address) => set({ address })} error={errors.address} maxLength={200} autoComplete="off" />
            </Card>
            {warnings.map((w) => (
                <View key={w.id} accessibilityRole="alert" style={{ gap: 8, borderRadius: 20, padding: 14, backgroundColor: w.stops ? '#fde7ea' : '#fff1cf' }}>
                    <T look="strong" style={{ color: w.stops ? status.bad : ink.text }}>{w.words}</T><T>{[w.more, w.from].filter(Boolean).join(' ')}</T>
                    {w.stops && <Field label="Why is it right for this patient?" value={reasons[w.id] ?? ''} onChangeText={(v) => setReasons((o) => ({ ...o, [w.id]: v }))} maxLength={200} autoComplete="off" />}
                </View>
            ))}
            {some && looked && warnings.length === 0 && <View style={{ borderRadius: 20, padding: 14, backgroundColor: '#e2f5ec' }}><T>{page.checker ? `No warning from ${page.checker}. You decide.` : 'No same words found. This is not a medical check: we only compare what you typed with the allergies and other medicines.'}</T></View>}
            <Card title="Sign">
                {page.signer && <Chips name="How do you sign?" options={{ service: page.signer.practice ? 'Electronically, practice only' : 'Electronically', paper: 'Print and sign by hand' }} value={way} onChange={(k) => setChosen(k as 'service' | 'paper')} />}
                {way === 'paper' && <T>It counts only with your pen on the paper. Print it on the website.</T>}
                {way === 'service' && <Field label="Your PIN at the signature service. We never keep it" secureTextEntry value={pin} onChangeText={(v) => { setPin(v); setErrors({}); }} error={errors.pin} maxLength={40} autoComplete="off" />}
                <T look="mute">{page.prescriber.qualification}, {page.prescriber.registration}</T>
                <Button quiet label="My numbers" onPress={() => setNumbers(true)} />
                {open.length > 0 ? <T look="strong">{open.length === 1 ? 'One warning needs' : `${open.length} warnings need`} your reason first.</T> : <Button icon={ScrollText} label={way === 'service' ? 'Sign the prescription' : 'Make the paper'} busy={working} onPress={() => void sign()} />}
            </Card>
            {back}
        </Screen>
    );
}

function Read({ id, patient }: { id: string; patient: string }) {
    const { place } = useWork();
    const { api, signOut } = useSession();
    const router = useRouter();
    const { data, message, busy, again } = useLoad((a) => a.script(place.id, id), useRefused());
    const [why, setWhy] = useState<StopKey | ''>('');
    const [stopping, setStopping] = useState(false);
    const [answers, setAnswers] = useState<Record<string, string>>({});
    const [told, setTold] = useState<Message | null>(null);
    const [working, setWorking] = useState(false);
    if (!data) return <Screen under={place.name} title="Prescription" message={message} busy={busy} again={again}>{null}</Screen>;
    const { file: f, mayWrite } = data;
    const step = async (work: () => Promise<{ message: Message }>) => {
        setWorking(true); setTold(null);
        try { const got = await work(); await again(); setTold(got.message); setStopping(false); } catch (e) { if (!(e instanceof ApiError)) throw e; if (e.signedOut) await signOut(); else setTold(e.shown); } finally { setWorking(false); }
    };
    return (
        <Screen under={place.name} title={`Prescription ${f.number}`} message={told ?? message} busy={busy} again={again}>
            <Panel area="money"><T look="title">{f.patient.name}</T><T look="strong">{stateWords[f.state]}. {signedWords[f.signed]}.</T><T look="title">{shownCode(f.code)}</T>{f.signed === 'paper' && f.state === 'open' && <T>Print it on the website and sign with your pen. Without that it does not count.</T>}{f.signed === 'practice' && <T>For practice only. No pharmacy may use it.</T>}{f.seal && !f.seal.fits && <T look="strong" style={{ color: status.bad }}>The signature does not fit any more. Do not use it.</T>}</Panel>
            {f.items.map((i, n) => <Card key={n} title={`${i.name} ${i.strength}`} note={`${i.form}, Schedule ${i.schedule}`}><T>{i.how}</T><T look="strong">{i.left} of {i.quantity * i.times} {i.unit} left, until {day(i.until)}</T>{i.given.map((g) => <T key={g.id} look="mute">{day(g.at.slice(0, 10))}: {g.amount}, {g.pharmacy}{g.note ? `. ${g.note}` : ''}</T>)}</Card>)}
            {f.questions.map((q) => (
                <Card key={q.id} title="Question of the pharmacy" note={`${q.pharmacist}, ${q.pharmacy}, ${q.phone}`}>
                    <T>{q.words}</T>
                    {q.answer ? <T look="strong">{q.answeredBy || 'Answer'}: {q.answer}</T> : mayWrite && <><Field label="Your answer" multiline value={answers[q.id] ?? ''} onChangeText={(v) => setAnswers((o) => ({ ...o, [q.id]: v }))} maxLength={500} /><Button label="Send the answer" busy={working} onPress={() => void step(() => api.answerPharmacy(place.id, q.id, answers[q.id] ?? ''))} /></>}
                </Card>
            ))}
            <Card title="Allergies"><T>{f.allergies}</T>{f.reasons.map((r) => <T key={r.words}>{r.words}. {r.because}</T>)}</Card>
            {f.stopped && <T look="strong">Stopped: {f.stopped.why}</T>}
            {mayWrite && ['open', 'part'].includes(f.state) && (stopping ? <Card title="Why do you stop it?" note="No pharmacy can give the rest. This cannot be undone."><Chips name="Reason" options={stops} value={why} onChange={(k) => setWhy(k as StopKey)} />{!!why && <Button label="Yes, stop it" busy={working} onPress={() => void step(() => api.stopScript(place.id, id, why))} />}<Button quiet label="Keep it" onPress={() => setStopping(false)} /></Card> : <Button quiet label="Stop it" onPress={() => setStopping(true)} />)}
            {!!patient && <Button quiet label="Story of the patient" onPress={() => router.navigate({ pathname: '/story', params: { patient } })} />}
            <Button quiet label="All prescriptions" onPress={() => router.navigate('/scripts')} />
        </Screen>
    );
}
