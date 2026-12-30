import { newKey } from '@bwm/domain/bill';
import { callHead, clock, type NightCallView, type PracticeView } from '@bwm/domain/failures';
import { router, useForm } from '@inertiajs/react';
import { Check, PhoneCall } from 'lucide-react';
import { useEffect, useState } from 'react';
import { at } from './calls';
import { small, taken, WordsForm } from './special';
import { Button, Field } from './ui';

/** Runs in the browser, from the time that the server wrote down. The clock of this device can be wrong. */
export function useSeconds(p: Pick<PracticeView, 'start' | 'tick' | 'on'>): number {
    const start = new Date(p.start).getTime();
    const [now, setNow] = useState(() => new Date(p.tick).getTime());
    useEffect(() => { const server = new Date(p.tick).getTime(); const began = performance.now(); setNow(server); if (!p.on) return; const timer = setInterval(() => setNow(server + performance.now() - began), 1000); return () => clearInterval(timer); }, [p.on, p.tick]);
    return (now - start) / 1000;
}

/** Read aloud only in minutes. */
export const BigClock = ({ seconds, on }: { seconds: number; on: boolean }) => <p className="shrink-0"><span className="block text-mute">{on ? 'Since it began' : 'It took'}</span><span className="sr-only">{Math.floor(seconds / 60)} minutes</span><b aria-hidden data-testid="fail-clock" className="num block font-head text-5xl tabular-nums">{clock(seconds)}</b></p>;

/** Calls whoever is on call at the support. */
export function CallForm({ path, practice, onDone }: { path: string; practice?: boolean; onDone: () => void }) {
    const form = useForm({ phone: '', words: '', key: newKey() });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.post(path, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="Where do we call back?" unit="a phone that works now" htmlFor="call-phone" error={form.errors.phone}><input id="call-phone" type="tel" maxLength={30} value={form.data.phone} onChange={(e) => { form.setData('phone', e.target.value); form.clearErrors('phone'); }} /></Field>
            <Field label="What is gone, and since when?" unit="no names of patients" htmlFor="call-words" error={form.errors.words}><input id="call-words" maxLength={300} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            <div className="flex flex-wrap gap-2.5 sm:col-span-2"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={PhoneCall} disabled={form.processing}>{practice ? 'Call them, as a practice' : 'Call the support now'}</Button></div>
        </form>
    );
}

/** Who has it, and how long it took. */
export function CallState({ c }: { c: NightCallView }) {
    const [over, setOver] = useState(false);
    const h = callHead(c);
    return (
        <div data-area={h.area} data-testid="night-call" className="rounded-2xl border-2 border-k bg-k-tint p-4">
            <h3 className="text-xl break-words">{h.title}</h3>
            <p className="break-words">{h.text}</p>
            <p className="mt-1 break-words text-ink/80">{c.real ? '' : 'Practised. '}{c.by}, {at(c.at)}: {c.words}</p>
            {!c.ended && (over ? <WordsForm path={`/centre/failures/calls/${c.id}/over`} name="words" label="What was it, and what helped?" button="It is over" onDone={() => setOver(false)} /> : (
                <div className="mt-3 flex flex-wrap gap-2.5 max-sm:*:flex-auto">
                    {c.taken && c.back === null && <Button icon={PhoneCall} className={small} onClick={() => router.post(`/centre/failures/calls/${c.id}/back`, {}, { preserveScroll: true })}>They have called us</Button>}
                    <Button quiet={c.back === null} icon={Check} className={small} onClick={() => setOver(true)}>It is over</Button>
                </div>
            ))}
        </div>
    );
}
