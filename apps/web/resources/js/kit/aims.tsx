import type { Area } from '@bwm/design';
import { aimShare, aimState, type Aim } from '@bwm/domain/vendor-plan';
import { Check, CircleAlert, Hourglass, type LucideIcon } from 'lucide-react';
import { Pill } from './ui';

const looks: Record<ReturnType<typeof aimState>, [Area, LucideIcon, string]> = { none: ['setup', Hourglass, 'No order yet'], early: ['setup', Hourglass, 'Too early to say'], good: ['money', Check, 'Reached'], under: ['day', CircleAlert, 'Under the aim'] };
/** How orders go against the aims. The mark on the bar is the aim. */
export function Aims({ aims }: { aims: Aim[] }) {
    return (
        <ul className="grid gap-4">{aims.map((a) => { const share = aimShare(a); const [area, icon, words] = looks[aimState(a)]; return (
            <li key={a.key} data-area={area}>
                <div className="flex flex-wrap items-center justify-between gap-2"><b className="font-head text-lg">{a.title}</b><Pill area={area} icon={icon}>{words}</Pill></div>
                <p className="text-mute">{a.what}</p>
                <svg viewBox="0 0 100 8" preserveAspectRatio="none" className="mt-1.5 h-3 w-full" aria-hidden><rect width="100" height="8" rx="2" className="fill-k-tint" /><rect width={share ?? 0} height="8" rx="2" className="fill-k" /><rect x={a.aim - 0.4} width="0.8" height="8" fill="#16203a" /></svg>
                <p className="mt-1">{share === null ? 'Nothing to count yet' : <><b>{share} of 100</b>, from {a.of} {a.of === 1 ? 'order' : 'orders'}</>}. The aim is {a.aim}.</p>
            </li>); })}</ul>
    );
}
