import { say } from '@bwm/domain/words';
import type { Area } from '@bwm/design';
import { visitStates, type VisitState } from '@bwm/domain/visit';
import { router } from '@inertiajs/react';
import { Ban, CalendarCheck, Check, DoorOpen, IdCard, Stethoscope, UserX, type LucideIcon } from 'lucide-react';
import { day } from './money';
import { Pill } from './ui';

export interface VisitLine { id: string; patient: string; patientId: string; person: string; personId: string; service: string; room: string | null; day: string; time: string; until: string; minutes: number; state: VisitState; since: string | null; /** Booked by the patient. */ online: boolean; video: boolean; /** Nobody at the desk has seen who it is. */ unchecked: boolean; /** Came without an appointment. */ walkIn: boolean }

export const visitLooks: Record<VisitState, [Area, LucideIcon]> = { booked: ['centres', CalendarCheck], arrived: ['day', DoorOpen], inside: ['support', Stethoscope], done: ['money', Check], missed: ['store', UserX], cancelled: ['control', Ban] };
export function VisitPill({ state }: { state: VisitState }) {
    const [area, icon] = visitLooks[state];
    return <Pill area={area} icon={icon}>{say(visitStates[state])}</Pill>;
}

/** One line per visit, big enough for a thumb. The whole line opens the visit. */
export function VisitList({ visits, show, empty }: { visits: VisitLine[]; show: 'time' | 'day'; empty: string }) {
    if (visits.length === 0) return <p>{empty}</p>;
    return (
        <ul className="grid gap-2.5">
            {visits.map((v) => (
                <li key={v.id} data-area={visitLooks[v.state][0]}>
                    <button type="button" onClick={() => router.visit(`/centre/visits/${v.id}`)} aria-label={`Open the visit of ${v.patient} at ${v.time}`} className="flex w-full items-start gap-3.5 rounded-2xl border-[1.5px] border-line bg-white p-3 text-left hover:border-k-light">
                        <span className="num min-w-16 rounded-xl bg-k-tint px-2.5 py-2 text-center text-xl text-k-ink">{v.time}</span>
                        <span className="min-w-0 flex-1">
                            <span className="flex flex-wrap items-center gap-x-3 gap-y-1"><b className="font-head text-lg">{show === 'day' ? day(v.day) : v.patient}</b><VisitPill state={v.state} />{v.unchecked && <Pill area="day" icon={IdCard}>Check who this is</Pill>}</span>
                            <span className="block text-mute">{v.service}, {v.person}{v.room && `, ${v.room}`}{v.online && '. Booked online'}{v.walkIn && '. Without appointment'}{v.since && `. Waiting since ${v.since}`}</span>
                        </span>
                    </button>
                </li>
            ))}
        </ul>
    );
}
