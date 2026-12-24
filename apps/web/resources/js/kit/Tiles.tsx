import { areas, type Area } from '@bwm/design';
import type { LucideIcon } from 'lucide-react';
import { IconBox } from './ui';

export interface Tile { area: Area; icon: LucideIcon; value: string; label: string; note?: string; trend?: number[] }

function Spark({ values, area }: { values: number[]; area: Area }) {
    const min = Math.min(...values);
    const span = Math.max(...values) - min || 1;
    const points = values.map((v, i) => [4 + (i * 72) / (values.length - 1), 30 - ((v - min) / span) * 24] as const);
    const end = points.at(-1)!;
    return (
        <svg viewBox="0 0 82 36" className="h-9 w-20 shrink-0" aria-hidden>
            <polyline points={points.map((p) => p.join(',')).join(' ')} fill="none" stroke={areas[area].base} strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" />
            <circle cx={end[0]} cy={end[1]} r="4.5" fill={areas[area].base} stroke="#fff" strokeWidth="1.5" />
        </svg>
    );
}

/** Four numbers that answer "how is it going?" before anything else. */
export function Tiles({ tiles }: { tiles: Tile[] }) {
    return (
        <dl className="mt-4 grid grid-cols-2 gap-2.5 sm:gap-4 xl:grid-cols-4">
            {tiles.map((t) => (
                <div key={t.label} data-area={t.area} className="min-w-0 rounded-3xl bg-k-tint p-3.5 sm:p-4">
                    <div className="mb-2.5 flex items-center justify-between gap-2" aria-hidden>
                        <IconBox icon={t.icon} size={36} />
                        {t.trend && <Spark values={t.trend} area={t.area} />}
                    </div>
                    <dt className="float-none text-[1rem] leading-tight">{t.label}</dt>
                    <dd className="mt-1">
                        <span className="num block text-[1.75rem] text-k-ink sm:text-[2rem]">{t.value}</span>
                        {t.note && <span className="mt-1 block text-[0.95rem] leading-tight text-mute">{t.note}</span>}
                    </dd>
                </div>
            ))}
        </dl>
    );
}
