import { sampleLook, type Person, type Sample } from '@bwm/domain/theatre-count';
import { theatreSides } from '@bwm/domain/theatre';
import { router, useForm } from '@inertiajs/react';
import { Printer, Truck } from 'lucide-react';
import { useState } from 'react';
import { day } from './money';
import { small, taken, WordsForm } from './special';
import { Button, Field, Pill } from './ui';

export const clock = (at: string) => `${day(at.slice(0, 10))}, ${at.slice(11)}`;

/** Who does it aloud with me. It stays chosen for the next line. */
export function Second({ people, value, onPick, error, id }: { people: Person[]; value: string; onPick: (id: string) => void; error?: string; id: string }) {
    return <Field label="Who does it aloud with you?" htmlFor={id} error={error}><select id={id} value={value} onChange={(e) => onPick(e.target.value)}><option value="">Choose a person</option>{people.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select></Field>;
}

function Gone({ s, onDone }: { s: Sample; onDone: () => void }) {
    const form = useForm({ who: '', to: '' });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-4 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/theatre/samples/${s.id}/gone`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="Who takes it away?" htmlFor="g-who" error={form.errors.who}><input id="g-who" maxLength={120} autoComplete="off" value={form.data.who} onChange={(e) => { form.setData('who', e.target.value); form.clearErrors(); }} /></Field>
            <Field label="To which laboratory?" htmlFor="g-to" error={form.errors.to}><input id="g-to" maxLength={160} autoComplete="off" value={form.data.to} onChange={(e) => { form.setData('to', e.target.value); form.clearErrors(); }} /></Field>
            <div className="flex flex-wrap gap-2.5 sm:col-span-2"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="min-h-14 flex-1" disabled={form.processing}>It is on the way</Button></div>
        </form>
    );
}

function Here({ s, onDone }: { s: Sample; onDone: () => void }) {
    const form = useForm({ number: '' });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/theatre/samples/${s.id}/here`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="Number that the laboratory gave it" unit="can stay empty" htmlFor="h-number" error={form.errors.number}><input id="h-number" maxLength={60} autoComplete="off" value={form.data.number} onChange={(e) => form.setData('number', e.target.value)} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="min-h-14 flex-1" disabled={form.processing}>The laboratory has it</Button></div>
        </form>
    );
}

/** One sample, from the body to the laboratory. */
export function SampleLine({ s, may, change, named }: { s: Sample; may: boolean; /** It can still be taken back. */ change: boolean; named?: boolean }) {
    const [open, setOpen] = useState<'gone' | 'here' | 'off' | null>(null);
    const look = sampleLook(s);
    const name = `${s.number}, ${s.what}`;
    return (
        <li className={`border-b border-line pb-3 last:border-0 ${s.off !== null ? 'opacity-60' : ''}`}><div className="flex flex-wrap items-start justify-between gap-2"><div className="min-w-0 flex-1 basis-60 break-words">{named && <p className="font-head text-lg font-bold">{s.patient}{s.file !== null && <span className="font-normal text-mute">, file {s.file}</span>}</p>}<p><b className="font-head text-lg">Sample {s.number}: {s.what}</b></p><p><b>{theatreSides[s.side]}</b>{s.keep && `, ${s.keep}`}</p>{s.over && <p className="font-semibold text-bad">Not the side of the operation: {s.over}</p>}<p className="text-mute">{s.by} with {s.second}, {clock(s.at)}</p>
            {s.gone && <p>{s.gone.who} took it to {s.gone.to}, {clock(s.gone.at)}</p>}{s.here && <p>Arrived {clock(s.here.at)}{s.here.number && `, number ${s.here.number}`}</p>}{s.off !== null && <p>{s.off}</p>}</div><Pill area={look.area}>{look.words}</Pill></div>
            {may && s.off === null && !s.here && (open === 'gone' ? <Gone s={s} onDone={() => setOpen(null)} /> : open === 'here' ? <Here s={s} onDone={() => setOpen(null)} /> : open === 'off' ? <WordsForm path={`/centre/theatre/samples/${s.id}/off`} name="words" label="Why was it wrong?" button="Take it back" onDone={() => setOpen(null)} />
                : <div className="mt-2 flex flex-wrap gap-2"><Button quiet icon={Printer} className={small} aria-label={`Label for sample ${name}`} onClick={() => router.visit(`/centre/theatre/samples/${s.id}/label`)}>Label</Button>{s.gone ? <Button className={small} aria-label={`It has arrived: sample ${name}`} onClick={() => setOpen('here')}>It has arrived</Button> : <><Button icon={Truck} className={small} aria-label={`Somebody takes it: sample ${name}`} onClick={() => setOpen('gone')}>Somebody takes it</Button>{change && <Button quiet className={small} aria-label={`Written by mistake: sample ${name}`} onClick={() => setOpen('off')}>Written by mistake</Button>}</>}</div>)}</li>
    );
}
