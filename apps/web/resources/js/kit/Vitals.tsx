import { newKey } from '@bwm/domain/bill';
import { awakeWords, measures, numberText, shownValues, type Awake, type MeasureKey, type Points, type Values, type VitalSet } from '@bwm/domain/vitals';
import { useForm } from '@inertiajs/react';
import { Check, TriangleAlert } from 'lucide-react';
import type { KeyboardEvent } from 'react';
import { Button, Card, Field } from './ui';

export interface LevelsNow { on: boolean; test: boolean; words: Record<string, string>; fromAge: number; source: string }

/** A sign has a picture and words, never only a colour. */
export function Sign({ points, words }: { points: number; words: LevelsNow['words'] }) {
    if (points < 1) return null;
    return <span className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[0.95rem] font-semibold ${points >= 3 ? 'bg-[#fde7ea] text-bad' : 'bg-[#fff1cf] text-ink'}`}><TriangleAlert size={16} aria-hidden className="shrink-0" />{words[points]}</span>;
}

export function ValueLines({ values, points, words, crossed }: { values: Values; points: Points; words: LevelsNow['words']; crossed?: boolean }) {
    return (
        <dl className={`grid gap-x-6 gap-y-2 sm:grid-cols-2 ${crossed ? 'line-through' : ''}`}>
            {shownValues(values, points).map((v) => <div key={v.key} className="flex items-start justify-between gap-3 border-b border-line pb-1.5"><dt className="text-mute">{v.title}</dt><dd className="flex flex-col items-end gap-1 text-right"><b className="tabular-nums">{v.text}</b><Sign points={v.points} words={words} /></dd></div>)}
        </dl>
    );
}

const chip = (on: boolean) => `inline-flex min-h-12 items-center rounded-full border-2 px-4 font-semibold ${on ? 'border-k bg-k text-white' : 'border-line hover:border-k-light'}`;
type Typed = Record<MeasureKey, string> & { key: string; awake: Awake | ''; air: 'room' | 'extra' | ''; pregnant: 'yes' | 'no' | ''; note: string; time: string; why: string; taken_out: boolean; sure: boolean };

/** Enter goes to the next field, and never signs a measurement that is only half written. */
function onward(e: KeyboardEvent<HTMLFormElement>): void {
    if (e.key !== 'Enter' || !(e.target instanceof HTMLInputElement)) return;
    e.preventDefault();
    const all = [...e.currentTarget.querySelectorAll<HTMLElement>('input, button')];
    all[all.indexOf(e.target) + 1]?.focus();
}

/** Fill in only what was measured. With `old` it corrects that line. */
export function VitalsForm({ patient, old, asksPregnancy, levels, onDone, ward }: { patient: { id: string; name: string }; old?: VitalSet; asksPregnancy: boolean; levels: LevelsNow; onDone: () => void; /** On a ward: where it goes, and what the score of the hospital needs. */ ward?: { path: string; needs: string; /** Birth date and bed, so nobody writes at the wrong person. */ who: string } }) {
    const start = Object.fromEntries(measures.map((m) => [m.key, old?.values[m.key] === undefined ? '' : numberText(old.values[m.key]!)])) as Record<MeasureKey, string>;
    const form = useForm<Typed>({ ...start, key: newKey(), awake: old?.values.awake ?? '', air: old?.values.air ?? '', pregnant: old?.values.pregnant ?? '', note: old?.note ?? '', time: '', why: '', taken_out: false, sure: false });
    const { data } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const set = (change: Partial<Typed>) => { form.setData((d) => ({ ...d, sure: false, ...change })); form.clearErrors(...(Object.keys(change) as (keyof Typed)[])); };
    const send = (takenOut: boolean) => {
        form.transform((d) => ({ ...d, taken_out: takenOut }));
        form.post(`${ward?.path ?? `/centre/patients/${patient.id}/vitals`}${old ? `/${old.id}/correct` : ''}`, {
            preserveState: true, preserveScroll: true, onSuccess: () => { onDone(); window.scrollTo(0, 0); },
            // The server asked "is this right?". The next tap on Save is the yes.
            onError: (e) => { if ('sure' in e) form.setData('sure', true); },
        });
    };
    return (
        <Card title={old ? 'Correct a measurement' : `Measure ${patient.name}`} note={old ? 'The old line stays, crossed out.' : 'Fill in only what you measured. The patient can see the values, not your note.'} className="mt-4 lg:p-7">
            <form noValidate className="grid gap-5" onKeyDown={onward} onSubmit={(e) => { e.preventDefault(); send(false); }}>
                {ward && <p className="text-lg"><b>{ward.who}.</b> Is it this person? Ask for the name.</p>}
                {ward?.needs && <p className="rounded-2xl bg-[#e8ecff] p-3.5"><b>For the score measure:</b> {ward.needs}. Something missing? Then there is no score, and the task stays open.</p>}
                <div className="grid grid-cols-2 gap-x-3 gap-y-4 md:grid-cols-4 lg:grid-cols-5">
                    {measures.map((m) => <Field key={m.key} label={m.title} unit={m.unit} htmlFor={m.key} error={errors[m.key]}><input id={m.key} inputMode={m.decimals ? 'decimal' : 'numeric'} enterKeyHint="next" autoComplete="off" maxLength={6} className="num !text-2xl" value={data[m.key]} onChange={(e) => set({ [m.key]: e.target.value } as Partial<Typed>)} /></Field>)}
                </div>
                {errors.values && <p role="alert" className="font-semibold text-bad">{errors.values}</p>}
                <fieldset><legend className="mb-2 font-semibold">Awake?</legend><div className="flex flex-wrap gap-2">{(Object.keys(awakeWords) as Awake[]).map((a) => <button key={a} type="button" aria-pressed={data.awake === a} onClick={() => set({ awake: data.awake === a ? '' : a })} className={chip(data.awake === a)}>{awakeWords[a]}</button>)}</div></fieldset>
                {ward && <fieldset><legend className="mb-2 font-semibold">Air or oxygen?</legend><div className="flex flex-wrap gap-2">{(['room', 'extra'] as const).map((a) => <button key={a} type="button" aria-pressed={data.air === a} onClick={() => set({ air: data.air === a ? '' : a })} className={chip(data.air === a)}>{a === 'room' ? 'Air of the room' : 'Extra oxygen'}</button>)}</div></fieldset>}
                {asksPregnancy && <fieldset><legend className="mb-2 font-semibold">Pregnant?{(levels.on || ward) && <span className="block font-normal text-mute">{ward ? 'Without an answer there is no score.' : 'Without an answer, or with a yes, no warning signs are shown.'}</span>}</legend><div className="flex flex-wrap gap-2">{(['no', 'yes'] as const).map((a) => <button key={a} type="button" aria-pressed={data.pregnant === a} onClick={() => set({ pregnant: data.pregnant === a ? '' : a })} className={chip(data.pregnant === a)}>{a === 'yes' ? 'Yes' : 'No'}</button>)}</div></fieldset>}
                <div className="grid gap-4 md:grid-cols-[1fr_12rem]">
                    <Field label="Note" htmlFor="note" error={errors.note}><input id="note" autoComplete="off" maxLength={500} value={data.note} onChange={(e) => set({ note: e.target.value })} placeholder="For example: after sitting for 5 minutes" /></Field>
                    {!old && <Field label="Measured earlier?" unit="time" htmlFor="time" error={errors.time}><input id="time" type="time" value={data.time} onChange={(e) => set({ time: e.target.value })} /></Field>}
                </div>
                {old && <Field label="What was wrong?" htmlFor="why" error={errors.why}><input id="why" autoComplete="off" maxLength={200} value={data.why} onChange={(e) => set({ why: e.target.value })} placeholder="For example: wrong key" /></Field>}
                <div className="flex flex-wrap gap-2.5"><Button type="submit" icon={Check} className="min-h-14 max-sm:w-full" disabled={form.processing}>{data.sure ? 'Yes, it is right. Save' : old ? 'Save the correction' : 'Save and sign'}</Button>{old && <Button quiet className="min-h-14 max-sm:w-full" disabled={form.processing} onClick={() => send(true)}>It was another patient</Button>}<Button quiet className="min-h-14 max-sm:w-full" onClick={onDone}>Back</Button></div>
            </form>
        </Card>
    );
}
