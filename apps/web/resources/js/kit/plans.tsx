import { say } from '@bwm/domain/words';
import { stateArea, stateWords, type Approved, type PlanState, type Source } from '@bwm/domain/programmes';
import { CalendarClock, Check, CircleSlash, ClipboardList, Clock, Info, TriangleAlert, type LucideIcon } from 'lucide-react';
import { day } from './money';
import { Pill } from './ui';

const icons: Record<PlanState, LucideIcon> = { ahead: Clock, due: CalendarClock, late: TriangleAlert, booklet: ClipboardList, done: Check, skip: CircleSlash, gone: CircleSlash, ended: CircleSlash };
export const PlanPill = ({ state, words }: { state: PlanState; words?: string }) => <Pill area={stateArea[state]} icon={icons[state]}>{words ?? say(stateWords[state])}</Pill>;

/** Nobody may think that a computer made the rules. */
export function Sources({ sources, version, approved }: { sources: Source[]; version: string; approved: Approved | null }) {
    return (
        <div className={`flex items-start gap-3 rounded-2xl p-3.5 ${approved ? 'bg-k-tint' : 'bg-[#fff1cf]'}`}>
            <Info size={20} aria-hidden className="mt-0.5 shrink-0" />
            <div className="min-w-0"><p>{approved ? <>Read and agreed by <b>{approved.by}</b> on {day(approved.on)}.</> : <><b>Only for tests.</b> No doctor or nurse has read and agreed to these days yet.</>} Version {version}.</p>{sources.map((s) => <p key={s.url} className="mt-1 break-words">The days come from: <a href={s.url} target="_blank" rel="noreferrer" className="font-semibold underline underline-offset-4">{s.title}</a></p>)}</div>
        </div>
    );
}
