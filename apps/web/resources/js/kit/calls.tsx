import { callClock, callSays, isLate, lineSays, urgencies, type CallRow, type CallRuleView, type CallStep, type Doctor, type Urgency } from '@bwm/domain/ward-round';
import { router, useForm } from '@inertiajs/react';
import { Check, Footprints, MessageSquareReply, PhoneCall, Siren, UserRoundCheck } from 'lucide-react';
import { useState } from 'react';
import { newKey } from '@bwm/domain/bill';
import { day } from './money';
import { Chips, small, taken } from './special';
import { Button, Card, Field, Pill } from './ui';

export const at = (iso: string) => `${day(iso.slice(0, 10))}, ${iso.slice(11)}`;

/** Stands on every page with calls. */
export const NotTheAlarm = () => <p className="flex items-start gap-3 rounded-2xl bg-[#fde7ea] p-3.5"><Siren size={24} aria-hidden className="mt-0.5 shrink-0 text-bad" /><span><b>Somebody is in danger now?</b> Use the emergency call of your hospital. This page is not it.</span></p>;

export const Tick = ({ on, onFlip, children, off }: { on: boolean; onFlip: () => void; children: React.ReactNode; off?: boolean }) => <button type="button" role="checkbox" aria-checked={on} disabled={off} onClick={onFlip} className={`flex min-h-12 w-full items-center gap-3 rounded-2xl border-2 p-3 text-left ${on ? 'border-k bg-k-tint' : 'border-line bg-white'} ${off ? 'text-mute' : ''}`}><span className={`grid size-7 shrink-0 place-items-center rounded-lg border-2 ${on ? 'border-k bg-k text-white' : 'border-[#8b94a8]'}`}>{on && <Check size={18} aria-hidden />}</span><span className="min-w-0 flex-1 break-words">{children}</span></button>;

const names = (doctors: Doctor[], not?: string) => doctors.filter((d) => d.id !== not).map((d) => [d.id, `${d.name}${d.here ? ', on this ward now' : ''}`] as [string, string]);

function Answer({ c, step, doctors, onDone }: { c: CallRow; step: CallStep; doctors: Doctor[]; onDone: () => void }) {
    const form = useForm({ words: '', to: '' });
    const says = { said: ['What has the ward to do?', 'Send the answer'], pass: ['Words for your colleague', 'Give it to this doctor'], off: ['Why does nobody have to come?', 'Nobody has to come'] }[step as 'said' | 'pass' | 'off'];
    return (
        <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, to: d.to || null })); form.post(`/centre/beds/round/calls/${c.id}/${step}`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            {step === 'pass' && <Chips label="Who takes it?" options={names(doctors, c.doctor.id)} value={form.data.to} onPick={(v) => { form.setData('to', v); form.clearErrors('to'); }} error={form.errors.to} />}
            <Field label={says[0]!} unit={step === 'pass' ? 'can stay empty' : step === 'said' ? 'a medicine needs a prescription too' : undefined} htmlFor={`words-${c.id}`} error={form.errors.words}><textarea id={`words-${c.id}`} rows={2} maxLength={500} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>{says[1]}</Button></div>
        </form>
    );
}

/** One call, from the first word to the bed. */
export function CallCard({ c, doctors, rule, doctor, alone }: { c: CallRow; doctors: Doctor[]; rule?: CallRuleView | null; /** Goes on rounds. */ doctor: boolean; /** On the page of this patient. */ alone?: boolean }) {
    const [does, setDoes] = useState<CallStep | ''>('');
    const says = callSays(c);
    const late = isLate(c);
    const open = c.state === 'open' || c.state === 'coming';
    const post = (step: CallStep) => router.post(`/centre/beds/round/calls/${c.id}/${step}`, {}, { preserveScroll: true });
    return (
        <li id={c.id} data-area={says.area} className={`grid gap-3 rounded-3xl border-2 p-4 ${late ? 'border-bad bg-[#fff5f6]' : 'border-line'}`}>
            <div className="flex flex-wrap items-start justify-between gap-2"><div className="min-w-0">{alone ? <h3 className="text-xl">{urgencies[c.urgency].title}</h3> : <h3 className="text-xl break-words">{c.name}</h3>}<p>{!alone && [c.place, urgencies[c.urgency].title].filter(Boolean).join(', ')}{!alone && '. '}{c.by}, {at(c.at)}</p></div><div className="flex flex-wrap gap-1.5"><Pill area={says.area} icon={late ? Siren : undefined}>{says.words}</Pill><Pill area={late ? 'store' : 'control'}>{callClock(c)}</Pill></div></div>
            <dl className="grid gap-1.5 text-lg"><div className="break-words"><dt className="inline font-semibold">What happened: </dt><dd className="inline">{c.what}</dd></div>{c.now && <div className="break-words"><dt className="inline font-semibold">Now: </dt><dd className="inline">{c.now}</dd></div>}<div className="break-words"><dt className="inline font-semibold">Needed: </dt><dd className="inline">{c.ask}</dd></div></dl>
            {late && <p role="alert" className="rounded-2xl bg-[#fde7ea] p-3.5"><b>Call by phone now.</b> {rule ? <>Next is {rule.name}: <a href={`tel:${rule.phone}`} className="inline-flex min-h-11 items-center font-semibold underline">{rule.phone}</a></> : 'Ask who is next.'}</p>}
            {open && (does ? <Answer c={c} step={does} doctors={doctors} onDone={() => setDoes('')} /> : <div className="flex flex-wrap gap-2.5">
                {doctor && !(c.state === 'coming' && c.mine) && <Button icon={Footprints} className="min-h-14 max-sm:w-full" aria-label={`I come to ${c.name}`} onClick={() => post('coming')}>I come</Button>}
                {doctor && <Button quiet icon={MessageSquareReply} className={small} aria-label={`Answer about ${c.name}`} onClick={() => setDoes('said')}>Answer</Button>}
                {doctor && <Button quiet className={small} aria-label={`Give the call about ${c.name} to a colleague`} onClick={() => setDoes('pass')}>Give to a colleague</Button>}
                {/* Whoever has the call decides first. The rest comes after that. */}{!(doctor && c.mine && c.state === 'open') && <>
                    <Button quiet icon={UserRoundCheck} className={small} aria-label={`The doctor was with ${c.name}`} onClick={() => post('here')}>The doctor was here</Button>
                    <Button quiet className={small} aria-label={`Nobody has to come to ${c.name}`} onClick={() => setDoes('off')}>Not needed any more</Button></>}
            </div>)}
            <details><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">Every step ({c.lines.length})</summary><ol className="grid gap-2">{c.lines.map((l, i) => <li key={i} className="border-b border-line pb-2 break-words last:border-0">{lineSays(l)}<span className="block text-mute">{at(l.at)}</span></li>)}</ol></details>
            {!alone && <Button quiet className={`${small} justify-self-start`} aria-label={`Open the round of ${c.name}`} onClick={() => router.visit(`/centre/stays/${c.stay}/round`)}>Open the patient</Button>}
        </li>
    );
}

/** The ward calls: who, how soon, what happened, how it is now, what is needed. */
export function CallForm({ stay, doctors, onDone, start, to }: { /** Which page comes after it. Left out: the round. */ to?: 'chart';  stay: string; doctors: Doctor[]; onDone: () => void; /** Filled in from a score. Somebody reads it. */ start?: { what: string; now: string; urgency: Urgency | '' } }) {
    const form = useForm<{ key: string; doctor: string; urgency: Urgency | ''; what: string; now: string; ask: string }>({ key: newKey(), doctor: '', urgency: start?.urgency ?? '', what: start?.what ?? '', now: start?.now ?? '', ask: '' });
    const field = (k: 'what' | 'now' | 'ask', label: string, unit: string, most: number) => <Field label={label} unit={unit} htmlFor={`call-${k}`} error={form.errors[k]}><textarea id={`call-${k}`} rows={2} maxLength={most} value={form.data[k]} onChange={(e) => { form.setData(k, e.target.value); form.clearErrors(k); }} /></Field>;
    return (
        <Card area="store" title="Call a doctor" className="mt-4">
            <div className="grid gap-4"><NotTheAlarm />{start && <p className="rounded-2xl bg-[#e8ecff] p-3.5"><b>Filled in from what was measured.</b> Read it, and add what you see.</p>}
                <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, to }) as never); form.post(`/centre/stays/${stay}/calls`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
                    <Chips label="How soon?" options={(Object.keys(urgencies) as Urgency[]).map((k) => [k, `${urgencies[k].title}: ${urgencies[k].words}`] as [Urgency, string])} value={form.data.urgency} onPick={(v) => { form.setData('urgency', v); form.clearErrors('urgency'); }} error={form.errors.urgency} />
                    {doctors.length === 0 ? <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>No doctor is on the list.</b> Ask who runs the team here.</p> : <Chips label="Which doctor?" options={names(doctors)} value={form.data.doctor} onPick={(v) => { form.setData('doctor', v); form.clearErrors('doctor'); }} error={form.errors.doctor} />}
                    {field('what', 'What happened?', 'and since when', 500)}{field('now', 'How is the patient now?', 'what you see and measured, can stay empty', 500)}{field('ask', 'What do you need?', 'for example: come and look', 300)}
                    <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={PhoneCall} disabled={form.processing}>Call now</Button></div>
                </form>
            </div>
        </Card>
    );
}
