import { barWidths, keeps, plainSample, refusals, sampleArea, sampleSays, tubes, type SampleRow, type Tube } from '@bwm/domain/lab';
import { useForm } from '@inertiajs/react';
import { Check, CircleAlert, FlaskConical, ScanLine } from 'lucide-react';
import { useState } from 'react';
import { day } from './money';
import { Chips, taken, wrong } from './special';
import { Button, Field, Pill } from './ui';

export const when = (at: string) => `${day(at.slice(0, 10))}, ${at.slice(11)}`;

/** The colour of the cap, always with its name beside it. */
const caps: Record<Tube, string> = { red: '#c62839', gold: '#d9a514', blue: '#7cc3ec', green: '#2f9e57', purple: '#8a4fbf', grey: '#8b93a3', pink: '#ef8fb5', black: '#22252e', urine: '#f2d24b', stool: '#8a5a33', swab: '#ffffff', other: '#ffffff' };
export const Cap = ({ tube }: { tube: Tube }) => <svg viewBox="0 0 20 34" className="h-9 w-5 shrink-0" aria-hidden><rect x="4" y="9" width="12" height="23" rx="6" fill="#fff" stroke="#5b6275" strokeWidth="1.6" /><rect x="2" y="1.5" width="16" height="9" rx="2.5" fill={caps[tube]} stroke="#5b6275" strokeWidth="1.6" /></svg>;
export const TubeWords = ({ s }: { s: Pick<SampleRow, 'tube' | 'tests'> }) => <span className="flex min-w-0 items-center gap-3"><Cap tube={s.tube} /><span className="min-w-0"><b className="block font-head text-lg break-words">{tubes[s.tube]}</b><span className="block break-words">{s.tests.join(', ')}</span></span></span>;
export const StatePill = ({ s }: { s: Pick<SampleRow, 'state' | 'late'> }) => <Pill area={sampleArea(s)} icon={s.late || s.state === 'refused' || s.state === 'lost' ? CircleAlert : undefined}>{sampleSays(s)}</Pill>;
export const keepWords = (s: Pick<SampleRow, 'keep' | 'due'>) => `${keeps[s.keep]}${s.due ? `, at the laboratory before ${when(s.due)}` : ''}`;

/** Bars that every scanner of a laboratory reads: Code 128. */
export function Bars({ code, className = 'h-14 w-full' }: { code: string; className?: string }) {
    const widths = barWidths(code);
    if (!widths) return null;
    const total = widths.reduce((a, b) => a + b, 0);
    let x = 0;
    return (
        <svg viewBox={`-10 0 ${total + 20} 40`} preserveAspectRatio="none" shapeRendering="crispEdges" className={className} role="img" aria-label={`Bars of ${code}`}>
            {widths.map((w, i) => { const at = x; x += w; return i % 2 ? null : <rect key={i} x={at} width={w} height="40" fill="#000" />; })}
        </svg>
    );
}

/** A scanner types the code and presses enter. A person types the last four signs. */
export function ScanTube({ path, label, hint, button, sticker, id, onDone }: { path: string; label: string; hint?: string; button: string; sticker?: boolean; id: string; onDone?: () => void }) {
    const form = useForm({ code: '' });
    return (
        <form noValidate className="grid gap-2.5 sm:grid-cols-[1fr_auto] sm:items-end" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ code: plainSample(d.code), ...(sticker === undefined ? {} : { sticker }) })); form.post(path, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) { form.reset(); onDone?.(); } }, onError: () => form.reset('code') }); }}>
            <Field label={label} unit={hint} htmlFor={id} error={form.errors.code}><input id={id} autoComplete="off" autoCapitalize="characters" spellCheck={false} maxLength={40} className="font-head !text-xl !font-bold uppercase" value={form.data.code} onChange={(e) => { form.setData('code', e.target.value); form.clearErrors(); }} /></Field>
            <Button type="submit" icon={ScanLine} className="min-h-14" disabled={form.processing}>{button}</Button>
        </form>
    );
}

/** Received, refused or not found. For the own laboratory, for one that called, and for the page of an outside one. */
export function AnswerTube({ path, more, askWho, about, onDone, may = ['here', 'refused', 'lost'], lost = 'Not found' }: { path: string; more?: Record<string, string>; /** Ask who at the laboratory said it. */ askWho?: boolean; about: string; onDone?: () => void; may?: ('here' | 'refused' | 'lost')[]; lost?: string }) {
    const [to, setTo] = useState<'here' | 'refused' | 'lost' | ''>('');
    const form = useForm({ refusal: '', words: '' });
    const errors = form.errors as Record<string, string | undefined>;
    const send = (said: 'here' | 'refused' | 'lost') => { form.transform((d) => ({ ...d, ...more, to: said })); form.post(path, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) { setTo(''); form.reset(); onDone?.(); } } }); };
    const pick = (said: 'here' | 'refused' | 'lost') => { if (said === 'here' && !askWho) send(said); else { setTo(said); form.clearErrors(); } };
    const names = { here: 'Received', refused: 'Refuse', lost };
    if (!to) return <div>{wrong(errors.who)}<div className="flex flex-wrap gap-2.5">{may.map((m) => <Button key={m} quiet={m !== 'here'} icon={m === 'here' ? Check : undefined} className="!min-h-11 !px-3.5 !text-base" aria-label={`${names[m]}: ${about}`} disabled={form.processing} onClick={() => pick(m)}>{names[m]}</Button>)}</div></div>;
    return (
        <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); send(to); }}>
            {to === 'refused' && <Chips label="Why?" options={Object.entries(refusals) as [string, string][]} value={form.data.refusal} onPick={(k) => { form.setData('refusal', k); form.clearErrors('refusal'); }} error={errors.refusal} />}
            <Field label={askWho ? 'Who at the laboratory told you?' : 'More about it'} unit={askWho ? undefined : 'if it helps'} htmlFor={`words-${about}`} error={errors.words}><input id={`words-${about}`} maxLength={200} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            {wrong(errors.who)}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setTo('')}>Back</Button><Button type="submit" disabled={form.processing}>{to === 'here' ? 'It is received' : to === 'refused' ? 'Refuse it' : `It is ${lost.toLowerCase()}`}</Button></div>
        </form>
    );
}

export const NothingYet = ({ children }: { children: string }) => <p className="flex items-center gap-3 rounded-2xl bg-k-tint p-4"><FlaskConical aria-hidden className="shrink-0 text-k" />{children}</p>;
