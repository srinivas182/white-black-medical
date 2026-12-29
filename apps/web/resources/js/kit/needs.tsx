import { bellFirst, needTitles, type NeedLine, type QuestionLine } from '@bwm/domain/hospital-day';
import { minutesWords } from '@bwm/domain/ward-nurse';
import { router, useForm } from '@inertiajs/react';
import { Check, Footprints, MessageSquareReply, UsersRound } from 'lucide-react';
import { useState } from 'react';
import { at } from './calls';
import { small, taken } from './special';
import { Button, Field, Pill } from './ui';

/** Something that a patient needs. The answer goes back to the phone of the patient. */
export function NeedCard({ n, stay, name, place, eats = true }: { /** False: nothing by mouth. */ eats?: boolean; n: NeedLine; stay: string; /** Left out on the page of this person. */ name?: string; place?: string | null }) {
    const [busy, setBusy] = useState(false);
    const first = bellFirst(n.kind);
    const title = needTitles[n.kind].title;
    const step = (s: 'coming' | 'done') => { setBusy(true); router.post(`/centre/stays/${stay}/day/needs/${n.id}/${s}`, name ? {} : { to: 'stay' }, { preserveScroll: true, onFinish: () => setBusy(false) }); };
    return (
        <li className={`grid content-start gap-3 rounded-2xl border-2 p-3.5 ${first && !n.coming ? 'border-bad bg-[#fff5f6]' : 'border-line'}`}>
            <div className="flex flex-wrap items-start justify-between gap-2"><span className="min-w-0"><b className="font-head text-xl break-words">{title}</b>{name && <span className="block break-words">{name}{place && `, ${place}`}</span>}{n.words && <span className="block break-words">“{n.words}”</span>}<span className="block text-mute">{n.minutes < 1 ? 'Just now' : `${minutesWords(n.minutes)} ago`}{n.by && name && !name.startsWith(n.by) ? `, asked by ${n.by}` : ''}</span></span>{n.coming && <Pill area="support">{n.coming.by} comes</Pill>}</div>
            {!eats && n.kind === 'water' && <p className="rounded-xl bg-[#fde7ea] px-3 py-2 font-semibold text-bad">Nothing by mouth now. Bring nothing to drink.</p>}
            <div className="flex flex-wrap gap-2.5">{!n.coming && <Button icon={Footprints} className="min-h-12 max-sm:flex-1" disabled={busy} aria-label={`I come: ${title}${name ? `, ${name}` : ''}`} onClick={() => step('coming')}>I come</Button>}<Button quiet={!n.coming} icon={Check} className="min-h-12 max-sm:flex-1" disabled={busy} aria-label={`Done: ${title}${name ? `, ${name}` : ''}`} onClick={() => step('done')}>Done</Button></div>
        </li>
    );
}

/** A question for the round. A doctor answers in few words, or says that it was talked about. */
export function QuestionCard({ q, stay, doctor, to }: { q: QuestionLine; stay: string; doctor: boolean; /** Where the page goes on. */ to: 'round' | 'stay' }) {
    const [writes, setWrites] = useState(false);
    const form = useForm({ words: '' });
    const path = `/centre/stays/${stay}/day/questions/${q.id}`;
    return (
        <li className="grid gap-2.5 rounded-2xl border-[1.5px] border-line p-3.5">
            <p><b className="font-head text-lg break-words">{q.words}</b><span className="block text-mute">{q.by}, {at(q.at)}</span></p>
            {q.answer ? <p className="rounded-2xl bg-k-tint p-3 break-words">{q.answer.words ?? 'Talked about at the bed'}<span className="block text-mute">{q.answer.by}, {at(q.answer.at)}</span></p> : !doctor ? <p className="text-mute">Waits for a doctor</p>
                : writes ? <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, to })); form.post(path, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) setWrites(false); } }); }}>
                    <Field label="Your answer" unit="the patient reads it on the phone. No bad news here" htmlFor={`answer-${q.id}`} error={form.errors.words}><textarea id={`answer-${q.id}`} rows={2} maxLength={400} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
                    <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setWrites(false)}>Back</Button><Button type="submit" disabled={form.processing}>Send the answer</Button></div></form>
                : <div className="flex flex-wrap gap-2.5"><Button icon={UsersRound} className={small} aria-label={`We talked about it: ${q.words}`} onClick={() => router.post(path, { talked: true, to }, { preserveScroll: true })}>We talked about it</Button><Button quiet icon={MessageSquareReply} className={small} aria-label={`Answer: ${q.words}`} onClick={() => setWrites(true)}>Write an answer</Button></div>}
        </li>
    );
}
