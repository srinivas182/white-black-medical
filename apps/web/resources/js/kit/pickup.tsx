import { isOpen, pickupArea, pickupStates, type Collector, type PickupRow, type PickupStep } from '@bwm/domain/collect';
import { router, useForm } from '@inertiajs/react';
import { Car, DoorOpen, MapPin, Phone, Syringe } from 'lucide-react';
import { useState } from 'react';
import { day } from './money';
import { Chips, small, taken, WordsForm } from './special';
import { Button, Field, Pill } from './ui';

export interface WhenData { who: string; day: string; from: string; until: string }
export function Who({ team, today, last, data, set, errors, id = 'p' }: { team: Collector[]; today: string; last?: string; data: WhenData; set: (more: Partial<WhenData>) => void; errors: Record<string, string | undefined>; id?: string }) {
    const who = team.find((t) => t.id === data.who);
    return (
        <>
            {team.length ? <Chips label="Who goes?" options={team.map((t): [string, string] => [t.id, t.name])} value={data.who} onPick={(k) => set({ who: k })} error={errors.who} /> : <p className="rounded-2xl bg-[#fff1cf] p-3.5">Nobody here takes samples yet. The owner gives this role under Team.</p>}
            {who && !who.registered && <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>No registration is written down for {who.name}.</b> The law wants a registered doctor or nurse, or another registered person, for blood from a vein. Look at the card, then add it under Safety.</p>}
            <div className="grid gap-3 sm:grid-cols-3"><Field label="Day" htmlFor={`${id}-day`} error={errors.day}><input id={`${id}-day`} type="date" min={today} max={last} value={data.day} onChange={(e) => set({ day: e.target.value })} /></Field><Field label="From" htmlFor={`${id}-from`} error={errors.from}><input id={`${id}-from`} type="time" value={data.from} onChange={(e) => set({ from: e.target.value })} /></Field><Field label="Until" htmlFor={`${id}-until`} error={errors.until}><input id={`${id}-until`} type="time" value={data.until} onChange={(e) => set({ until: e.target.value })} /></Field></div>
        </>
    );
}

function Move({ v, team, today, onDone }: { v: PickupRow; team: Collector[]; today: string; onDone: () => void }) {
    const form = useForm({ who: v.whoId, day: v.day < today ? today : v.day, from: v.from, until: v.until, tell: true as boolean });
    return (
        <form noValidate className="mt-3 grid gap-4 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/collect/visits/${v.id}/move`, { preserveScroll: 'errors', onSuccess: (r) => { if (taken(r)) onDone(); } }); }}>
            <Who id={v.id} team={team} today={today} data={form.data} set={(m) => { form.setData((d) => ({ ...d, ...m })); form.clearErrors(); }} errors={form.errors} />
            <label className="flex min-h-11 items-start gap-3"><input type="checkbox" className="mt-0.5 !size-6 !min-h-0 shrink-0" checked={form.data.tell} onChange={(e) => form.setData('tell', e.target.checked)} /><span>Send the patient a message with the new time</span></label>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Change it</Button></div>
        </form>
    );
}

const ends: [PickupStep, string][] = [['away', 'Nobody opens'], ['no', 'The person says no'], ['cannot', 'It does not work']];
/** One visit. What can be done now is the only big button. */
export function Visit({ v, me, plan, go, team, today }: { v: PickupRow; me: string; plan: boolean; go: boolean; team: Collector[]; today: string }) {
    const [open, setOpen] = useState<'' | 'move' | 'off' | 'why' | 'cannot'>('');
    const mine = go && v.whoId === me && v.day === today;
    const step = (to: PickupStep, why = '') => router.post(`/centre/collect/visits/${v.id}/step`, { to, why }, { preserveScroll: true });
    return (
        <li aria-label={`Visit to ${v.patient}`} className={`rounded-2xl border-[1.5px] p-3.5 ${v.late || v.wish ? 'border-bad bg-[#fff5f6]' : 'border-line bg-white'}`}>
            <p className="flex flex-wrap items-center gap-2"><b className="font-head text-xl">{v.day === today ? '' : `${day(v.day)}, `}{v.from} to {v.until}</b><Pill area={pickupArea(v)}>{v.late ? 'Did not happen?' : pickupStates[v.state]}</Pill></p>
            <p className="mt-1 text-lg break-words"><b>{v.patient}</b>. {isOpen(v) ? `${v.left} ${v.left === 1 ? 'tube' : 'tubes'}` : v.state === 'done' ? `${v.taken} taken` : ''}</p>
            <p className="flex items-start gap-2 break-words"><MapPin size={19} aria-hidden className="mt-0.5 shrink-0 text-k" />{v.address}</p>
            {v.careful && <p className="mt-1 rounded-2xl bg-[#fff1cf] px-3 py-2 break-words">{v.careful}</p>}
            {v.wish && isOpen(v) && <p className="mt-2 break-words"><b>The patient asks:</b> {v.wish}</p>}{v.why && <p className="mt-1 break-words"><b>{v.why}</b></p>}
            <p className="mt-1 flex flex-wrap gap-x-4 text-mute"><span>{v.who}</span>{v.phone && <a href={`tel:${v.phone}`} className="inline-flex min-h-11 items-center gap-1.5 font-semibold text-ink underline underline-offset-4"><Phone size={17} aria-hidden />{v.phone}</a>}</p>
            {open === 'move' && <Move v={v} team={team} today={today} onDone={() => setOpen('')} />}
            {open === 'off' && <WordsForm path={`/centre/collect/visits/${v.id}/off`} label="Why not?" button="Cancel the visit" onDone={() => setOpen('')} />}
            {open === 'why' && <WordsForm path={`/centre/collect/visits/${v.id}/step`} label="Why are some tubes missing?" button="Done" more={{ to: 'done' }} onDone={() => setOpen('')} />}
            {open === 'cannot' && <WordsForm path={`/centre/collect/visits/${v.id}/step`} label="Why does it not work?" button="Write it down" more={{ to: 'cannot' }} onDone={() => setOpen('')} />}
            {open === '' && isOpen(v) && <div className="mt-2 flex flex-wrap gap-2">
                {mine && v.state === 'plan' && <Button icon={Car} className={small} onClick={() => step('way')}>I am on my way</Button>}{mine && (v.state === 'way' || v.state === 'plan') && <Button quiet={v.state === 'plan'} icon={DoorOpen} className={small} onClick={() => step('door')}>I am at the door</Button>}
                {mine && v.state === 'door' && <>{v.left > 0 && <Button icon={Syringe} className={small} onClick={() => router.visit(`/centre/tests/take/${v.patientId}`)}>Take the samples</Button>}<Button quiet={v.left > 0} className={small} onClick={() => (v.left > 0 ? setOpen('why') : step('done'))}>{v.left > 0 ? 'Done, some are missing' : 'It is done'}</Button>{v.left > 0 && ends.map(([k, t]) => <Button key={k} quiet className={small} onClick={() => (k === 'cannot' ? setOpen('cannot') : step(k))}>{t}</Button>)}</>}
                {plan && v.state === 'plan' && <Button quiet className={small} aria-label={`Change the visit to ${v.patient}`} onClick={() => setOpen('move')}>Other time or person</Button>}{plan && <Button quiet className={small} aria-label={`Cancel the visit to ${v.patient}`} onClick={() => setOpen('off')}>Cancel</Button>}</div>}
        </li>
    );
}
