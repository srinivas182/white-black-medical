import { enoughSigned, oneTap, parts, signers, waited, type SignsAs, type VisitWay, type WayLine } from '@bwm/domain/way';
import { router } from '@inertiajs/react';
import { Camera, Check, CircleSlash, DoorOpen, Lock, MapPin, Siren, SkipForward, Undo2 } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { shrink } from '@/kit/photo';
import { Button, Card, Choice, Field } from '@/kit/ui';
import { MarkLines, SignPad, StepNeeds } from '@/kit/ways';

type Spot = { lat: number; long: number; within: number };
/** Asked only after a tap. No answer never stops the work. */
const whereAmI = (): Promise<Spot | null> => new Promise((done) => {
    if (!('geolocation' in navigator)) { done(null); return; }
    navigator.geolocation.getCurrentPosition((p) => done({ lat: p.coords.latitude, long: p.coords.longitude, within: Math.round(p.coords.accuracy) }), () => done(null), { enableHighAccuracy: true, timeout: 10_000 });
});

/** The step whose turn it is: everything it asks for, then one button. */
function Now({ s, way, visit, me }: { s: WayLine; way: VisitWay; visit: string; me: string }) {
    const id = useId();
    const key = useRef(crypto.randomUUID());
    const file = useRef<HTMLInputElement>(null);
    const [answer, setAnswer] = useState('');
    const [words, setWords] = useState('');
    const [lines, setLines] = useState<[number, number][][]>([]);
    const [as, setAs] = useState<SignsAs>(way.maySign ? 'patient' : 'parent');
    const [signer, setSigner] = useState(way.maySign ? way.patient : '');
    const [photo, setPhoto] = useState<{ file: File; look: string } | null>(null);
    const [witness, setWitness] = useState('');
    const [spot, setSpot] = useState<Spot | 'no' | 'wait' | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const answers = Object.entries(s.answers);
    // Only its own hint, so the page does not jump under the finger.
    const gone = (key: string) => setErrors(({ [key]: _, ...rest }) => rest);
    const mayPhoto = s.photo === 'thing' || !way.child;
    const send = () => {
        const wrong: Record<string, string> = {};
        if (answers.length > 0 && !answer) wrong.answer = 'Choose one.';
        if (s.wordsFor && answer === s.wordsFor && !words.trim()) wrong.words = 'Write down what it is.';
        if (s.asks && !words.trim()) wrong.words = 'Write down what the person agrees to.';
        if (s.sign && !signer.trim()) wrong.signer = 'Type the name of who signs.';
        if (s.sign && !enoughSigned(lines)) wrong.lines = 'Please sign first.';
        if (s.photo === 'thing' && !photo) wrong.picture = 'Take the photo first.';
        if (s.photo === 'person' && !photo && !witness.trim()) wrong.witness = 'Take a photo, or type who has seen it.';
        setErrors(wrong);
        if (Object.keys(wrong).length > 0) return;
        const place = spot !== null && typeof spot === 'object' ? spot : null;
        router.post(`/centre/visits/${visit}/steps/${s.id}/done`, { key: key.current, answer, words, ...(s.sign ? { signer, as, lines: JSON.stringify(lines) } : {}), ...(photo ? { picture: photo.file } : {}), witness, ...(place ? { lat: place.lat, long: place.long, within: place.within } : {}) }, { preserveScroll: true, forceFormData: photo !== null, onStart: () => setBusy(true), onFinish: () => setBusy(false), onError: (e) => { key.current = crypto.randomUUID(); setErrors(e); } });
    };
    if (s.proof) return <p className="mt-3 rounded-2xl bg-white p-3.5">{s.proof === 'vitals' ? <Button onClick={() => router.visit(`/centre/patients/${way.patientId}/care`)}>Write down values</Button> : s.proof === 'note' ? <span>The doctor writes and signs the note in the file of the patient. <Button quiet className="mt-2" onClick={() => router.visit(`/centre/patients/${way.patientId}`)}>Open the file</Button></span> : <Button onClick={() => router.visit(`/centre/visits/${visit}`)}>Bill or package</Button>}</p>;
    if (!s.mine) return <p className="mt-3 rounded-2xl bg-white p-3.5">This step is for: <b>{s.whoTitle}</b>.</p>;
    if (s.id === 'identity' && way.unchecked) return <div className="mt-3 rounded-2xl bg-white p-3.5"><p>Booked online, and nobody has looked at a card yet.</p><Button className="mt-2.5" onClick={() => router.visit(`/centre/patients/${way.patientId}`)}>Check who this is</Button></div>;
    return (
        <div className="mt-4 grid gap-4 rounded-2xl bg-white p-3.5 sm:p-4">
            {answers.length > 0 && <fieldset><legend className="sr-only">{s.title}</legend><div className="grid gap-2.5 sm:grid-cols-2">{answers.map(([k, t]) => <Choice key={k} on={answer === k} onPick={() => { setAnswer(k); setErrors({}); }} title={t} />)}</div>{errors.answer && <p role="alert" className="mt-1.5 font-semibold text-bad">{errors.answer}</p>}</fieldset>}
            {s.wordsFor && answer === s.wordsFor && <div><Field label="What, and what happened?" htmlFor={`${id}w`} error={errors.words}><textarea id={`${id}w`} rows={2} maxLength={500} value={words} onChange={(e) => { setWords(e.target.value); gone('words'); }} /></Field><p className="mt-1.5 text-mute">Write it in the note too, so that everybody sees it next time.</p></div>}
            {s.asks && <Field label={s.asks} htmlFor={`${id}q`} error={errors.words}><textarea id={`${id}q`} rows={3} maxLength={500} value={words} onChange={(e) => { setWords(e.target.value); gone('words'); }} /></Field>}
            {s.sign && <div className="grid gap-3">
                <p className="rounded-2xl bg-k-tint p-3.5"><b>Read this to the person:</b> {s.title}. {s.asks ? words || 'First write down what is done.' : s.note}</p>
                <div className="grid gap-3 sm:grid-cols-2"><Field label="Who signs?" htmlFor={`${id}a`} error={errors.as}><select id={`${id}a`} value={as} onChange={(e) => { const to = e.target.value as SignsAs; setAs(to); setSigner(to === 'patient' ? way.patient : ''); }}>{signers.filter((x) => way.maySign || x.key !== 'patient').map((x) => <option key={x.key} value={x.key}>{x.title}</option>)}</select></Field><Field label="Name" htmlFor={`${id}n`} error={errors.signer}><input id={`${id}n`} autoComplete="off" maxLength={120} value={signer} onChange={(e) => { setSigner(e.target.value); gone('signer'); }} /></Field></div>
                {way.child && way.maySign && <p className="rounded-2xl bg-[#fff1cf] p-3.5">Between 12 and 17 years: only if they understand it. For an operation a parent or guardian has to be there too.</p>}
                <SignPad lines={lines} onChange={(l) => { setLines(l); gone('lines'); }} />{errors.lines && <p role="alert" className="font-semibold text-bad">{errors.lines}</p>}
            </div>}
            {s.photo !== 'none' && <div className="grid gap-3">
                <p>{s.photo === 'thing' ? 'A photo of the paper or the thing. Never of a face.' : mayPhoto ? 'A photo only if the person says yes. If not, type who of you has seen it.' : 'No photo of a child. Type who of you has seen it.'}</p>
                {mayPhoto && <><input ref={file} type="file" accept="image/*" capture="environment" className="sr-only" tabIndex={-1} aria-label="Photo" onChange={(e) => { const f = e.target.files?.[0]; if (f) void shrink(f).then((p) => { setPhoto(p); setErrors(p ? {} : { picture: 'This photo cannot be opened. Take another one.' }); }); e.target.value = ''; }} />
                    {photo && <img src={photo.look} alt="Your photo" className="max-h-60 justify-self-start rounded-2xl" />}<Button quiet icon={Camera} className="justify-self-start max-sm:w-full" onClick={() => file.current?.click()}>{photo ? 'Take another photo' : 'Take a photo'}</Button></>}
                {errors.picture && <p role="alert" className="font-semibold text-bad">{errors.picture}</p>}
                {s.photo === 'person' && !photo && <Field label="Seen by" htmlFor={`${id}s`} error={errors.witness}><input id={`${id}s`} autoComplete="off" maxLength={120} placeholder={me} value={witness} onChange={(e) => { setWitness(e.target.value); gone('witness'); }} /></Field>}
            </div>}
            {s.place && <div className="flex flex-wrap items-center gap-3">{typeof spot === 'object' && spot !== null ? <p className="flex items-center gap-2 font-semibold"><Check size={20} aria-hidden />The place is written down</p> : <Button quiet icon={MapPin} className="max-sm:w-full" disabled={spot === 'wait'} onClick={() => { setSpot('wait'); void whereAmI().then((p) => setSpot(p ?? 'no')); }}>{spot === 'wait' ? 'Looking...' : 'Write down where I am'}</Button>}<span className="text-mute">{spot === 'no' ? 'No place found. Go on without it.' : 'Once, now. Deleted after 90 days.'}</span></div>}
            <Button icon={Check} className="min-h-14 text-lg sm:justify-self-start" disabled={busy} onClick={send}>{oneTap(s) ? 'Done' : 'Save this step'}</Button>
        </div>
    );
}

function Why({ title, note, label, yes, path, onBack }: { title: string; note: string; label: string; yes: string; path: string; onBack: () => void }) {
    const id = useId();
    const key = useRef(crypto.randomUUID());
    const [why, setWhy] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-white p-3.5" onSubmit={(e) => { e.preventDefault(); router.post(path, { key: key.current, why }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onError: (x) => setError(x.why ?? 'Try it again.'), onSuccess: onBack }); }}>
            <p><b>{title}</b> {note}</p>
            <Field label={label} htmlFor={id} error={error}><input id={id} autoComplete="off" maxLength={300} value={why} onChange={(e) => { setWhy(e.target.value); setError(''); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onBack}>Back</Button><Button type="submit" className="flex-1 sm:flex-none" disabled={busy}>{yes}</Button></div>
        </form>
    );
}

export default function VisitSteps({ visit, way, mayMove, ...frame }: CentreFrame & { visit: string; way: VisitWay; mayMove: boolean }) {
    const [open, setOpen] = useState<{ id: string; what: 'skip' | 'back' } | null>(null);
    const [opened, setOpened] = useState('');
    const [busy, setBusy] = useState(false);
    const next = way.steps.find((s) => s.id === way.next);
    const finished = way.steps.filter((s) => s.state !== 'open').length;
    const late = next?.minutes != null && way.minutes > next.minutes;
    const goes = way.goes && !way.waits ? way.goes : null;
    return (
        <CentreShell at="diary" title="Steps" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7">
                <div className="flex flex-wrap items-center gap-4">
                    <div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{way.patient}</h2><p className="mt-1 text-lg">{way.finished ? 'Everything is done.' : next ? `Next: ${next.title}` : ''}</p><p className="mt-1">{way.name}. {finished} of {way.steps.length} steps{way.finished ? '' : `, waiting ${waited(way.minutes)}`}{late && <b>. Longer than planned</b>}</p></div>
                    {goes && mayMove && <Button icon={goes === 'inside' ? DoorOpen : Check} className="min-h-14 max-sm:w-full lg:text-xl" disabled={busy} onClick={() => router.post(`/centre/visits/${visit}/steps/move`, { to: goes }, { onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>{goes === 'inside' ? 'Goes in' : 'Visit is done'}</Button>}
                </div>
                <div className="mt-4 flex gap-1" aria-hidden>{way.steps.map((s) => <span key={s.id} className={`h-2.5 flex-1 rounded-full ${s.state === 'done' ? 'bg-k' : s.state === 'skipped' ? 'bg-warn' : s.id === way.next ? 'bg-k-light' : 'bg-white'}`} />)}</div>
            </section>
            {way.urgent && <p className="mt-4 flex items-start gap-3 rounded-3xl bg-[#fde7ea] p-4 sm:p-5"><Siren size={26} className="shrink-0" aria-hidden /><span><b>This person cannot wait.</b> No step holds up the visit. Finish the steps in any order, when there is time.</span></p>}
            {!way.here && <p className="mt-4 rounded-3xl bg-[#fff1cf] p-4 sm:p-5"><b>The patient is not here now.</b> The steps can be read, not changed.</p>}
            {parts.map((p) => {
                const list = way.steps.filter((s) => s.part === p.key);
                return list.length === 0 ? null : (
                    <Card key={p.key} title={p.title} area={p.area} className="mt-4">
                        <ol className="grid gap-2.5">
                            {list.map((s) => {
                                const turn = s.id === way.next;
                                // Not before what has to come first, and nothing of the room while the patient still waits outside.
                                const free = way.urgent || (!way.steps.slice(0, way.steps.indexOf(s)).some((x) => x.state === 'open' && x.must) && (s.part === 'before' || way.state !== 'arrived'));
                                const may = way.here && s.state === 'open' && free;
                                const now = may && (turn || opened === s.id);
                                return (
                                    <li key={s.id} aria-current={turn ? 'step' : undefined} aria-label={s.title} className={`rounded-2xl border-[1.5px] p-3.5 ${turn && way.here ? 'border-k bg-k-tint' : 'border-line'}`}>
                                        <div className="flex items-start gap-3">
                                            <span className={`mt-0.5 grid size-9 shrink-0 place-items-center rounded-full ${s.state === 'done' ? 'bg-good text-white' : s.state === 'skipped' ? 'bg-warn text-ink' : 'border-2 border-line bg-white'}`}>{s.state === 'done' ? <Check size={20} aria-hidden /> : s.state === 'skipped' ? <CircleSlash size={20} aria-hidden /> : s.locked ? <Lock size={16} className="text-mute" aria-hidden /> : null}<span className="sr-only">{s.state === 'done' ? 'Done' : s.state === 'skipped' ? 'Left out' : 'Open'}</span></span>
                                            <div className="min-w-0 flex-1">
                                                <h3 className="text-lg break-words">{s.title}</h3>
                                                {s.state === 'open' && <><p className="break-words text-mute">{s.note}</p><div className="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1.5"><StepNeeds s={s} late={turn && late} />{!turn && <span className="text-mute">{s.whoTitle}</span>}</div></>}
                                                {s.state === 'skipped' && <p className="font-semibold">Left out</p>}
                                                {s.state !== 'open' && !s.mark && <p className="text-mute">Done by itself</p>}
                                                {s.mark && <MarkLines m={s.mark} visit={visit} />}
                                            </div>
                                        </div>
                                        {now && !(open?.id === s.id) && <Now key={s.id} s={s} way={way} visit={visit} me={frame.me.name} />}
                                        {may && !now && s.mine && <Button quiet className="mt-3 max-sm:w-full" aria-label={`Open: ${s.title}`} onClick={() => setOpened(s.id)}>Do this step</Button>}
                                        {now && s.maySkip && open?.id !== s.id && <button type="button" className="mt-2 inline-flex min-h-11 items-center gap-1.5 px-1 font-semibold underline underline-offset-4" aria-label={`Leave out: ${s.title}`} onClick={() => setOpen({ id: s.id, what: 'skip' })}><SkipForward size={18} aria-hidden />Leave it out</button>}
                                        {way.here && s.mark?.mayBack && open?.id !== s.id && <button type="button" className="mt-1 inline-flex min-h-11 items-center gap-1.5 px-1 font-semibold underline underline-offset-4" aria-label={`Take back: ${s.title}`} onClick={() => setOpen({ id: s.id, what: 'back' })}><Undo2 size={18} aria-hidden />That was wrong</button>}
                                        {open?.id === s.id && (open.what === 'skip'
                                            ? <Why title="Leave this step out?" note={s.locked ? 'It is there for safety. Your name and the reason stay in the history.' : 'Your name and the reason stay in the history.'} label="Why?" yes="Yes, leave it out" path={`/centre/visits/${visit}/steps/${s.id}/skip`} onBack={() => setOpen(null)} />
                                            : <Why title="Open this step again?" note="What is there now stays in the history." label="What was wrong?" yes="Yes, open it again" path={`/centre/visits/${visit}/steps/${s.id}/back`} onBack={() => setOpen(null)} />)}
                                    </li>
                                );
                            })}
                        </ol>
                    </Card>
                );
            })}
            <div className="mt-4"><Button quiet onClick={() => router.visit(`/centre/visits/${visit}`)}>Back to the visit</Button></div>
        </CentreShell>
    );
}
