import { t } from '@bwm/domain/words';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { day as dayText } from './money';

export interface StripDay { day: string; name: string; number: string; label: string; off?: boolean }

/** Seven days to choose from. All seven are in sight, also on a small phone. */
export function DayStrip({ days, on, today, wide, before, after, onDay, onWeek }: { days: StripDay[]; on: string; today?: string; /** Room for the month in each day. */ wide?: boolean; before: string; after: string; onDay: (day: string) => void; onWeek: (by: -7 | 7) => void }) {
    const arrow = 'grid min-h-12 w-12 shrink-0 place-items-center rounded-2xl border-[1.5px] border-line sm:min-h-16';
    return (
        <div className="flex flex-wrap items-stretch gap-1.5 sm:flex-nowrap">
            <button type="button" aria-label={before} onClick={() => onWeek(-7)} className={arrow}><ChevronLeft size={22} aria-hidden /></button>
            <span className="grid flex-1 place-items-center text-center font-semibold sm:hidden">{days[0] && t`${dayText(days[0].day)} to ${dayText(days.at(-1)!.day)}`}</span>
            <div className={`order-last grid basis-full sm:order-none sm:flex-1 sm:basis-0 sm:grid-cols-7 sm:gap-1.5 ${wide ? 'grid-cols-4 gap-1.5' : '-mx-2 grid-cols-7 gap-0 min-[360px]:gap-0.5 sm:mx-0'}`}>
                {days.map((d) => (
                    <button key={d.day} type="button" aria-pressed={d.day === on} disabled={d.off} aria-label={d.label} onClick={() => onDay(d.day)} className={`flex min-h-16 min-w-0 flex-col items-center justify-center rounded-2xl border-2 disabled:bg-[#f1f4fa] disabled:text-mute ${d.day === on ? 'border-k bg-k text-white' : d.day === today ? 'border-k-light' : 'border-line'}`}>
                        <span className="text-[0.95rem]">{d.name}</span><span className={wide ? 'font-head font-bold whitespace-nowrap' : 'num text-xl'}>{d.number}</span>
                    </button>
                ))}
            </div>
            <button type="button" aria-label={after} onClick={() => onWeek(7)} className={arrow}><ChevronRight size={22} aria-hidden /></button>
        </div>
    );
}
