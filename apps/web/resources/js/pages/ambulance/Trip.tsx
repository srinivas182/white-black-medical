import { askLook, backWords, endText, nextTap, noWords, waited, type RidePage } from '@bwm/domain/ambulances';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, LockKeyhole, Phone } from 'lucide-react';
import { useState } from 'react';
import { Needed, RoomShell, StatePill, Steps, TeamChoice, Way, When, type RoomFrame } from '@/kit/ambulances';
import { day } from '@/kit/money';
import { Chips, taken, WordsForm } from '@/kit/special';
import { Button, Card, Field } from '@/kit/ui';
import { useLive } from '@/kit/useLive';

function Send({ r, path, button, onDone }: { r: RidePage; path: string; button: string; onDone?: () => void }) {
    const form = useForm({ team: r.teams.find((t) => t.chosen)?.id ?? (r.teams[0]?.fits === 'yes' ? r.teams[0].id : ''), minutes: '' });
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/ambulance/trips/${r.id}/${path}`, { onSuccess: (p) => { if (taken(p)) onDone?.(); } }); }}>
            <TeamChoice teams={r.teams} value={form.data.team} onPick={(v) => { form.setData('team', v); form.clearErrors('team'); }} error={form.errors.team} />
            <div className="max-w-80"><Field label="In how many minutes at the door?" unit="your own guess" htmlFor="t-minutes" error={form.errors.minutes}><input id="t-minutes" inputMode="numeric" maxLength={5} autoComplete="off" value={form.data.minutes} onChange={(e) => { form.setData('minutes', e.target.value.replace(/\D/g, '')); form.clearErrors('minutes'); }} /></Field></div>
            <div className="flex flex-wrap gap-2.5">{onDone && <Button quiet onClick={onDone}>Back</Button>}<Button type="submit" icon={Check} className="min-h-14 max-sm:w-full" disabled={form.processing}>{button}</Button></div>
        </form>
    );
}

function Why({ path, words, label, button, onDone }: { path: string; words: Record<string, string>; label: string; button: string; onDone: () => void }) {
    const form = useForm({ why: '' });
    return <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(path); }}><Chips label={label} options={Object.entries(words)} value={form.data.why} onPick={(v) => { form.setData('why', v); form.clearErrors(); }} error={form.errors.why} /><div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>{button}</Button></div></form>;
}

function HandOver({ id }: { id: string }) {
    const form = useForm({ name: '', job: '' });
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/ambulance/trips/${id}/handed`); }}>
            <div className="grid gap-4 sm:grid-cols-2"><Field label="Who has taken over?" unit="the name" htmlFor="h-name" error={form.errors.name}><input id="h-name" maxLength={100} autoComplete="off" value={form.data.name} onChange={(e) => { form.setData('name', e.target.value); form.clearErrors('name'); }} /></Field>
                <Field label="Work" unit="for example nurse" htmlFor="h-job" error={form.errors.job}><input id="h-job" maxLength={100} autoComplete="off" value={form.data.job} onChange={(e) => { form.setData('job', e.target.value); form.clearErrors('job'); }} /></Field></div>
            <p className="text-mute">After this you cannot read anything about the patient here any more.</p>
            <Button type="submit" icon={Check} className="min-h-16 text-lg max-sm:w-full sm:justify-self-start" disabled={form.processing}>Handed over</Button>
        </form>
    );
}

/** One trip for the service. The patient stands here only while it is on. */
export default function Trip({ trip: r, frame }: RoomFrame & { trip: RidePage }) {
    const on = r.person !== null;
    const { stale } = useLive('trip', r, 10, on || r.is === 'open');
    const [does, setDoes] = useState<'' | 'no' | 'team' | 'back' | 'say'>('');
    const tap = nextTap[r.state];
    const path = `/ambulance/trips/${r.id}`;
    const p = r.person;
    return (
        <RoomShell at="home" title={`Request ${r.number}`} frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/ambulance')}>{r.room ? 'Requests' : 'My trips'}</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><div className="flex flex-wrap items-start justify-between gap-3"><h2 className="min-w-0 text-3xl break-words">{r.is === 'open' ? 'Can you come?' : on ? askLook[r.state].words : endText(r)}</h2>{on && <StatePill r={r} />}</div><p className="mt-1 text-lg break-words">{r.centre}, asked {waited(r.minutes)}</p>
                {stale && <p role="alert" className="mt-2 font-semibold text-bad">Nothing new comes in. Look at your internet, and call the centre.</p>}
                {on && tap && <Button icon={Check} className="mt-4 min-h-16 w-full text-lg sm:w-auto" onClick={() => router.post(`${path}/${tap.to}`)}>{tap.words}</Button>}</section>
            {on && r.state === 'arrived' && <Card area="money" title="Hand over" className="mt-4"><HandOver id={r.id} /></Card>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <div className="grid gap-4">
                    <Card area="centres" title="The trip"><div className="grid gap-3"><Way r={r} large /><When r={r} /><Needed r={r} /></div></Card>
                    {p ? <Card area="support" title={p.who.name} note={p.who.born ? `Born ${day(p.who.born)}` : 'No birth date'}><p className="text-lg whitespace-pre-line break-words">{p.words}</p><a href={`tel:${p.call.phone.replace(/\s/g, '')}`} aria-label={`Call ${p.call.name}`} className="mt-3 inline-flex min-h-12 items-center gap-2 rounded-2xl border-2 border-line px-4 font-head font-bold"><Phone size={18} aria-hidden />Call {p.call.name}</a><p className="mt-3 text-mute">The centre sees who opened this page.</p></Card>
                        : <Card title="The patient"><p className="flex items-start gap-3"><LockKeyhole size={22} aria-hidden className="mt-0.5 shrink-0" /><span>{r.is === 'open' ? 'You read who it is after your yes. Nothing about the illness stands here before that.' : 'The trip has ended. So nothing about the patient stands here any more.'}</span></p></Card>}
                </div>
                <div className="grid gap-4">
                    {r.is === 'open' && r.room && <Card area="day" title="Your answer" note="The first service that says yes gets it">{does === 'no' ? <Why path={`${path}/no`} words={noWords} label="Why not?" button="We cannot come" onDone={() => setDoes('')} /> : <div className="grid gap-4"><Send r={r} path="take" button="Yes, we come" /><Button quiet className="max-sm:w-full sm:justify-self-start" onClick={() => setDoes('no')}>We cannot come</Button></div>}</Card>}
                    {on && <Card area="setup" title="Something else">
                        {does === '' && <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button quiet onClick={() => setDoes('say')}>Write to the centre</Button>{r.teams.length > 0 && <Button quiet onClick={() => setDoes('team')}>Another team or time</Button>}{r.room && ['taken', 'way', 'there'].includes(r.state) && <Button quiet onClick={() => setDoes('back')}>We cannot do it</Button>}</div>}
                        {does === 'say' && <WordsForm path={`${path}/say`} name="words" label="What does the centre have to know?" button="Send" onDone={() => setDoes('')} />}
                        {does === 'team' && <Send r={r} path="team" button="Save" onDone={() => setDoes('')} />}
                        {does === 'back' && <Why path={`${path}/back`} words={backWords} label="Why? Call the centre too" button="Give it back" onDone={() => setDoes('')} />}</Card>}
                    <Card area="control" title="Step by step"><Steps steps={r.steps} /></Card>
                </div>
            </div>
        </RoomShell>
    );
}
