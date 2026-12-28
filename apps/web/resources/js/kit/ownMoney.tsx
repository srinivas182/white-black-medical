import { land } from '@bwm/domain/place';
import { newKey } from '@bwm/domain/bill';
import { costWords, moneySteps, moneyStates, type BillLine, type Cost, type MoneyState, type OwnSide, type OwnWhy } from '@bwm/domain/patient-money';
import { say, t } from '@bwm/domain/words';
import { router, useForm } from '@inertiajs/react';
import { CircleCheck, Clock, HandCoins, Hourglass, Info, MessageCircleQuestion, Send, Undo2, type LucideIcon } from 'lucide-react';
import { useRef, useState } from 'react';
import { when } from './imaging';
import { day, money } from './money';
import { Chips, small, taken, wrong } from './special';
import { Button, Card, Field, Pill, Steps } from './ui';

const icons: Partial<Record<MoneyState, LucideIcon>> = { paid: CircleCheck, done: CircleCheck, own: HandCoins, pay: HandCoins, self: HandCoins, with: Hourglass, way: Hourglass, prepare: Hourglass };
export const MoneyPill = ({ state }: { state: MoneyState }) => <Pill area={moneyStates[state].area} icon={icons[state] ?? Clock}>{say(moneyStates[state].title)}</Pill>;

/** The likely cost, always with the words that it is not promised. */
export function LikelyCost({ cost, className = '' }: { cost: Cost | null; className?: string }) {
    const w = cost && costWords(cost, money, day);
    return (
        <section aria-label={t`What it costs`} data-area="money" className={`rounded-3xl bg-k-tint p-5 ${className}`}>
            <p className="font-semibold">{t`What you pay, most likely`}</p>
            <p className="font-head text-3xl font-bold break-words">{w ? w.amount : t`Ask the centre`}</p>
            <p className="mt-1">{w ? w.why : t`It has not written down a price yet.`}</p>
            <p className="mt-2 flex items-start gap-2"><Info size={20} aria-hidden className="mt-0.5 shrink-0" /><span><b>{t`Likely, not promised.`}</b> {t`This is only the visit. Tests, medicines and treatment cost extra.`}{cost?.payer === 'medical_aid' && ` ${t`Your medical aid decides after the visit.`}`}</span></p>
        </section>
    );
}

/** Where a claim is, in four steps. */
export const ClaimSteps = ({ state }: { state: MoneyState }) => <Steps names={moneySteps.map(say)} current={moneyStates[state].step} />;

export const BillTalk = ({ lines }: { lines: BillLine[] }) => <ol className="grid gap-2.5" aria-label={t`Questions and answers`}>{lines.map((l) => <li key={l.id} className={`max-w-[92%] rounded-2xl p-3.5 ${l.mine ? 'justify-self-end bg-k-tint' : 'justify-self-start border-[1.5px] border-line'}`}><p className="break-words whitespace-pre-line">{l.words}</p><p className="text-mute">{l.name}, {when(l.at)}</p></li>)}</ol>;

/** Words with a button. The same tap sent twice is one line. */
export function Write({ path, label, button, onDone }: { path: string; label: string; button: string; onDone?: () => void }) {
    const form = useForm({ words: '' });
    const key = useRef('');
    const send = () => { key.current ||= newKey(); form.transform((d) => ({ ...d, key: key.current })); form.post(path, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) { key.current = ''; form.reset(); onDone?.(); } } }); };
    return (
        <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); send(); }}>
            <Field label={label} htmlFor="talk" error={form.errors.words}><textarea id="talk" rows={3} maxLength={500} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field>
            <Button type="submit" icon={Send} className="sm:justify-self-start" disabled={form.processing}>{button}</Button>
        </form>
    );
}

const plain = (cents: number) => `${Math.floor(cents / 100)}${cents % 100 ? `,${String(cents % 100).padStart(2, '0')}` : ''}`;

/** On the page of one bill, for the desk: what the patient pays, and questions. */
export function OwnPartCard({ id, open, s, may }: { id: string; open: number; s: OwnSide; may: boolean }) {
    const [edit, setEdit] = useState(false);
    const [busy, setBusy] = useState(false);
    const form = useForm({ amount: plain(open), why: '' as OwnWhy | '', words: '', looked: false as boolean, send: true as boolean });
    const e = form.errors as Record<string, string | undefined>;
    const box = '!size-6 !min-h-0 shrink-0';
    const last = s.talk.at(-1);
    const writing = edit || (s.state === 'rest' && !s.part);
    return (
        <>
            {s.byAid && open > 0 && <Card area={s.due > 0 ? 'store' : 'centres'} title="What the patient pays" note="The patient reads this in the account">
                <div className="flex flex-wrap items-center gap-2.5"><MoneyPill state={s.state} />{s.aid > 0 && <span className="text-mute">The medical aid paid {money(s.aid)}</span>}</div>
                {s.part ? <><p className="mt-3 font-head text-2xl font-bold">{s.due > 0 ? `${money(s.due)} to pay` : 'Paid'}{s.due > 0 && s.due < s.part.amount && ` of ${money(s.part.amount)}`}</p><p className="break-words">{s.part.why}.{s.part.words && ` ${s.part.words}`}</p><p className="text-mute">{s.part.by}, {day(s.part.on)}</p></> : <p className="mt-3">Nobody asks the patient for money now. When you know what the medical aid leaves open, write it down here.</p>}
                {may && !writing && <div className="mt-3 flex flex-wrap gap-2.5"><Button quiet={!!s.part} icon={HandCoins} onClick={() => setEdit(true)}>{s.part ? 'Change it' : 'The patient pays a part'}</Button>{s.part && <Button quiet icon={Undo2} disabled={busy} onClick={() => router.post(`/centre/bills/${id}/own/back`, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>Take it back</Button>}</div>}
                {may && writing && <form noValidate className="mt-4 grid gap-4" onSubmit={(x) => { x.preventDefault(); form.post(`/centre/bills/${id}/own`, { preserveScroll: true, onSuccess: (p) => { if (Object.keys(p.props.errors ?? {}).length === 0) setEdit(false); } }); }}>
                    <Field label="How much does the patient pay of this bill?" unit={`${land().moneyName}, with what is paid already`} htmlFor="own-amount" error={e.amount}><input id="own-amount" inputMode="decimal" autoComplete="off" className="num !text-2xl" value={form.data.amount} onChange={(x) => { form.setData('amount', x.target.value); form.clearErrors('amount'); }} /></Field>
                    <Chips label="Why?" options={Object.entries(s.why) as [OwnWhy, string][]} value={form.data.why} onPick={(k) => { form.setData('why', k); form.clearErrors('why'); }} error={e.why} />
                    <Field label="Something to add for the patient?" unit="if you like, nothing about the illness" htmlFor="own-words" error={e.words}><input id="own-words" maxLength={300} autoComplete="off" value={form.data.words} onChange={(x) => form.setData('words', x.target.value)} /></Field>
                    <div className="rounded-2xl bg-[#fff1cf] p-3.5"><p><b>May the patient owe nothing?</b> For an emergency and for some illnesses on a list of the law, the medical aid has to pay in full. Ask the medical aid before you ask the patient.</p><label className="mt-2 flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.looked} onChange={(x) => { form.setData('looked', x.target.checked); form.clearErrors(); }} className={box} />I have thought of this, and the patient pays</label>{wrong(e.looked)}</div>
                    <label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.send} onChange={(x) => form.setData('send', x.target.checked)} className={box} /><span>Send a message<span className="block font-normal text-mute">The amount and a link to pay, never what was done</span></span></label>
                    <div className="flex flex-wrap gap-2.5">{edit && <Button quiet onClick={() => setEdit(false)}>Back</Button>}<Button type="submit" className="min-h-14 max-sm:w-full" disabled={form.processing}>Write it down</Button></div>
                </form>}
            </Card>}
            {last && <Card area="support" title="Questions about this bill" note={last.mine ? 'Answered' : 'The patient waits for an answer'}><BillTalk lines={s.talk} />{may && <div className="mt-4"><Write path={`/centre/bills/${id}/answer`} label="Your answer" button="Send my answer" /></div>}</Card>}
        </>
    );
}

/** Asks in the account. Money questions go to the desk, not to the doctor. */
export function AskDesk({ path, lines, phone }: { path: string; lines: BillLine[]; phone: string | null }) {
    const [open, setOpen] = useState(false);
    return (
        <Card area="support" title={t`Something is not clear?`} note={t`The desk answers questions about money.`}>
            {lines.length > 0 && <div className="mb-4"><BillTalk lines={lines} /></div>}
            {open ? <Write path={`${path}/ask`} label={t`Your question`} button={t`Send my question`} onDone={() => setOpen(false)} /> : <Button quiet icon={MessageCircleQuestion} className="min-h-14 max-sm:w-full" onClick={() => setOpen(true)}>{t`Ask about this bill`}</Button>}
            {phone && <p className="mt-3">{t`Or call:`} <a href={`tel:${phone.replace(/\s/g, '')}`} className={`inline-flex min-h-11 items-center font-semibold underline underline-offset-4 ${small}`}>{phone}</a></p>}
        </Card>
    );
}
