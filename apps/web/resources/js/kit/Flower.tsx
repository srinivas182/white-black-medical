import { say, t } from '@bwm/domain/words';
import { areas, type Area } from '@bwm/design';
import { Check, type LucideIcon } from 'lucide-react';
import { useId } from 'react';

export interface Petal { icon: LucideIcon; label: string; area: Area; done?: boolean }

const path = (n: number): string => {
    const w = Math.min(46, 250 / n);
    return `M0 -52 C ${w * 0.7} -62 ${w} -92 ${w} -112 C ${w} -140 ${w * 0.55} -156 0 -156 C ${-w * 0.55} -156 ${-w} -140 ${-w} -112 C ${-w} -92 ${-w * 0.7} -62 0 -52 Z`;
};

/** The sign of the product: one petal per job. A finished job turns gold and gets a tick. */
export function Flower({ petals, now, value, caption, className = '' }: { petals: Petal[]; now?: number; value: string; caption: string; className?: string }) {
    const id = useId();
    const summary = petals.map((p, i) => `${say(p.label)}: ${p.done ? t`done` : i === now ? t`now` : t`open`}`).join(', ');
    return (
        <div className={className}>
        <svg viewBox="-178 -178 356 356" role="img" aria-label={`${value} ${caption}. ${summary}`} className="block w-full">
            <defs>
                {petals.map((p, i) => (
                    <linearGradient key={p.label} id={`${id}${i}`} x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0" stopColor={areas[p.area].light} />
                        <stop offset="1" stopColor={areas[p.area].base} />
                    </linearGradient>
                ))}
            </defs>
            {petals.map((p, i) => {
                const turn = (i * 360) / petals.length;
                const Icon = p.done ? Check : p.icon;
                return (
                    <g key={p.label} transform={`rotate(${turn})`}>
                        <g className={`petal ${i === now ? 'petal-now' : ''}`}>
                            <path d={path(petals.length)} fill={p.done ? '#ffd15c' : `url(#${id}${i})`} stroke={i === now ? '#fff' : 'none'} strokeWidth={5} />
                            <g transform={`translate(0 -112) rotate(${-turn}) translate(-15 -15)`}>
                                <Icon size={30} color={p.done ? '#6b4800' : '#fff'} strokeWidth={2.2} />
                            </g>
                        </g>
                    </g>
                );
            })}
            <text y={value.length > 3 ? 11 : 20} textAnchor="middle" className={`fill-ink font-head font-bold ${value.length > 3 ? 'text-[33px]' : 'text-[58px]'}`}>{value}</text>
        </svg>
        <p aria-hidden className="mt-1 text-center font-semibold">{caption}</p>
        </div>
    );
}

export function MiniFlower() {
    return (
        <svg viewBox="-22 -22 44 44" className="size-12 shrink-0" aria-hidden>
            {[0, 1, 2, 3, 4, 5].map((i) => <ellipse key={i} cx="0" cy="-12" rx="7" ry="9" fill="#ffd15c" transform={`rotate(${i * 60})`} />)}
            <circle r="9" fill="#fff" />
            <path d="M-4 0l3 3 5-6" fill="none" stroke="#0a7550" strokeWidth="2.6" strokeLinecap="round" strokeLinejoin="round" />
        </svg>
    );
}
