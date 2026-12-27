import type { Area } from '@bwm/design';
import type { CellLine } from '@bwm/domain/watch';
import { Check, CircleAlert, Hourglass, PhoneOff, type LucideIcon } from 'lucide-react';
import { Pill } from './ui';

const looks: Record<CellLine['state'], [Area, LucideIcon, string]> = { works: ['money', Check, 'Works'], trouble: ['store', CircleAlert, 'Has an alarm'], silent: ['store', PhoneOff, 'Silent'], waiting: ['day', Hourglass, 'Never heard yet'] };
export function CellPill({ c }: { c: CellLine }) {
    const [area, icon, words] = looks[c.state];
    return <Pill area={area} icon={icon}>{words}</Pill>;
}
