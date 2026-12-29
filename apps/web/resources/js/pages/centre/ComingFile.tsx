import { comingLook, daysWords, nightsWords, type ComingFile as File } from '@bwm/domain/stay-ahead';
import type { PlanBed } from '@bwm/domain/bed-board';
import { money } from '@bwm/domain/place';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, CalendarDays, Check, Phone, UserRoundCheck, X } from 'lucide-react';
import { useState } from 'react';
import { BedPick, Wishes } from '@/kit/BedFinder';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken, WordsForm } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

const at = (iso: string) => `${day(iso.slice(0, 10))}, ${iso.slice(11)}`;
const left: Record<string, string> = { enough: 'There is enough money left for this year.', none: 'No money is left for this year.', part: 'Only a part is left' };

function Move({ p, onDone }: { p: File; onDone: () => void }) {
    const form = useForm({ day: p.day, time: p.time ?? '' });
    return (
        <form noValidate className="mt-4 grid gap-3 rounded-2xl bg-white p-4 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, time: d.time || null })); form.post(`/centre/coming/${p.id}/day`, { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            <Field label="New day" htmlFor="move-day" error={form.errors.day}><input id="move-day" type="date" min={p.today} value={form.data.day} onChange={(e) => form.setData('day', e.target.value)} /></Field>
            <Field label="Be there at" htmlFor="move-time" error={form.errors.time}><input id="move-time" type="time" value={form.data.time} onChange={(e) => form.setData('time', e.target.value)} /></Field>
            <div className="flex flex-wrap gap-2.5 sm:col-span-2"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Change the day</Button></div>
        </form>
    );
}

function Cost({ p, counts }: { p: File; /** The hospital has its own price lists. */ counts: boolean }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ total: '', least: '', most: '', words: '' });
    const line = (k: 'total' | 'least' | 'most', label: string, unit?: string) => <Field label={label} unit={unit} htmlFor={`cost-${k}`} error={form.errors[k]}><input id={`cost-${k}`} inputMode="decimal" maxLength={15} autoComplete="off" value={form.data[k]} onChange={(e) => { form.setData(k, e.target.value); form.clearErrors(k); }} /></Field>;
    const now = p.costs[0];
    return (
        <Card title="What it costs most likely" note="An estimate, never a promise. The patient sees the newest one">
            {now ? <div data-area="money" className="rounded-2xl bg-k-tint p-4"><p>The whole stay: <b className="num text-lg">{money(now.total)}</b></p><p>The patient pays: <b className="num text-lg">{now.least === now.most ? money(now.most) : `${money(now.least)} to ${money(now.most)}`}</b></p>{now.words && <p className="mt-1 break-words"><b>Not in it:</b> {now.words}</p>}<p className="mt-1 text-mute">{now.by}, {at(now.at)}</p></div> : <p>Nobody has written it yet. The patient sees: ask the hospital.</p>}
            {p.aid && <p className="mt-3"><b>{p.aid.name || 'Medical aid'}:</b> {p.aid.said === null ? 'nobody has asked yet how much is left.' : `asked on ${day(p.aid.said)}. ${p.aid.left === 'part' && p.aid.cents !== null ? `${left.part}: ${money(p.aid.cents)}.` : left[p.aid.left ?? ''] ?? 'Not known how much is left.'} That is about visits. For a stay the medical aid has to say yes by itself.`}</p>}
            {p.costs.length > 1 && <details className="mt-3"><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">What the patient was told before</summary><ul className="grid gap-2">{p.costs.slice(1).map((c) => <li key={c.id} className="border-b border-line pb-2">{money(c.total)}, the patient {money(c.least)} to {money(c.most)}<span className="block text-mute">{c.by}, {at(c.at)}</span></li>)}</ul></details>}
            {p.can.cost && p.state === 'planned' && (open ? (
                <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-4 sm:grid-cols-3" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/coming/${p.id}/cost`, { preserveScroll: true, onSuccess: (x) => { if (taken(x)) { setOpen(false); form.reset(); } } }); }}>
                    {line('total', 'The whole stay')}{line('least', 'Patient pays at least')}{line('most', 'Patient pays at most')}
                    <div className="sm:col-span-3"><Field label="What is not in it?" unit="in simple words, the patient reads it" htmlFor="cost-words" error={form.errors.words}><input id="cost-words" maxLength={300} autoComplete="off" value={form.data.words} onChange={(e) => form.setData('words', e.target.value)} /></Field></div>
                    <div className="flex flex-wrap gap-2.5 sm:col-span-3"><Button quiet onClick={() => setOpen(false)}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
                </form>) : <Button quiet className={`${small} mt-3`} onClick={() => setOpen(true)}>{now ? 'Write a new estimate' : 'Write an estimate'}</Button>)}
            {counts && <Button quiet={!!now} className={`${small} mt-3`} onClick={() => router.visit(`/centre/coming/${p.id}/estimate`)}>{p.state === 'planned' ? 'Count it from our prices' : 'How close was it?'}</Button>}
        </Card>
    );
}

/** For somebody without the app: what the person says at the desk or by phone. */
function Write({ p, onDone }: { p: File; onDone: () => void }) {
    const first = { medicines: p.health?.medicines ?? '', allergies: p.health?.allergies ?? '', more: p.health?.more ?? '', callName: p.about?.callName ?? '', callPhone: p.about?.callPhone ?? '', callWho: p.about?.callWho ?? '', food: p.about?.food ?? '', help: p.about?.help ?? '' };
    const form = useForm({ told: '', ...first });
    const field = (k: keyof typeof form.data, label: string, unit: string | undefined, most: number, tall = false) => <Field label={label} unit={unit} htmlFor={`write-${k}`} error={form.errors[k]}>{tall ? <textarea id={`write-${k}`} rows={2} maxLength={most} value={form.data[k]} onChange={(e) => form.setData(k, e.target.value)} /> : <input id={`write-${k}`} maxLength={most} autoComplete="off" value={form.data[k]} onChange={(e) => { form.setData(k, e.target.value); form.clearErrors(k); }} />}</Field>;
    return (
        <form noValidate className="grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/coming/${p.id}/form`, { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            {field('told', 'Who tells you?', 'for example the patient, by phone', 100)}
            {p.can.reads ? <>{field('medicines', 'Medicines', 'with how much and when', 1000, true)}{field('allergies', 'Allergies', 'write "none" when somebody says so', 1000, true)}{field('more', 'Anything else', undefined, 1000, true)}</> : <p>Medicines and allergies are for people who treat. A nurse asks for them.</p>}
            <div className="grid gap-4 sm:grid-cols-2">{field('callName', 'Whom can we call?', undefined, 80)}{field('callPhone', 'Phone of this person', undefined, 30)}{field('callWho', 'Who is it?', undefined, 40)}{field('food', 'Food', 'what the patient does not eat', 200)}</div>
            {field('help', 'Help that is needed', undefined, 300)}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

function Say({ p, id, title }: { p: File; id: string; title: string }) {
    const [open, setOpen] = useState(false);
    const form = useForm<{ paper: string; yes: boolean; told: string }>({ paper: id, yes: true, told: '' });
    const send = (yes: boolean) => { form.transform((d) => ({ ...d, yes })); form.post(`/centre/coming/${p.id}/answer`, { preserveScroll: true, onSuccess: (x) => { if (taken(x)) { setOpen(false); form.reset(); } } }); };
    if (!open) return <Button quiet className={small} aria-label={`Write an answer: ${title}`} onClick={() => setOpen(true)}>Write an answer</Button>;
    return <div className="mt-2 grid gap-3 rounded-2xl bg-k-tint p-3.5"><p>Read the words aloud first. A no is fine.</p><Field label="Who says it?" unit="for example the patient, at the desk" htmlFor={`say-${id}`} error={form.errors.told}><input id={`say-${id}`} maxLength={100} autoComplete="off" value={form.data.told} onChange={(e) => { form.setData('told', e.target.value); form.clearErrors(); }} /></Field><div className="flex flex-wrap gap-2.5"><Button quiet className={small} onClick={() => setOpen(false)}>Back</Button><Button className={small} onClick={() => send(true)}>Said yes</Button><Button quiet className={small} onClick={() => send(false)}>Said no</Button></div></div>;
}

/** What the bed should have, and a bed that waits for this person. */
function Bed({ p, f }: { p: File; f: PlanBed }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ bed: '', at_once: false });
    return (
        <Card title="The bed" note={f.hold ? `${f.hold.place} is held, ${f.hold.atOnce ? 'from now on' : 'from the day on'}` : 'No bed is held yet'}>
            <div className="grid gap-4">
                {f.can.wish ? <Wishes path={`/centre/coming/${p.id}/wishes`} marks={f.marks} value={f.wishes} /> : <p>{f.marks.filter((m) => f.wishes.includes(m.id)).map((m) => m.name).join(', ') || 'No wishes.'}</p>}
                {f.can.hold && (open ? (
                    <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/coming/${p.id}/hold`, { preserveScroll: true, onSuccess: (x) => { if (taken(x)) { setOpen(false); form.reset(); } } }); }}>
                        <BedPick later beds={f.beds.filter((b) => !b.held || b.held.mine)} marks={f.marks} wishes={f.wishes} ward={f.ward} value={form.data.bed} onPick={(b) => { form.setData('bed', b.id); form.clearErrors(); }} />
                        {form.errors.bed && <p role="alert" className="font-semibold text-[#a3123f]">{form.errors.bed}</p>}
                        <Chips label="From when?" options={[['day', 'From the day on'], ['now', 'From now on']] as ['day' | 'now', string][]} value={form.data.at_once ? 'now' : 'day'} onPick={(v) => form.setData('at_once', v === 'now')} />
                        <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setOpen(false)}>Back</Button><Button type="submit" disabled={form.processing}>Hold this bed</Button></div>
                    </form>) : <div className="flex flex-wrap gap-2.5"><Button quiet className={small} onClick={() => setOpen(true)}>{f.hold ? 'Hold another bed' : 'Hold a bed'}</Button>{f.hold && <Button quiet className={small} onClick={() => router.post(`/centre/coming/${p.id}/hold/off`, {}, { preserveScroll: true })}>Do not hold it any more</Button>}</div>)}
            </div>
        </Card>
    );
}

/** One planned stay: what the patient has prepared, and what is still open. */
export default function ComingFile({ plan: p, ...frame }: CentreFrame & { plan: File }) {
    const [does, setDoes] = useState<'' | 'move' | 'off'>('');
    const [writes, setWrites] = useState(false);
    const look = comingLook(p);
    const open = p.state === 'planned';
    return (
        <CentreShell at="beds" title="A planned stay" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/beds/coming')}>Who comes</Button>{p.stay && <Button onClick={() => router.visit(`/centre/stays/${p.stay}`)}>Open the stay</Button>}{frame.new.includes('admissions') && p.state !== 'off' && <Button quiet onClick={() => router.post('/centre/beds/admissions', { plan: p.id })}>Medical aid, deposit and band</Button>}</div>
            <section className="hero rounded-3xl p-5 lg:p-7">
                <Pill area={open ? look.area : 'control'}>{open ? look.words : p.state === 'here' ? 'Has come' : 'Called off'}</Pill>
                <h2 className="mt-2 text-3xl break-words">{p.patient.name}</h2><p className="mt-1">Born {day(p.patient.birthDate)}, {p.patient.age} years old, file {p.patient.number}{p.patient.phone && `, ${p.patient.phone}`}</p>
                <p className="mt-2 font-head text-xl font-bold">{open && `${daysWords(p.days)}, `}{day(p.day)}{p.time && `, ${p.time}`}</p><p>{[nightsWords(p.nights), p.ward, p.doctor].filter(Boolean).join('. ')}</p>
                {p.off && <p className="mt-2 break-words">{p.off}</p>}
                {open && p.can.plan && !does && <div className="mt-4 flex flex-wrap gap-2.5">{p.days === 0 && <Button icon={UserRoundCheck} className="min-h-14 max-sm:w-full" onClick={() => router.post(`/centre/coming/${p.id}/here`)}>This person is here</Button>}<Button quiet icon={CalendarDays} className="min-h-14 max-sm:w-full" onClick={() => setDoes('move')}>Another day</Button><Button quiet icon={X} className="min-h-14 max-sm:w-full" onClick={() => setDoes('off')}>Call it off</Button></div>}
                {does === 'move' && <Move p={p} onDone={() => setDoes('')} />}
                {does === 'off' && <WordsForm path={`/centre/coming/${p.id}/off`} label="Why is it called off?" button="Call it off" onDone={() => setDoes('')} />}
            </section>
            {open && !p.patient.inApp && <p className="mt-4 rounded-2xl bg-[#fff1cf] p-4"><b>This patient does not have the app of this hospital yet.</b> The desk gives a code after looking at the ID. Without it, somebody here writes the form and the answers below, by phone or when the person comes.</p>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <div className="grid gap-4">
                    <Card title="What the patient wrote" note={p.writer ? `${p.toldBy}. Written down by ${p.writer}` : p.filled ? `Sent ${at(p.filled)}` : 'Not sent yet'}>
                        {p.about && <dl className="grid gap-3"><div><dt className="text-mute">Whom to call</dt><dd className="break-words"><b>{p.about.callName}</b>{p.about.callWho && `, ${p.about.callWho}`}<a href={`tel:${p.about.callPhone}`} className="flex min-h-11 items-center gap-1.5 font-semibold underline"><Phone size={18} aria-hidden />{p.about.callPhone}</a></dd></div>{([['Food', p.about.food], ['Help that is needed', p.about.help]] as const).map(([k, v]) => <div key={k}><dt className="text-mute">{k}</dt><dd className="break-words whitespace-pre-wrap">{v || 'Nothing written'}</dd></div>)}</dl>}
                        {p.health ? <dl className="mt-3 grid gap-3 border-t border-line pt-3">{([['Medicines', p.health.medicines], ['Allergies', p.health.allergies], ['More', p.health.more]] as const).map(([k, v]) => <div key={k}><dt className="text-mute">{k}</dt><dd className="break-words whitespace-pre-wrap">{v || 'Nothing written. Ask again.'}</dd></div>)}</dl> : p.filled && <p className="mt-3 text-mute">Medicines and allergies are only for people who treat.</p>}
                        {p.filled && p.health && <p className="mt-3 text-mute">In the words of the patient. Ask again when the person comes.</p>}
                        {p.write && open && (writes ? <div className="mt-3"><Write p={p} onDone={() => setWrites(false)} /></div> : <Button quiet className={`${small} mt-3`} onClick={() => setWrites(true)}>{p.about ? 'Change it for the patient' : 'Write it for the patient'}</Button>)}
                    </Card>
                    {open && p.bed && <Bed p={p} f={p.bed} />}
                    {p.why !== null && <Card title="Why this person comes"><p className="break-words whitespace-pre-wrap">{p.why}</p></Card>}
                    <Card title="Messages"><p>{p.told ? `Asked to prepare on ${at(p.told)}.` : 'No message went out yet.'}</p><p>{p.reminded ? `Reminded on ${at(p.reminded)}.` : 'Not reminded yet.'}</p>{p.things > 0 && <p>Has ticked {p.packed} of {p.things} things to bring.</p>}</Card>
                </div>
                <div className="grid gap-4">
                    <Card title="Papers" note="Your own words. A no is an answer too">{p.answers.length === 0 ? <p>You have no papers.</p> : <ul className="grid gap-3">{p.answers.map((a) => (
                        <li key={a.id} data-area={a.answer === null ? 'day' : a.answer ? 'money' : 'support'} className="rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-center justify-between gap-2"><b className="min-w-0 font-head text-lg break-words">{a.title}</b><Pill area={a.answer === null ? 'day' : a.answer ? 'money' : 'support'} icon={a.answer === null ? undefined : a.answer ? Check : X}>{a.answer === null ? 'No answer yet' : a.answer ? 'Yes' : 'No'}</Pill></div>
                            {a.by && a.at && <p className="text-mute">{a.by}{a.writer && `, written down by ${a.writer}`}, {at(a.at)}{a.old && '. The words have changed since'}</p>}<details><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">Read the words</summary><p className="break-words whitespace-pre-wrap">{a.body}</p></details>{p.write && open && !a.old && <Say p={p} id={a.id} title={a.title} />}</li>))}</ul>}</Card>
                    <Cost p={p} counts={p.can.cost && p.state !== 'off' && frame.new.includes('stay-prices')} />
                </div>
            </div>
        </CentreShell>
    );
}
