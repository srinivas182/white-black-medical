import type { Message, VisitStep } from '@bwm/api';
import { newKey } from '@bwm/domain/bill';
import { enoughSigned, oneTap, parts, signers, waited, type SignsAs, type VisitWay, type WayLine } from '@bwm/domain/way';
import { Button, Card, Chips, Field, Panel, Screen, T, useLoad, useSession } from '@bwm/mobile';
import { Camera, Check, DoorOpen, HeartPulse, IdCard, MapPin, NotebookPen, ReceiptText, Undo2 } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { Image, View } from 'react-native';
import { addPhoto, takePhoto } from '../photo';
import { Signed, SignPad } from '../sign-pad';
import { whereAmI, type Spot } from '../spot';
import { useStep } from '../step';
import { useRefused, useWork } from '../work';

export default function Steps() {
    const { id = '' } = useLocalSearchParams<{ id: string }>();
    return <Way key={id} id={id} />;
}

/** The step whose turn it is: what it asks for, then one button. */
function Now({ s, way, visit, onDone }: { s: WayLine; way: VisitWay; visit: string; onDone: (w: VisitWay) => void }) {
    const { place, home } = useWork();
    const { api } = useSession();
    const router = useRouter();
    const { step, told, working, errors } = useStep();
    const [key, setKey] = useState(newKey);
    const [answer, setAnswer] = useState('');
    const [words, setWords] = useState('');
    const [lines, setLines] = useState<[number, number][][]>([]);
    const [as, setAs] = useState<SignsAs>(way.maySign ? 'patient' : 'parent');
    const [signer, setSigner] = useState(way.maySign ? way.patient : '');
    const [photo, setPhoto] = useState<string | null>(null);
    const [witness, setWitness] = useState('');
    const [spot, setSpot] = useState<Spot | 'no' | 'wait' | null>(null);
    const [wrong, setWrong] = useState<Record<string, string>>({});
    // Only its own hint, so the page does not jump under the finger.
    const gone = (k: string) => setWrong(({ [k]: _, ...rest }) => rest);
    const mayPhoto = s.photo === 'thing' || !way.child;
    if (s.proof === 'vitals') return home.can.care ? <Button icon={HeartPulse} label="Write down values" onPress={() => router.push({ pathname: '/care', params: { patient: way.patientId } })} /> : <T>This step is for: {s.whoTitle}.</T>;
    if (s.proof === 'note') return home.can.notes ? <Button icon={NotebookPen} label="Write the note" onPress={() => router.push({ pathname: '/story', params: { patient: way.patientId } })} /> : <T>The doctor writes and signs the note.</T>;
    if (s.proof) return <Button icon={ReceiptText} label="Bill or package" onPress={() => router.push({ pathname: '/visit', params: { id: visit } })} />;
    if (!s.mine) return <T look="strong">This step is for: {s.whoTitle}.</T>;
    if (s.id === 'identity' && way.unchecked) return <Button icon={IdCard} label="Check who this is" onPress={() => router.push({ pathname: '/patient', params: { id: way.patientId } })} />;
    const send = async () => {
        const w: Record<string, string> = {};
        if (Object.keys(s.answers).length > 0 && !answer) w.answer = 'Choose one.';
        if (s.wordsFor && answer === s.wordsFor && !words.trim()) w.words = 'Write down what it is.';
        if (s.asks && !words.trim()) w.words = 'Write down what the person agrees to.';
        if (s.sign && !signer.trim()) w.signer = 'Type the name of who signs.';
        if (s.sign && !enoughSigned(lines)) w.lines = 'Please sign first.';
        if (s.photo === 'thing' && !photo) w.picture = 'Take the photo first.';
        if (s.photo === 'person' && !photo && !witness.trim()) w.witness = 'Take a photo, or type who has seen it.';
        setWrong(w);
        if (Object.keys(w).length > 0) return;
        const form = new FormData();
        const fields: Record<string, string> = { key, answer, words, witness, ...(s.sign ? { signer, as, lines: JSON.stringify(lines) } : {}), ...(spot !== null && typeof spot === 'object' ? { lat: spot.lat, long: spot.long, within: spot.within } : {}) };
        Object.entries(fields).filter(([, v]) => v !== '').forEach(([k, v]) => form.append(k, v));
        if (photo) await addPhoto(form, photo);
        const r = await step(() => api.doStep(place.id, visit, s.id, form));
        if (r) { setKey(newKey()); onDone(r.way); }
    };
    const bad = (k: string) => wrong[k] ?? errors[k];
    const Wrong = ({ k }: { k: string }) => (bad(k) ? <T look="strong" accessibilityRole="alert" style={{ color: '#b4152f' }}>{bad(k)}</T> : null);
    return (
        <View style={{ gap: 13 }}>
            {told && <T look="strong" accessibilityRole="alert" style={{ backgroundColor: '#fff1cf', borderRadius: 16, padding: 13 }}>{told.text}</T>}
            {Object.keys(s.answers).length > 0 && <Chips name="Answer" options={s.answers} value={answer} onChange={(a) => { setAnswer(a); setWrong({}); }} error={bad('answer')} />}
            {s.wordsFor && answer === s.wordsFor && <><Field label="What, and what happened?" value={words} onChangeText={(t) => { setWords(t); gone('words'); }} multiline maxLength={500} error={bad('words')} /><T look="mute">Write it in the note too, so that everybody sees it next time.</T></>}
            {s.asks && <Field label={s.asks} value={words} onChangeText={(t) => { setWords(t); gone('words'); }} multiline maxLength={500} error={bad('words')} />}
            {s.sign && <>
                <T style={{ backgroundColor: '#eef1f8', borderRadius: 16, padding: 13 }}><T look="strong">Read this to the person: </T>{s.title}. {s.asks ? words || 'First write down what is done.' : s.note}</T>
                <Chips name="Who signs?" options={Object.fromEntries(signers.filter((x) => way.maySign || x.key !== 'patient').map((x) => [x.key, x.title])) as Record<SignsAs, string>} value={as} onChange={(k) => { setAs(k); setSigner(k === 'patient' ? way.patient : ''); }} />
                <Field label="Name" value={signer} onChangeText={(t) => { setSigner(t); gone('signer'); }} maxLength={120} autoComplete="off" error={bad('signer')} />
                {way.child && way.maySign && <T style={{ backgroundColor: '#fff1cf', borderRadius: 16, padding: 13 }}>Between 12 and 17 years: only if they understand it. For an operation a parent or guardian has to be there too.</T>}
                <SignPad lines={lines} onChange={(l) => { setLines(l); gone('lines'); }} /><Wrong k="lines" />
            </>}
            {s.photo !== 'none' && <>
                <T>{s.photo === 'thing' ? 'A photo of the paper or the thing. Never of a face.' : mayPhoto ? 'A photo only if the person says yes. If not, type who of you has seen it.' : 'No photo of a child. Type who of you has seen it.'}</T>
                {photo && <Image source={{ uri: photo }} accessibilityLabel="Your photo" style={{ width: '100%', height: 200, borderRadius: 18 }} resizeMode="contain" />}
                {mayPhoto && <Button quiet icon={Camera} label={photo ? 'Take another photo' : 'Take a photo'} onPress={() => void takePhoto().then((p) => { if (p === 'no') setWrong({ picture: 'The phone does not let us use the camera. Change it in the settings of the phone.' }); else if (p) { setPhoto(p); setWrong({}); } })} />}
                <Wrong k="picture" />
                {s.photo === 'person' && !photo && <Field label="Seen by" value={witness} onChangeText={(t) => { setWitness(t); gone('witness'); }} placeholder={home.me.name} maxLength={120} autoComplete="off" error={bad('witness')} />}
            </>}
            {s.place && (typeof spot === 'object' && spot !== null ? <T look="strong">The place is written down.</T> : <><Button quiet icon={MapPin} busy={spot === 'wait'} label="Write down where I am" onPress={() => { setSpot('wait'); void whereAmI().then((p) => setSpot(p ?? 'no')); }} /><T look="mute">{spot === 'no' ? 'No place found. Go on without it.' : 'Once, now. Deleted after 90 days.'}</T></>)}
            <Button icon={Check} busy={working} label={oneTap(s) ? 'Done' : 'Save this step'} onPress={() => void send()} />
        </View>
    );
}

function Way({ id }: { id: string }) {
    const { place, home } = useWork();
    const { api } = useSession();
    const { data, setData, message, busy, again } = useLoad((a) => a.visitSteps(place.id, id), useRefused());
    const { step, told, working, errors } = useStep();
    const [open, setOpen] = useState<{ id: string; what: 'do' | 'skip' | 'back' } | null>(null);
    const [why, setWhy] = useState('');
    const [key, setKey] = useState(newKey);
    const way = data?.way;
    const show = (w: VisitWay) => { setData({ way: w }); setOpen(null); setWhy(''); setKey(newKey()); };
    const move = async (to: VisitStep) => { if (await step(() => api.stepVisit(place.id, id, to))) void again(); };
    const next = way?.steps.find((s) => s.id === way.next);
    const goes = way?.goes && !way.waits ? way.goes : null;
    const late = next?.minutes != null && !!way && way.minutes > next.minutes;
    const ask = (s: WayLine, what: 'skip' | 'back') => (
        <View style={{ gap: 11 }}>
            <T look="strong">{what === 'back' ? 'Open this step again? What is there now stays in the history.' : s.locked ? 'Leave it out? It is there for safety. Your name and the reason stay in the history.' : 'Leave it out? Your name and the reason stay in the history.'}</T>
            <Field label={what === 'back' ? 'What was wrong?' : 'Why?'} value={why} onChangeText={setWhy} maxLength={300} autoComplete="off" error={errors.why} />
            <Button label={what === 'back' ? 'Yes, open it again' : 'Yes, leave it out'} busy={working} onPress={() => void step(() => api.leaveStep(place.id, id, s.id, what, { key, why })).then((r) => { if (r) show(r.way); })} />
            <Button quiet label="Back" onPress={() => { setOpen(null); setWhy(''); }} />
        </View>
    );
    const state = (s: WayLine) => (s.state === 'done' ? 'Done' : s.state === 'skipped' ? 'Left out' : s.id === way?.next ? 'Now' : s.must ? 'Later' : 'If needed');
    const shown: Message | null = message ?? told;
    return (
        <Screen under={place.name} title="Steps" message={shown} busy={busy} again={again}>
            {way && <>
                <Panel>
                    <T look="title">{way.patient}</T>
                    <T style={{ fontSize: 18 }}>{way.finished ? 'Everything is done.' : next ? `Next: ${next.title}` : ''}</T>
                    <T>{`${way.steps.filter((s) => s.state !== 'open').length} of ${way.steps.length} steps${way.finished ? '' : `, waiting ${waited(way.minutes)}`}${late ? '. Longer than planned' : ''}`}</T>
                    {goes && home.can.book && <Button icon={goes === 'inside' ? DoorOpen : Check} busy={working} label={goes === 'inside' ? 'Goes in' : 'Visit is done'} onPress={() => void move(goes)} />}
                </Panel>
                {way.urgent && <T look="strong" style={{ backgroundColor: '#fde7ea', borderRadius: 20, padding: 15 }}>This person cannot wait. No step holds up the visit. Finish them in any order, when there is time.</T>}
                {!way.here && <T look="strong" style={{ backgroundColor: '#fff1cf', borderRadius: 20, padding: 15 }}>The patient is not here now. The steps can be read, not changed.</T>}
                {parts.map((p) => {
                    const list = way.steps.filter((s) => s.part === p.key);
                    return list.length === 0 ? null : <Card key={p.key} title={p.title}>{list.map((s) => {
                        const turn = way.here && s.id === way.next;
                        const free = way.urgent || (!way.steps.slice(0, way.steps.indexOf(s)).some((x) => x.state === 'open' && x.must) && (s.part === 'before' || way.state !== 'arrived'));
                        const may = way.here && s.state === 'open' && free;
                        const asks = open?.id === s.id ? open.what : null;
                        return (
                            <View key={s.id} testID={`step-${s.id}`} style={{ gap: 9, borderWidth: turn ? 2 : 1.5, borderColor: turn ? '#151d36' : '#dfe3ee', borderRadius: 18, padding: 13 }}>
                                <View accessible><T look="head" style={{ fontSize: 18 }}>{s.title}</T><T look={turn ? 'strong' : 'mute'}>{state(s)}{s.locked && s.state === 'open' ? ', locked' : ''}{s.state === 'open' && !turn ? `. ${s.whoTitle}` : ''}</T></View>
                                {turn && !!s.note && <T>{s.note}</T>}
                                {s.mark && <View style={{ gap: 5 }}><T look="mute">{s.mark.by}, {s.mark.at}</T>{(s.mark.answer || s.mark.words) && <T>{[s.mark.answer, s.mark.words].filter(Boolean).join(': ')}</T>}{s.mark.signature && <><Signed lines={s.mark.signature.lines} name={s.mark.signature.name} /><T look="mute">Signed by {s.mark.signature.name}</T></>}{s.mark.witness && <T look="mute">Seen by {s.mark.witness}</T>}{s.mark.photo && <T look="mute">With a photo. Open it on the website.</T>}</View>}
                                {may && asks !== 'skip' && (turn || asks === 'do') && <Now s={s} way={way} visit={id} onDone={show} />}
                                {may && !turn && !asks && s.mine && <Button quiet label={`Do now: ${s.title}`} onPress={() => setOpen({ id: s.id, what: 'do' })} />}
                                {may && asks !== 'skip' && (turn || asks === 'do') && s.maySkip && <Button quiet label={`Leave out: ${s.title}`} onPress={() => setOpen({ id: s.id, what: 'skip' })} />}
                                {way.here && s.mark?.mayBack && !asks && <Button quiet icon={Undo2} label={`Take back: ${s.title}`} onPress={() => setOpen({ id: s.id, what: 'back' })} />}
                                {(asks === 'skip' || asks === 'back') && ask(s, asks)}
                            </View>
                        );
                    })}</Card>;
                })}
            </>}
        </Screen>
    );
}
