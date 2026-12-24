import type { Area } from '@bwm/design';
import { CalendarDays, Check, HeartPulse, Stethoscope, UserRound, Wallet, type LucideIcon } from 'lucide-react';
import { stageLabel, type Stage } from '@/visit/visit';
import { Pill } from './ui';

const look: Record<Stage, [Area, LucideIcon]> = {
    booked: ['support', CalendarDays],
    arrived: ['store', HeartPulse],
    ready: ['control', Stethoscope],
    'with-doctor': ['centres', UserRound],
    'to-pay': ['money', Wallet],
    done: ['day', Check],
};

export function StagePill({ stage }: { stage: Stage }) {
    const [area, icon] = look[stage];
    return <Pill area={area} icon={icon}>{stageLabel(stage)}</Pill>;
}
