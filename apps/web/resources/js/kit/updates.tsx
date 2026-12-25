import type { Area } from '@bwm/design';
import { Check, CircleDashed, Hourglass, Pause, Play, TriangleAlert, Undo2, type LucideIcon } from 'lucide-react';
import { Pill } from './ui';

type Counts = { pages: number; errors: number; slow: number };
export interface UpdateLine {
    key: string; title: string; /** Who gets it. */ who: 'centre' | 'vendor'; words: string; back: string; since: string; care: boolean; /** What a lawyer has to say yes to first. */ law?: string | null; state: 'ready' | 'running' | 'paused' | 'back' | 'done'; percent: number; why: string | null; since_step: string | null;
    has: number; of: number; next: number | null; waves: number[]; /** Why the next wave has to wait. */ stops: string | null;
    health: { verdict: 'good' | 'wait' | 'ask' | 'bad'; words: string; with: Counts; without: Counts; wrong: number; good: number; enough: number } | null;
}
const states: Record<UpdateLine['state'], [Area, LucideIcon, string]> = { ready: ['centres', CircleDashed, 'Ready to start'], running: ['money', Play, 'On its way'], paused: ['day', Pause, 'Paused'], back: ['store', Undo2, 'Taken back'], done: ['control', Check, 'Finished'] };
const verdicts: Record<NonNullable<UpdateLine['health']>['verdict'], [Area, LucideIcon, string]> = { good: ['money', Check, 'Looks good'], wait: ['centres', Hourglass, 'Not enough use yet'], ask: ['day', TriangleAlert, 'Needs a look'], bad: ['store', TriangleAlert, 'Makes errors'] };
export function UpdatePill({ u }: { u: UpdateLine }) { const [area, icon, words] = states[u.state]; return <Pill area={area} icon={icon}>{words}</Pill>; }
export function HealthPill({ u }: { u: UpdateLine }) { if (!u.health || !['running', 'paused'].includes(u.state)) return null; const [area, icon, words] = verdicts[u.health.verdict]; return <Pill area={area} icon={icon}>{words}</Pill>; }

/** First centres, 10%, 50%, all. */
export function Waves({ u }: { u: UpdateLine }) {
    const steps = [0, ...u.waves];
    const on = u.state === 'done' ? steps.length : u.state === 'ready' || u.state === 'back' ? -1 : steps.indexOf(u.percent);
    return (
        <ol aria-label="Waves" className="grid grid-cols-4 gap-1.5">{steps.map((s, i) => (
            <li key={s} aria-current={i === on ? 'step' : undefined}><span aria-hidden className={`block h-2 rounded-full ${i <= on ? 'bg-k' : 'bg-line'}`} /><span className={i === on ? 'font-bold' : 'text-mute'}>{s === 0 ? 'First' : s === 100 ? 'All' : `${s}%`}</span>{i < on && <span className="sr-only">, done</span>}</li>
        ))}</ol>
    );
}

export type Pace = 'first' | 'normal' | 'last';
export const paces: [Pace, string, string][] = [['first', 'Early', 'You help us to find mistakes'], ['normal', 'With most others', 'After the first ones have tried them'], ['last', 'As one of the last', 'When all others have them']];
