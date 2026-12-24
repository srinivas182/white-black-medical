import type { Area } from '@bwm/design';
import { drawerStates, type DrawerState } from '@bwm/domain/drawer';
import { Check, Hourglass, MessageCircleQuestionMark, Vault, type LucideIcon } from 'lucide-react';
import { money } from './money';
import { Pill } from './ui';

export interface DrawerLine { id: string; person: string; state: DrawerState; float: number; openedDay: string; openedAt: string; day: string | null; total: number | null; difference: number | null; reason: string | null }

const looks: Record<DrawerState, [Area, LucideIcon]> = { open: ['centres', Vault], counted: ['store', MessageCircleQuestionMark], waiting: ['day', Hourglass], agreed: ['money', Check] };
export const DrawerPill = ({ state }: { state: DrawerState }) => <Pill area={looks[state][0]} icon={looks[state][1]}>{drawerStates[state]}</Pill>;
export const differs = (cents: number): string => (cents === 0 ? 'Right' : `${money(Math.abs(cents))} too ${cents < 0 ? 'little' : 'much'}`);
export const Difference = ({ cents }: { cents: number | null }) => (cents === null ? null : <Pill area={cents === 0 ? 'money' : 'store'}>{differs(cents)}</Pill>);
