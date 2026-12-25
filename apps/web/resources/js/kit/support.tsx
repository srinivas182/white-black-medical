import type { Area } from '@bwm/design';
import { Check, Eye, Hourglass, X, type LucideIcon } from 'lucide-react';
import { Pill } from './ui';

/** HQ asked to look into a centre. */
export interface LookLine { id: string; who: string; areas: Record<string, string>; why: string; hours: number; state: 'asked' | 'open' | 'refused' | 'ended'; by: string | null; until: string | null; mine?: boolean }
export const hourWords = (n: number): string => `${n} ${n === 1 ? 'hour' : 'hours'}`;

const states: Record<LookLine['state'], [Area, LucideIcon, string]> = { asked: ['day', Hourglass, 'Waits for a yes'], open: ['support', Eye, 'Open now'], refused: ['store', X, 'The centre said no'], ended: ['money', Check, 'Ended'] };
export function LookPill({ state }: { state: LookLine['state'] }) { const [area, icon, words] = states[state]; return <Pill area={area} icon={icon}>{words}</Pill>; }
