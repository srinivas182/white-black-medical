import { askLook, nearWords, offWords, waited, type AmbulanceOne } from '@bwm/domain/ambulances';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Phone } from 'lucide-react';
import { useState } from 'react';
import { Needed, NotTheNumber, StatePill, Steps, Way, When } from '@/kit/ambulances';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, taken, WordsForm } from '@/kit/special';
import { Button, Card, Pill } from '@/kit/ui';
import { useLive } from '@/kit/useLive';

const sent = { open: ['day', 'No answer yet'], no: ['store', 'Cannot come'], taken: ['money', 'Said yes'], gone: ['setup', 'Another one was faster'], ended: ['setup', 'Ended'] } as const;

/** One trip, as the centre follows it. */
export default function AmbulanceTrip({ trip: a, ...frame }: CentreFrame & { trip: AmbulanceOne }) {
    const open = a.state !== 'handed' && a.state !== 'off';
    const { stale } = useLive('trip', a, 10, open);
    const [does, setDoes] = useState<'' | 'say' | 'off'>('');
    const off = useForm({ why: '' });
    const nobody = a.state === 'asked' && a.sends.every((s) => s.state === 'no');
    return (
        <CentreShell at="ambulances" title={`Request ${a.number}`} frame={frame}>
            {open && <NotTheNumber numbers={a.emergency} />}
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/ambulances')}>Ambulances</Button>{a.patient && frame.can.patients && <Button quiet onClick={() => router.visit(`/centre/patients/${a.patient}`)}>File of the patient</Button>}</div>
            <section aria-live="polite" className={`rounded-3xl p-5 lg:p-7 ${nobody ? 'border-4 border-bad bg-[#fff5f6]' : 'hero'}`}><div className="flex flex-wrap items-start justify-between gap-3"><h2 className="min-w-0 text-3xl break-words">{nobody ? 'Nobody can come. Call another service now' : askLook[a.state].words}</h2><StatePill r={a} /></div>
                <div className="mt-2 text-lg"><When r={a} /></div>{a.service && <p className="break-words">{a.service}</p>}{a.near && <p>{a.team} is {nearWords(a.near.km, a.near.minutes)}.</p>}{a.why && <p>{a.why}</p>}
                {stale && <p role="alert" className="mt-2 font-semibold text-bad">Nothing new comes in. Look at your internet, and call.</p>}</section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <div className="grid gap-4">
                    <Card area="centres" title="The trip" note={`Asked ${waited(a.minutes)}`}><div className="grid gap-3"><Way r={a} large /><Needed r={a} /></div></Card>
                    <Card area="support" title={a.who.name} note={a.who.born ? `Born ${day(a.who.born)}` : 'No birth date'}><p className="whitespace-pre-line break-words">{a.words}</p><p className="mt-2 text-mute break-words">The crew calls {a.call.name}, {a.call.phone}</p></Card>
                    {open && <Card area="setup" title="Change something"><div className="grid gap-3">{does === '' && <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button quiet onClick={() => setDoes('say')}>Write to the crew</Button>{a.state !== 'left' && a.state !== 'arrived' && <Button quiet onClick={() => setDoes('off')}>Not needed any more</Button>}</div>}
                        {does === 'say' && <WordsForm path={`/centre/ambulances/${a.id}/say`} name="words" label="What does the crew have to know?" button="Send" onDone={() => setDoes('')} />}
                        {does === 'off' && <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); off.post(`/centre/ambulances/${a.id}/off`, { onSuccess: (p) => { if (taken(p)) setDoes(''); } }); }}><Chips label="Why?" options={Object.entries(offWords)} value={off.data.why} onPick={(v) => { off.setData('why', v); off.clearErrors(); }} error={off.errors.why} /><div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setDoes('')}>Back</Button><Button type="submit" disabled={off.processing}>End the request</Button></div></form>}</div></Card>}
                </div>
                <div className="grid gap-4">
                    <Card area="day" title="Services" note={open ? 'Nobody answers? Call' : undefined}><ul className="grid gap-3">{a.sends.map((s) => <li key={s.name} className="flex flex-wrap items-center gap-3 border-b border-line pb-3 last:border-0 last:pb-0"><span className="min-w-40 flex-1 break-words"><b className="block">{s.name}</b><Pill area={sent[s.state][0]}>{sent[s.state][1]}</Pill></span>{open && <a href={`tel:${s.phone.replace(/\s/g, '')}`} aria-label={`Call ${s.phone}, ${s.name}`} className="inline-flex min-h-12 items-center gap-2 rounded-2xl border-2 border-line px-4 font-head font-bold"><Phone size={18} aria-hidden />{s.phone}</a>}</li>)}</ul></Card>
                    <Card area="control" title="Step by step" note="Nobody can change it"><Steps steps={a.steps} /></Card>
                </div>
            </div>
        </CentreShell>
    );
}
