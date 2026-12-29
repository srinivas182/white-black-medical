import { newKey } from '@bwm/domain/bill';
import { dueTime, giveSays, givingNeeds, needWords, nextSlot, openSlot, ruleSays, sinceWords, slotLook, whyNot, whyWords, type GiveKind, type GiveLine, type GiveRow, type GiveSheet, type GiveSlot, type RoundReady, type RoundRule, type WhyNot } from '@bwm/domain/medicine-round';
import { orderWords } from '@bwm/domain/stay-medicines';
import { router, useForm } from '@inertiajs/react';
import { Check, Eye, Undo2 } from 'lucide-react';
import { useState } from 'react';
import { at, Tick } from './calls';
import { batchWords } from './cupboards';
import { Chips, small, taken, WordsForm } from './special';
import { Button, Field, Pill } from './ui';

export const SlotPill = ({ s, now }: { s: GiveSlot; now: string }) => <Pill area={slotLook[s.state].area}>{dueTime(s.due, now)}{s.state === 'due' || s.state === 'late' || s.state === 'missed' ? `, ${sinceWords(s.minutes)}${s.state === 'due' ? '' : `, ${slotLook[s.state].words.toLowerCase()}`}` : s.state === 'soon' ? '' : `, ${slotLook[s.state].words.toLowerCase()}`}</Pill>;

/** The scans of this visit at the bed. */
export interface Scanned { band: string | null; box: string | null; /** What was in the hand. */ thing: { id: string; batch: string | null } | null }

const says: Record<GiveKind, string> = { given: 'Given', refused: 'Refused', not: 'Not given', later: 'Comes later' };

/** One medicine, one time, one answer. A person writes it, the page only asks what is missing. */
export function GiveForm({ s, l, scan, start = 'given', onDone }: { s: GiveSheet; l: GiveLine; scan: Scanned; start?: GiveKind; onDone: () => void }) {
    const times = l.slots.filter((x) => openSlot(x) || x.state === 'soon');
    const first = nextSlot(l.slots);
    const form = useForm<{ due: string; kind: GiveKind; why: WhyNot | ''; words: string; other: boolean; amount: string; after: boolean; at: string; reasons: Record<string, string>; stock: string; pieces: string; key: string }>({ due: first?.due ?? '', kind: l.closed ? 'not' : start, why: '', words: '', other: false, amount: '', after: false, at: '', reasons: {}, stock: '', pieces: '', key: newKey() });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const slot = times.find((t) => t.due === d.due) ?? null;
    const given = d.kind === 'given';
    const scanned = scan.band !== null && scan.box !== null;
    const needs = given ? givingNeeds(l, slot, { scans: s.scans, scanned, after: d.after }, s.rule) : d.after ? ['after' as const] : [];
    const waits = given && l.two && !d.after;
    const from = given && scan.thing ? s.cupboards.flatMap((c) => c.stock.filter((x) => x.item === scan.thing?.id && x.count > 0 && (scan.thing.batch === null || x.batch === scan.thing.batch)).map((x) => ({ c, x }))) : [];
    const box = from.find((f) => `${f.c.id}/${f.x.id}` === d.stock);
    const set = <K extends keyof typeof d>(k: K, v: (typeof d)[K]) => { form.setData((x) => ({ ...x, [k]: v })); form.clearErrors(); };
    const send = () => { form.transform((x) => ({ key: x.key, medicine: l.id, due: l.need ? null : x.due, kind: x.kind, why: x.kind === 'not' ? x.why || null : null, words: x.words || null, amount: given && x.other ? x.amount || null : null, at: x.after ? x.at || null : null, reasons: Object.fromEntries(needs.map((n) => [n, x.reasons[n] ?? ''])), band: scan.band, box: scan.box, cupboard: box?.c.id ?? null, stock: box?.x.id ?? null, pieces: box ? x.pieces : null }) as never); form.post(`/centre/stays/${s.id}/give`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) { onDone(); window.scrollTo(0, 0); } } }); };
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); send(); }}>
            <div className="rounded-2xl bg-k-tint p-4"><h3 className="text-2xl break-words">{l.name} {l.strength}</h3><p className="mt-1 text-xl break-words"><b>{l.amount}</b>{l.spelled && ` (${l.spelled})`}</p><p className="break-words">{orderWords(l)}</p>{l.words && <p className="mt-1 font-semibold break-words">{l.words}</p>}</div>
            {!l.need && times.length > 1 && <Chips label="Which time?" options={times.map((t) => [t.due, `${dueTime(t.due, s.at)}${openSlot(t) ? '' : ', to come'}`])} value={d.due} onPick={(v) => set('due', v)} />}
            <Chips label="What happened?" options={(l.closed ? ['not', 'refused', 'later'] as GiveKind[] : ['given', 'refused', 'not', 'later'] as GiveKind[]).filter((k) => !(l.need && k === 'later')).map((k) => [k, says[k]])} value={d.kind} onPick={(v) => set('kind', v)} />
            {d.kind === 'not' && <Chips label="Why?" options={Object.entries(whyNot) as [WhyNot, string][]} value={d.why} onPick={(v) => set('why', v)} error={errors.why} />}
            {!given && <Field label={d.kind === 'later' ? 'Why later?' : 'More words'} unit={d.kind === 'later' || (d.kind === 'not' && d.why !== '' && whyWords(d.why)) ? undefined : 'can stay empty'} htmlFor="give-words" error={errors.words}><input id="give-words" maxLength={300} autoComplete="off" value={d.words} onChange={(e) => set('words', e.target.value)} /></Field>}
            {needs.filter((n) => n !== 'after').map((n) => <div key={n} className={`grid gap-2 rounded-2xl p-3.5 ${n === 'allergy' || n === 'mouth' ? 'border-2 border-bad bg-[#fff5f6]' : 'bg-[#fff1cf]'}`}><p className="font-semibold">{needWords[n].title}</p><Field label={needWords[n].ask} htmlFor={`need-${n}`} error={errors[`reasons.${n}`]}><input id={`need-${n}`} maxLength={300} autoComplete="off" value={d.reasons[n] ?? ''} onChange={(e) => set('reasons', { ...d.reasons, [n]: e.target.value })} /></Field></div>)}
            {from.length > 0 && <div className="grid gap-3"><Chips label="Count it out of a cupboard too?" options={[['', 'No'], ...from.map(({ c, x }) => [`${c.id}/${x.id}`, `${c.name}, ${batchWords(x)}`] as [string, string])]} value={d.stock} onPick={(v) => set('stock', v)} />{box && <div className="max-w-60"><Field label="How many do you take out?" unit={box.x.unit} htmlFor="give-pieces" error={errors.pieces ?? errors.stock}><input id="give-pieces" inputMode="numeric" maxLength={4} autoComplete="off" value={d.pieces} onChange={(e) => set('pieces', e.target.value.replace(/\D/g, ''))} /></Field></div>}</div>}
            <details open={d.other || d.after || undefined}><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">Another amount, or written down later</summary><div className="grid gap-3 pt-1">
                {given && <Tick on={d.other} onFlip={() => set('other', !d.other)}>The amount was not as signed</Tick>}{given && d.other && <Field label="What was given?" htmlFor="give-amount" error={errors.amount}><input id="give-amount" maxLength={100} autoComplete="off" value={d.amount} onChange={(e) => set('amount', e.target.value)} /></Field>}
                <Tick on={d.after} onFlip={() => set('after', !d.after)}>It happened before now</Tick>{d.after && <div className="grid gap-3 sm:grid-cols-2"><Field label="When?" htmlFor="give-at" error={errors.at}><input id="give-at" type="datetime-local" max={s.at.replace(' ', 'T')} value={d.at} onChange={(e) => set('at', e.target.value)} /></Field><Field label={needWords.after.ask} htmlFor="need-after" error={errors['reasons.after']}><input id="need-after" maxLength={300} autoComplete="off" value={d.reasons.after ?? ''} onChange={(e) => set('reasons', { ...d.reasons, after: e.target.value })} /></Field></div>}
            </div></details>
            {waits && <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>Your hospital wants a second person here.</b> Prepare it, and do not give it yet.</p>}
            <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={Check} className="min-h-14" disabled={form.processing}>{waits ? 'It is prepared' : given ? 'It was given' : 'Write it down'}</Button><Button quiet onClick={onDone}>Back</Button></div>
        </form>
    );
}

/** Prepared, and not given yet. */
export function ReadyCard({ g, stay, title, text, to }: { g: Pick<RoundReady, 'id' | 'by' | 'mine' | 'at' | 'second'>; stay: string; title: string; text: string; /** Where to go afterwards. */ to?: 'round' }) {
    const [does, setDoes] = useState<'' | 'alone' | 'undo'>('');
    const path = `/centre/stays/${stay}/give/${g.id}`;
    const post = (step: string) => router.post(`${path}/${step}`, { to }, { preserveScroll: true });
    return (
        <li className="grid gap-2.5 rounded-2xl border-2 border-k p-3.5">
            <h3 className="text-xl break-words">{title}</h3><p className="break-words">{text}</p><p className="text-mute">Prepared by {g.by}, {at(g.at)}</p>
            {g.second ? <p className="font-semibold">{g.second} has looked at it. {g.mine ? 'You can give it.' : `${g.by} gives it.`}</p> : g.mine ? <p className="font-semibold">Wait. A second person has to look first.</p> : <p>Look yourself at the patient, the medicine, the amount and the time. Then tap.</p>}
            {does === 'alone' ? <WordsForm path={`${path}/done`} name="alone" label="Why could nobody look?" button="It was given" more={to && { to }} onDone={() => setDoes('')} /> : does === 'undo' ? <WordsForm path={`${path}/undo`} name="words" label="Why is it not given?" button="Take it back" more={to && { to }} onDone={() => setDoes('')} />
                : <div className="flex flex-wrap gap-2.5 max-sm:*:w-full">
                    {!g.mine && !g.second && <Button icon={Eye} aria-label={`I have looked at it: ${title}`} onClick={() => post('second')}>I have looked at it</Button>}
                    {g.mine && g.second && <Button icon={Check} aria-label={`It was given: ${title}`} onClick={() => post('done')}>It was given</Button>}
                    {g.mine && !g.second && <Button quiet className={small} onClick={() => setDoes('alone')}>Nobody can come</Button>}
                    {g.mine && <Button quiet icon={Undo2} className={small} onClick={() => setDoes('undo')}>Not given after all</Button>}
                </div>}
        </li>
    );
}

const more: Record<string, string> = { allergy: 'Allergy', mouth: 'Nothing by mouth', early: 'Earlier than signed', after: 'Written down later', scan: 'Without both scans', alone: 'Without the second person' };

/** What stands written. Nobody can wipe it out. */
export function GivenRow({ g, stay, may }: { g: GiveRow; stay: string; may: boolean }) {
    const [undo, setUndo] = useState(false);
    return (
        <li className={`rounded-2xl border-2 border-line p-3 ${g.undone ? 'text-mute' : ''}`}>
            <div className="flex items-start justify-between gap-3"><p className={`min-w-0 break-words ${g.undone ? 'line-through' : ''}`}><b>{g.title}</b></p><b className="num shrink-0 text-lg">{g.at.slice(11)}</b></div>
            <p className={`break-words ${g.kind === 'given' ? '' : 'font-semibold'}`}>{giveSays(g)}</p>
            <p className="text-mute">{g.by}{g.second && ` and ${g.second}`}{g.due && `. For ${dueTime(g.due.replace(' ', 'T'), g.at)}`}{g.batch && `. Batch ${g.batch}`}{g.taken && '. Taken from a cupboard'}</p>
            {Object.entries(g.reasons).map(([k, v]) => <p key={k} className="break-words"><b>{more[k]}:</b> {v}</p>)}
            {g.undone ? <p className="break-words"><b>Taken back.</b> {g.undone.by}: {g.undone.words}</p> : may && !undo && <Button quiet icon={Undo2} className={`${small} mt-1.5`} aria-label={`Take back: ${g.title}, ${g.at.slice(11)}`} onClick={() => setUndo(true)}>Take back</Button>}
            {undo && !g.undone && <WordsForm path={`/centre/stays/${stay}/give/${g.id}/undo`} name="words" label="Why was it wrong?" button="Take it back" onDone={() => setUndo(false)} />}
        </li>
    );
}

export const RuleLines = ({ r }: { r: RoundRule }) => <ul className="grid list-disc gap-1 pl-5">{ruleSays(r).map((x) => <li key={x} className="break-words">{x}</li>)}</ul>;
