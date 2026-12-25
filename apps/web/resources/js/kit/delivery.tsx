import type { Area } from '@bwm/design';
import { codeWords, coldWords, type Machine, type Trip } from '@bwm/domain/delivery';
import type { OrderFile } from '@bwm/domain/order';
import { router } from '@inertiajs/react';
import { BadgeCheck, CalendarDays, Check, CircleAlert, FileCheck, Hourglass, Image, MapPin, Package, Thermometer, Truck, UserRound, Wrench, X, type LucideIcon } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { day } from './money';
import { Button, Card, IconBox, Pill } from './ui';

const stages: Record<Trip['stage'], [Area, LucideIcon, string]> = { pick: ['day', Hourglass, 'To pack'], packed: ['centres', Package, 'Packed'], loaded: ['centres', Truck, 'In the van'], on_way: ['store', Truck, 'On the way'], back: ['support', CircleAlert, 'Came back'], done: ['money', Check, 'Handed over'] };
export function TripPill({ stage }: { stage: Trip['stage'] }) { const [area, icon, words] = stages[stage]; return <Pill area={area} icon={icon}>{words}</Pill>; }

const proofs = { code: 'With the code of the centre', wait: 'The centre has not said yes yet', centre: 'The centre said yes' } as const;

function Facts({ rows }: { rows: [LucideIcon, Area, string, ReactNode][] }) {
    return <ul className="grid gap-3 sm:grid-cols-2">{rows.map(([icon, area, title, text]) => <li key={title} className="flex items-start gap-3"><IconBox icon={icon} area={area} size={36} /><span className="min-w-0"><span className="block text-mute">{title}</span><b className="block break-words">{text}</b></span></li>)}</ul>;
}

/** The big code. The person at the door reads it to the driver. */
export const Code = ({ code, words, when }: { code: string; words: string; when: string }) => (
    <div className="hero rounded-3xl p-5 text-center"><p className="text-lg">{words}</p><p className="num my-1 text-5xl font-bold tracking-wide" data-testid="door-code" aria-label={`Code ${code.split('').join(' ')}`}>{codeWords(code)}</p><p className="mx-auto max-w-xl">Say it only {when}. Never by phone or in a message.</p></div>
);

/** How it travels, and the proof. What each side may see is decided on the server. */
export function TripCard({ o, side, busy, onHere, onNotHere }: { o: OrderFile; side: 'centre' | 'vendor'; busy?: boolean; onHere?: () => void; onNotHere?: () => void }) {
    const [photo, setPhoto] = useState(false);
    const t = o.trip;
    if (!t) return null;
    const ask = side === 'centre' && t.proof === 'wait' && o.stage === 'on_way';
    const rows: [LucideIcon, Area, string, ReactNode][] = [];
    if (t.driver) rows.push([UserRound, 'centres', 'Driver', t.driver]);
    if (t.day && !['done', 'on_way'].includes(t.stage)) rows.push([CalendarDays, 'day', 'Planned for', day(t.day)]);
    if (t.boxes > 0) rows.push([Package, 'store', 'Boxes', `${t.boxes}${t.cold ? `, keep cold: ${coldWords}` : ''}`]);
    if (side === 'vendor' && t.packer) rows.push([Check, 'support', 'Packed', `${t.packer}, ${t.packed}`]);
    if (side === 'vendor' && t.left) rows.push([Truck, 'store', 'Left', `${t.left}${t.trips > 1 ? `, trip ${t.trips}` : ''}`]);
    if (t.receiver) rows.push([UserRound, 'money', 'Taken by', `${t.receiver}, ${t.at}`]);
    if (t.stage === 'back' && t.why) rows.push([CircleAlert, 'support', 'Not handed over', `${t.why}${t.at ? `, ${t.at}` : ''}`]);
    if (t.proof) rows.push([BadgeCheck, 'money', 'Proof', proofs[t.proof]]);
    if (t.temps && t.temps.length > 0) rows.push([Thermometer, 'control', 'In the box', t.temps.map((d) => `${d} °C`).join(', then ')]);
    if (t.paid && t.paid !== 'later') rows.push([Check, 'money', 'Paid at the door', t.paid === 'cash' ? 'In cash' : 'By card']);
    if (t.spot) rows.push([MapPin, 'support', 'Place of the phone', `${t.spot.lat}, ${t.spot.long}${t.spot.within ? `, within ${t.spot.within} m` : ''}`]);
    const title = ask ? 'Is it there?' : t.stage === 'on_way' && side === 'centre' ? `${t.driver ?? 'The driver'} is on the way` : t.stage === 'done' ? 'Proof of delivery' : side === 'centre' ? 'It comes again' : 'Delivery';
    const note = ask ? `The driver says that ${t.receiver} took it. Nobody said the code, so we ask you.` : t.stage === 'back' && side === 'centre' ? 'The vendor plans a new day, or calls you.' : t.heard ? `The phone had no internet. We heard of it on ${t.heard}.` : undefined;
    return (
        <Card area="store" title={title} note={note} action={side === 'vendor' ? <TripPill stage={t.stage} /> : undefined} className="mt-4">
            <div className="grid gap-4">
                {t.code && <Code code={t.code} words="Your code for the driver" when="when the goods are in your hands" />}
                {t.problem && <p className="flex items-start gap-2.5 rounded-2xl bg-[#fff1cf] p-3.5 break-words"><CircleAlert size={22} aria-hidden className="mt-0.5 shrink-0" /><b>{t.problem}</b></p>}
                {rows.length > 0 && <Facts rows={rows} />}
                {t.words && <p className="rounded-2xl bg-k-tint p-3.5 break-words">{t.words}</p>}
                {t.short.length > 0 && <div className="rounded-2xl bg-k-tint p-3.5"><b>Written down at the door</b><ul>{t.short.map((s) => <li key={s.name + s.fault} className="break-words">{s.amount} × {s.name}: {s.fault}</li>)}</ul></div>}
                {t.serials.map((s) => <p key={s.name} className="break-words"><span className="text-mute">Serial numbers of {s.name}:</span> <b>{s.numbers.join(', ')}</b></p>)}
                {photo && <img src={side === 'centre' ? `/centre/store/orders/${o.id}/proof` : `/vendor/deliveries/${o.id}/photo`} alt="The goods at their place" className="max-h-[30rem] w-full rounded-2xl border border-line object-contain" />}
                {(ask || t.photo) && <div className="flex flex-wrap gap-2.5 max-sm:*:w-full">
                    {ask && <><Button icon={Check} className="min-h-14" disabled={busy} onClick={onHere}>Yes, it is here</Button><Button quiet icon={X} className="min-h-14" disabled={busy} onClick={onNotHere}>No, it is not here</Button></>}
                    {t.photo && !photo && <Button quiet icon={Image} onClick={() => setPhoto(true)}>Show the photo</Button>}
                </div>}
            </div>
        </Card>
    );
}

const machineLooks: Record<Machine['stage'], [Area, LucideIcon, string]> = { open: ['day', Hourglass, 'Day not set'], planned: ['centres', CalendarDays, 'Planned'], unsafe: ['support', CircleAlert, 'Do not use it'], done: ['money', Check, 'Set up'] };

/** Machines of an order: when they are set up, the code for the technician, and the certificate. */
export function MachineCards({ o, side, busy, onSign }: { o: OrderFile; side: 'centre' | 'vendor'; busy?: boolean; onSign?: (id: string) => void }) {
    if (!o.machines?.length) return null;
    return (
        <Card area="money" title={o.machines.length === 1 ? 'Your machine' : 'Machines'} note={side === 'centre' ? 'Use a machine only when it is set up.' : 'Plan the technician under Deliveries.'} className="mt-4">
            <ul className="grid gap-3">{o.machines.map((m) => {
                const [area, icon, words] = m.stage === 'done' && !m.signed ? (['day', Hourglass, 'Sign it'] as [Area, LucideIcon, string]) : machineLooks[m.stage];
                return (
                    <li key={m.id} className="grid gap-3 rounded-2xl border-[1.5px] border-line p-4">
                        <div className="flex flex-wrap items-center gap-3"><IconBox icon={Wrench} size={36} /><span className="min-w-40 flex-1"><b className="block font-head text-lg break-words">{m.product}</b><span className="text-mute break-words">{m.serial ? `Serial number ${m.serial}` : 'No serial number yet'}{m.day && m.stage !== 'done' && `, ${m.who ? `${m.who} comes ` : ''}${day(m.day)}`}{m.next && `, next service ${day(m.next)}`}</span></span><Pill area={area} icon={icon}>{words}</Pill></div>
                        {m.words && <p className="rounded-2xl bg-[#fff1cf] p-3.5 break-words"><b>Not safe yet:</b> {m.words}</p>}
                        {m.code && <Code code={m.code} words="Your code for the technician" when="when it works and somebody of you can use it" />}
                        {m.stage === 'done' && <div className="flex flex-wrap gap-2.5 max-sm:*:w-full">
                            {side === 'centre' && !m.signed && <Button icon={BadgeCheck} disabled={busy} onClick={() => onSign?.(m.id)}>It works, we sign</Button>}
                            <Button quiet icon={FileCheck} onClick={() => router.visit(side === 'centre' ? `/centre/store/orders/${o.id}/machines/${m.id}` : `/vendor/deliveries/machines/${m.id}`)}>Open the certificate</Button>
                        </div>}
                    </li>
                );
            })}</ul>
        </Card>
    );
}
