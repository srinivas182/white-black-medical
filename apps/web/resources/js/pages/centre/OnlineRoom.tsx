import type { PrescribePage } from '@bwm/domain/script';
import { longestPart, noteParts, type NoteBody, type NotePart } from '@bwm/domain/note';
import { ends, knows, wants, type CareRoom, type EndsAs, type KnowsBy, type UsedWay } from '@bwm/domain/room';
import { router } from '@inertiajs/react';
import { ArrowLeft, CalendarPlus, CheckCheck, DoorOpen, HeartPulse, MapPin, NotebookPen, Phone, ScrollText, Send, ShieldAlert, Signature, UserCheck } from 'lucide-react';
import { useState } from 'react';
import { CallStage } from '@/kit/CallStage';
import { CentreShell } from '@/kit/CentreShell';
import { HealthLines } from '@/kit/Health';
import { AskInterpreter } from '@/kit/interpreter';
import { day } from '@/kit/money';
import { useDraft } from '@/kit/NoteForm';
import type { CentreFrame } from '@/kit/page';
import { RoomChat } from '@/kit/RoomChat';
import { Button, Card, Choice, Field, Notice, Pill, type Message } from '@/kit/ui';
import { PrescribeForm } from '@/kit/PrescribeForm';
import { ask } from '@/kit/ask';
import { useRoom } from '@/kit/useRoom';

/** The note next to the call. It is kept while typing and signed after the visit, on the page with the whole story. */
function NoteBeside({ patient, start }: { patient: string; start: NoteBody }) {
    const [body, setBody] = useState<NoteBody>(start);
    const draft = useDraft(`/centre/patients/${patient}/note/draft`, null);
    const type = (key: NotePart, text: string) => { const next = { ...body, [key]: text }; setBody(next); draft.keep(next); };
    return (
        <Card area="day" title="Your note" note="Kept while you type. You sign it after the visit.">
            <div className="grid gap-3">{noteParts.map((p) => <Field key={p.key} label={p.title} htmlFor={`note-${p.key}`}><textarea id={`note-${p.key}`} rows={p.key === 'reason' ? 1 : 2} maxLength={longestPart} value={body[p.key] ?? ''} placeholder={p.hint} className="field-sizing-content" onChange={(e) => type(p.key, e.target.value)} /></Field>)}</div>
            <p aria-live="polite" className="mt-2 text-mute empty:hidden">{draft.state}</p>
        </Card>
    );
}

/** A prescription next to the call: the page never changes, so the line stays open. */
function ScriptBeside({ patient }: { patient: string }) {
    const [page, setPage] = useState<PrescribePage | null>(null);
    const [said, setSaid] = useState<{ message: Message; id: string | null } | null>(null);
    const start = async () => { const got = await ask<{ form: PrescribePage }>('GET', `/centre/patients/${patient}/scripts/form`); if (got.ok) { setPage(got.data.form); setSaid(null); } else setSaid({ message: got.message, id: null }); };
    if (page) return <PrescribeForm page={page} onBack={() => setPage(null)} onDone={(id, message) => { setPage(null); setSaid({ message, id }); }} />;
    return (
        <Card area="money" title="Prescription" note="The call goes on while you write.">
            <Notice message={said?.message ?? null} />
            <div className="flex flex-wrap gap-2.5 max-sm:*:w-full">{said?.id && <Button icon={ScrollText} onClick={() => window.open(`/centre/scripts/${said.id}`, '_blank', 'noopener')}>Open it in a new tab</Button>}<Button quiet icon={ScrollText} onClick={() => void start()}>{said?.id ? 'Write another one' : 'Write a prescription'}</Button></div>
        </Card>
    );
}

export default function OnlineRoom({ room: first, draft, ...frame }: CentreFrame & { room: CareRoom; draft: NoteBody | null }) {
    const base = `/centre/visits/${first.visit}/online`;
    const { room, step, message, errors, busy, away, fixed } = useRoom<CareRoom>(base, first);
    const [ending, setEnding] = useState(false);
    const [end, setEnd] = useState<{ ended: EndsAs | ''; known: KnowsBy | ''; used: UsedWay | '' }>({ ended: '', known: '', used: '' });
    const p = room.patient;
    const name = p.name.split(' ')[0] ?? p.name;
    const reach = p.reach ?? p.phone;
    const minutes = room.waited ? `has waited ${room.waited} ${room.waited === 1 ? 'minute' : 'minutes'}` : 'has just come';
    const heads: Record<CareRoom['state'], [string, string]> = {
        early: [`Opens for the patient at ${room.opens}`, `Booked for ${room.time} with ${room.doctor}.`],
        ask: [`${name} is not here yet`, room.linked ? (room.invited ? `The link was sent at ${room.invited}.` : 'Send the link, or call.') : 'There is no app for this file yet. Give a code from the file, or call.'],
        waits: [room.there ? `${name} ${minutes}` : `${name} was here, but closed the page`, room.want ? `Wants: ${wants[room.want].title.toLowerCase()}. ${wants[room.want].note}.` : ''],
        open: [room.there ? `${name} is here` : `${name} has closed the page`, room.want === 'chat' ? 'Wants to write only.' : room.calls ? 'Go into the call. You can write and take notes at the same time.' : 'No call service: please call by phone.'],
        over: ['The visit is finished', room.ended ? `${ends[room.ended].title}. ${room.known ? `${knows[room.known]}.` : ''}` : ''],
        closed: ['This visit is closed', 'The time is over, or it was cancelled.'],
    };
    const talks = room.state === 'open' && room.calls && room.want !== null && room.want !== 'chat';
    const finish = async () => { if (await step('finish', { ended: end.ended, known: end.known || null, used: end.used || null })) { setEnding(false); window.scrollTo(0, 0); } };
    return (
        <CentreShell at="online" title="Online room" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/online')}>Online visits</Button></div>
            <section aria-live="polite" data-area={room.state === 'waits' ? 'day' : room.state === 'open' ? 'money' : undefined} className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{heads[room.state][0]}</h2><p className="mt-1 text-lg break-words">{heads[room.state][1]}</p></div>
                {room.state === 'waits' && <Button icon={DoorOpen} className="min-h-14 max-sm:w-full lg:text-xl" disabled={busy} onClick={() => void step('admit')}>Let {name} in</Button>}
                {['ask', 'early'].includes(room.state) && room.linked && <Button icon={Send} className="max-sm:w-full" disabled={busy} onClick={() => void step('invite')}>Send the link</Button>}
                {room.state === 'open' && !ending && <Button quiet icon={CheckCheck} className="min-h-14 max-sm:w-full" onClick={() => setEnding(true)}>Finish the visit</Button>}
                {room.state === 'over' && draft !== null && <Button icon={Signature} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/centre/patients/${p.id}/story`)}>Read and sign the note</Button>}
                {room.state === 'over' && ['come', 'broken'].includes(room.ended ?? '') && frame.can.book && <Button quiet icon={CalendarPlus} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/centre/patients/${p.id}/visit`)}>Book a visit</Button>}
            </section>
            {away && <p role="alert" className="mt-4 rounded-3xl bg-[#fff1cf] p-4"><b>No internet at the moment.</b> We try again by ourselves.</p>}
            <div className="mt-4"><Notice message={message} /></div>
            {room.told?.allergies && <p className="mb-4 flex items-center gap-3 rounded-3xl bg-[#fde7ea] p-4 text-lg"><ShieldAlert size={28} aria-hidden className="shrink-0 text-bad" /><span><b>Allergies, says the patient:</b> {room.told.allergies}</span></p>}
            {ending && (
                <Card area="money" title="Finish the visit" note="Both sides go out of the call." className="mb-4">
                    <div className="grid gap-4 lg:grid-cols-2">
                        <fieldset><legend className="mb-2 font-semibold">How does it end?</legend><div className="grid gap-2.5">{(Object.keys(ends) as EndsAs[]).map((k) => <Choice key={k} on={end.ended === k} title={ends[k].title} note={ends[k].note} onPick={() => { setEnd({ ...end, ended: k }); fixed('ended'); }} />)}</div>{errors.ended && <p role="alert" className="mt-1 font-semibold text-bad">{errors.ended}</p>}</fieldset>
                        <fieldset><legend className="mb-2 font-semibold">How do you know who this is?</legend><div className="grid gap-2.5">{(Object.keys(knows) as KnowsBy[]).map((k) => <Choice key={k} on={end.known === k} title={knows[k]} onPick={() => { setEnd({ ...end, known: k }); fixed('known'); }} />)}</div>{errors.known && <p role="alert" className="mt-1 font-semibold text-bad">{errors.known}</p>}
                            <label className="mt-3 flex min-h-11 items-center gap-3 font-normal"><input type="checkbox" checked={end.used === 'phone'} onChange={(e) => setEnd({ ...end, used: e.target.checked ? 'phone' : '' })} className="!size-5 shrink-0" />In the end we talked by phone</label></fieldset>
                    </div>
                    <div className="mt-4 flex flex-wrap gap-2.5 max-sm:*:w-full"><Button icon={CheckCheck} className="min-h-14" disabled={busy} onClick={() => void finish()}>Yes, finish</Button><Button quiet className="min-h-14" onClick={() => setEnding(false)}>Go on with the visit</Button></div>
                </Card>
            )}
            <div className="grid items-start gap-4 lg:grid-cols-[1.35fr_1fr]">
                <div className="grid min-w-0 gap-4">
                    {talks && room.want && <CallStage key={room.want} base={base} want={room.want} other={p.name} third={room.interpreter ? `${room.interpreter.name}, interpreter,` : undefined} phone={reach} startLabel={room.want === 'video' ? 'Start the video' : 'Start talking'} note={room.there ? `${name} can hear you after you tap.` : `${name} has closed the page. You can go in and wait.`} />}
                    <Card area="store" title="Chat and photos" note="Part of the file. Nobody can change it.">
                        <RoomChat base={base} lines={room.lines} mayWrite={room.mayWrite} other={name} error={errors.words ?? errors.picture} onSend={(b) => step('lines', b)} />
                    </Card>
                </div>
                <div className="grid min-w-0 gap-4">
                    {['waits', 'open'].includes(room.state) && <AskInterpreter now={room.interpreter ?? null} may={!!room.mayInterpret} step={step} busy={busy} errors={errors} fixed={fixed} />}
                    <Card title={p.name} note={`${p.age} years old, born ${day(p.birthDate)}`} action={p.unchecked ? <Pill area="day" icon={UserCheck}>New, look at the ID</Pill> : undefined}>
                        <ul className="grid gap-2.5">
                            {room.place && <li className="flex items-start gap-3"><MapPin aria-hidden className="mt-0.5 shrink-0" /><span className="break-words">Is now at <b>{room.place}</b></span></li>}
                            {reach && <li className="flex items-start gap-3"><Phone aria-hidden className="mt-0.5 shrink-0" /><a href={`tel:${reach}`} className="inline-flex min-h-11 items-center font-bold underline underline-offset-4">{reach}</a></li>}
                        </ul>
                        {room.told && <details className="mt-2 rounded-2xl bg-k-tint px-3.5 open:pb-3.5"><summary className="flex min-h-12 cursor-pointer items-center font-semibold">Written before the visit</summary><HealthLines health={room.told} /></details>}
                        <div className="mt-3 flex flex-wrap gap-2.5 max-sm:*:flex-auto"><Button quiet icon={NotebookPen} className="!min-h-11" onClick={() => window.open(`/centre/patients/${p.id}/story`, '_blank', 'noopener')}>Story in a new tab</Button><Button quiet icon={HeartPulse} className="!min-h-11" onClick={() => window.open(`/centre/patients/${p.id}/care`, '_blank', 'noopener')}>Vitals in a new tab</Button></div>
                    </Card>
                    {draft !== null && ['waits', 'open'].includes(room.state) && <NoteBeside patient={p.id} start={draft} />}
                    {frame.can.prescribe && ['open', 'over'].includes(room.state) && <ScriptBeside patient={p.id} />}
                </div>
            </div>
        </CentreShell>
    );
}
