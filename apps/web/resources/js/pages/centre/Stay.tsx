import type { ShortDecision } from '@bwm/domain/close-care';
import { dayWords, stayWays, type StayPage, type StayWay } from '@bwm/domain/wards';
import type { StayFind } from '@bwm/domain/bed-board';
import { router, useForm } from '@inertiajs/react';
import { ShieldAlert, ArrowLeft, ArrowLeftRight, BedDouble, Check, DoorOpen, Undo2, X, House } from 'lucide-react';
import { useState } from 'react';
import { BedPick, Wishes } from '@/kit/BedFinder';
import { CentreShell } from '@/kit/CentreShell';
import { CloseButtons, DecisionNote } from '@/kit/closecare';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { FromPaper } from '@/kit/paperline';
import { Chips, taken, WordsForm } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { useLive } from '@/kit/useLive';

function Give({ s, onDone }: { s: StayPage; onDone: () => void }) {
    const form = useForm({ bed: '', why: '' });
    const first = s.state === 'asked';
    return (
        <Card area="centres" title={first ? 'Give a bed' : 'Move to another bed'} note="Only beds that are clean and free">
            {s.free.length === 0 ? <p>No bed is free now. Somebody has to clean one, or somebody goes home first.</p> : (
                <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/stays/${s.id}/bed`, { onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
                    {s.free.map((w) => <Chips key={w.ward} label={w.ward} about={`${w.ward}, bed`} options={w.beds.map((b) => [b.id, b.name] as [string, string])} value={form.data.bed} onPick={(v) => { form.setData('bed', v); form.clearErrors('bed'); }} />)}
                    {form.errors.bed && <p role="alert" className="font-semibold text-bad">{form.errors.bed}</p>}
                    {!first && <Field label="Why does this person move?" unit="nothing about the illness" htmlFor="move-why" error={form.errors.why}><input id="move-why" maxLength={200} autoComplete="off" value={form.data.why} onChange={(e) => form.setData('why', e.target.value)} /></Field>}
                    <div className="flex flex-wrap gap-2.5">{!first && <Button quiet onClick={onDone}>Back</Button>}<Button type="submit" icon={BedDouble} disabled={form.processing}>{first ? 'Give this bed' : 'Move'}</Button></div>
                </form>)}
        </Card>
    );
}

function End({ s, onDone }: { s: StayPage; onDone: () => void }) {
    const form = useForm<{ way: StayWay | ''; words: string }>({ way: s.ready ? 'home' : '', words: '' });
    return (
        <Card area="control" title="The stay ends">
            {!s.ready && <p className="mb-3 rounded-2xl bg-[#fff1cf] p-3.5"><b>Nobody who treats this patient has said "may go".</b> Ask first. If the stay ends all the same, write why.</p>}
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/stays/${s.id}/end`, { onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
                <Chips label="How does it end?" options={Object.entries(stayWays) as [StayWay, string][]} value={form.data.way} onPick={(v) => { form.setData('way', v); form.clearErrors('way'); }} error={form.errors.way} />
                <Field label="Words" unit={s.ready ? 'if something has to be known' : 'why it ends now'} htmlFor="end-words" error={form.errors.words}><textarea id="end-words" rows={2} maxLength={500} value={form.data.words} onChange={(e) => form.setData('words', e.target.value)} /></Field>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>The stay ends now</Button></div>
            </form>
        </Card>
    );
}

/** With the live board: wishes, what fits, and what stands against a bed. */
function Find({ s, f, onDone }: { s: StayPage; f: StayFind; onDone: () => void }) {
    const form = useForm({ bed: '', why: '', over: '' });
    const first = s.state === 'asked';
    const bed = f.beds.find((b) => b.id === form.data.bed);
    const held = !!bed?.held && bed.held.counts && !bed.held.mine;
    const { stale } = useLive('stay', s, 20);
    return (
        <Card area="centres" title={first ? 'Give a bed' : 'Move to another bed'} note="The program sorts. You decide">
            <div className="grid gap-4">
                {stale && <p role="alert" className="font-semibold text-[#a3123f]">Nothing new comes in. Look at your internet.</p>}
                {f.can.wish && <Wishes path={`/centre/stays/${s.id}/wishes`} marks={f.marks} value={f.wishes} />}
                <BedPick beds={f.beds} marks={f.marks} wishes={f.wishes} ward={f.ward} value={form.data.bed} onPick={(b) => { form.setData('bed', b.id); form.clearErrors(); }} />
                <form noValidate className={`grid gap-4 ${bed ? 'sticky bottom-24 z-10 rounded-2xl border-2 border-k bg-white p-3.5 shadow-lg lg:bottom-4' : ''}`} onSubmit={(e) => { e.preventDefault(); form.post(`/centre/stays/${s.id}/bed`, { onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
                    {form.errors.bed && <p role="alert" className="font-semibold text-bad">{form.errors.bed}</p>}
                    {held && <Field label="This bed is held. Why does this person need it more?" unit="nothing about the illness" htmlFor="over-why" error={form.errors.over}><input id="over-why" maxLength={200} autoComplete="off" value={form.data.over} onChange={(e) => form.setData('over', e.target.value)} /></Field>}
                    {!first && <Field label="Why does this person move?" unit="nothing about the illness" htmlFor="move-why" error={form.errors.why}><input id="move-why" maxLength={200} autoComplete="off" value={form.data.why} onChange={(e) => form.setData('why', e.target.value)} /></Field>}
                    <div className={`flex flex-wrap gap-2.5 ${bed ? 'max-lg:pr-16' : ''}`}>{!first && <Button quiet onClick={onDone}>Back</Button>}<Button type="submit" icon={BedDouble} className="min-h-14 max-sm:w-full" disabled={form.processing}>{bed ? `${first ? 'Give' : 'Move to'} ${bed.ward}, bed ${bed.name}` : first ? 'Give this bed' : 'Move'}</Button></div>
                </form>
            </div>
        </Card>
    );
}

function Likely({ s, f }: { s: StayPage; f: StayFind }) {
    const form = useForm({ day: f.likely ?? '' });
    return <Card title="Goes most likely on" note="A guess that helps to find beds. It is not yet &quot;may go&quot;"><form noValidate className="flex flex-wrap items-end gap-3" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ day: d.day || null })); form.post(`/centre/stays/${s.id}/likely`, { preserveScroll: true }); }}><div className="min-w-44 flex-1"><Field label="Day" htmlFor="likely-day" error={form.errors.day}><input id="likely-day" type="date" min={f.today} value={form.data.day} onChange={(e) => form.setData('day', e.target.value)} /></Field></div><Button quiet type="submit" disabled={form.processing || form.data.day === (f.likely ?? '')}>Save the day</Button></form></Card>;
}

/** One stay: where somebody lies, and every step with a name and a time. */
export default function Stay({ stay: s, theatre, decision, ...frame }: CentreFrame & { decision: ShortDecision | null; stay: StayPage; theatre: { id: string; what: string; day: string; signed: boolean }[] }) {
    const [does, setDoes] = useState<'' | 'move' | 'end' | 'no'>('');
    const here = s.state === 'in';
    const pill = { asked: ['day', 'Waits for a bed'], in: s.ready ? ['support', 'May go'] : ['centres', 'Is here'], gone: ['control', 'Has gone'], no: ['control', 'No stay'] }[s.state] as ['day', string];
    const back = () => setDoes('');
    return (
        <CentreShell at="beds" title={`Stay ${s.number}`} frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/beds')}>Beds</Button>{s.files && <Button quiet onClick={() => router.visit(`/centre/patients/${s.patient.id}`)}>File of the patient</Button>}{frame.can.wardLead && frame.new.includes('ward-lead') && s.state === 'in' && <Button quiet icon={ShieldAlert} onClick={() => router.visit(`/centre/stays/${s.id}/risks`)}>Care and risks</Button>}{frame.goingHome != null && s.goes && <Button quiet={!s.ready} icon={House} onClick={() => router.visit(`/centre/going-home/${s.id}`)}>Page for home</Button>}{s.coming && frame.new.includes('stay-ahead') && <Button quiet onClick={() => router.visit(`/centre/coming/${s.coming}`)}>Prepared at home</Button>}{frame.can.cupboards && frame.new.includes('ward-stock') && <Button quiet onClick={() => router.visit(`/centre/stays/${s.id}/items`)}>Used from the cupboards</Button>}{s.can.cases && frame.new.includes('stay-cases') && <Button quiet onClick={() => router.visit(`/centre/stays/${s.id}/case`)}>Days and costs</Button>}{s.can.round && frame.new.includes('ward-round') && <Button quiet onClick={() => router.visit(`/centre/stays/${s.id}/round`)}>Round, orders and calls</Button>}{frame.can.wardShift && <CloseButtons id={s.id} here={here} died={s.died} fresh={frame.new} />}{here && frame.can.wardShift && frame.new.includes('ward-nurse') && <Button quiet onClick={() => router.visit(`/centre/stays/${s.id}/chart`)}>Chart and tasks</Button>}{s.family && <Button quiet onClick={() => router.visit(`/centre/stays/${s.id}/family`)}>Family</Button>}{s.admission && <Button quiet={s.admission.band !== 'none' || !here && s.state !== 'asked'} onClick={() => router.post('/centre/beds/admissions', { stay: s.id })}>{s.admission.band === 'none' && (here || s.state === 'asked') ? 'No band yet: look who this is' : 'Band, deposit and things'}</Button>}</div>
            {here && <DecisionNote d={decision} id={s.id} />}
            {s.admission && (s.ready || s.state === 'gone') && (s.admission.things > 0 || s.admission.held > 0) && <p className="mb-4 rounded-2xl bg-[#fff1cf] p-4"><b>We still have something of this person:</b> {[s.admission.things > 0 && (s.admission.things === 1 ? '1 thing' : `${s.admission.things} things`), s.admission.held > 0 && `a deposit of ${money(s.admission.held)}`].filter(Boolean).join(' and ')}.</p>}
            {theatre.length > 0 && <ul className="mb-4 grid gap-2" aria-label="Operations">{theatre.map((o) => <li key={o.id} className="flex flex-wrap items-center gap-3 rounded-2xl bg-[#efe7ff] p-3.5"><p className="min-w-48 flex-1 break-words"><b>{o.what}</b>, {day(o.day)}<span className="block">{o.signed ? 'The note is signed. Read what the ward has to do' : 'The note is not signed yet'}</span></p><Button quiet aria-label={`Open the operation: ${o.what}`} onClick={() => router.visit(`/centre/theatre/${o.id}`)}>Open</Button></li>)}</ul>}
            <section className="hero rounded-3xl p-5 lg:p-7">
                <Pill area={pill[0]}>{pill[1]}</Pill>
                <h2 className="mt-2 text-3xl break-words">{s.patient.name}</h2><p className="mt-1">Born {day(s.patient.birthDate)}, {s.patient.age} years old, file {s.patient.number}</p>
                <p className="mt-2 font-head text-xl font-bold">{s.place ?? (s.state === 'asked' ? (s.wish ? `Asked for ${s.wish}` : 'Any ward') : 'No bed any more')}</p>
                {s.since && <p>Since {day(s.since.slice(0, 10))}, {s.since.slice(11)}{s.days ? `, ${dayWords(s.days)}` : ''}</p>}
                {here && !does && <div className="mt-4 flex flex-wrap gap-2.5">
                    {s.can.ask && <Button quiet={s.ready} icon={s.ready ? Undo2 : Check} className="min-h-14 max-sm:w-full" onClick={() => router.post(`/centre/stays/${s.id}/ready`, { yes: !s.ready })}>{s.ready ? 'Not yet, take it back' : 'This patient may go'}</Button>}
                    {s.can.give && <Button quiet icon={ArrowLeftRight} className="min-h-14 max-sm:w-full" onClick={() => setDoes('move')}>Another bed</Button>}
                    {s.can.end && <Button quiet={!s.ready} icon={DoorOpen} className="min-h-14 max-sm:w-full" onClick={() => setDoes('end')}>The stay ends</Button>}
                </div>}
            </section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <div className="grid gap-4">
                    {(does === 'move' || (s.state === 'asked' && s.can.give)) && (s.find ? <Find s={s} f={s.find} onDone={back} /> : <Give s={s} onDone={back} />)}
                    {s.state === 'asked' && s.find?.can.wish && !s.can.give && <Card title="What the bed should have"><Wishes path={`/centre/stays/${s.id}/wishes`} marks={s.find.marks} value={s.find.wishes} /></Card>}
                    {s.find?.can.likely && !s.ready && <Likely s={s} f={s.find} />}
                    {does === 'end' && <End s={s} onDone={back} />}
                    {s.why !== null && <Card title="Why this person stays"><p className="break-words whitespace-pre-wrap">{s.why}</p></Card>}
                    {s.state === 'asked' && s.can.ask && (does === 'no' ? <WordsForm path={`/centre/stays/${s.id}/withdraw`} label="Why is no bed needed?" button="No bed is needed" onDone={back} /> : <Button quiet icon={X} className="justify-self-start" onClick={() => setDoes('no')}>No bed is needed any more</Button>)}
                </div>
                <Card title="What happened" note="With name and time. Nobody can change it"><ol className="grid gap-3">{s.lines.map((l, i) => <li key={i} className="border-b border-line pb-3 last:border-0 last:pb-0"><b className="font-head text-lg break-words">{l.what}</b>{l.words && <span className="block break-words">{l.words}</span>}<span className="block text-mute">{day(l.at.slice(0, 10))}, {l.at.slice(11)}{l.by && `, ${l.by}`}</span></li>)}</ol></Card>
            </div>
            <FromPaper lines={s.paper} />
        </CentreShell>
    );
}
