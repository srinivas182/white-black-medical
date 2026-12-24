import type { Relation } from '@bwm/api';
import type { Area } from '@bwm/design';
import { Baby, HeartHandshake, UserPlus, UserRound, Users, type LucideIcon } from '@bwm/mobile/icons';

export const relations: Record<Relation, { title: string; icon: LucideIcon; area: Area }> = {
    self: { title: 'Me', icon: UserRound, area: 'centres' },
    child: { title: 'My child', icon: Baby, area: 'support' },
    parent: { title: 'My parent', icon: HeartHandshake, area: 'store' },
    partner: { title: 'My partner', icon: Users, area: 'control' },
    other: { title: 'Someone else', icon: UserPlus, area: 'setup' },
};
