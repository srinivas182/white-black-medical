import type { WardCan } from '@bwm/domain/wards';
import { router } from '@inertiajs/react';
import { BedDouble, CalendarDays, Settings2, UserPlus } from 'lucide-react';
import { Button } from './ui';

/** The way between the pages of the beds. */
export function BedTabs({ at, can }: { at: 'board' | 'ask' | 'plan' | 'setup'; can: WardCan }) {
    const all = [['board', 'Beds', BedDouble, '/centre/beds', true], ['ask', 'Ask for a bed', UserPlus, '/centre/beds/ask', can.ask], ['plan', 'Who works', CalendarDays, '/centre/beds/plan', true], ['setup', 'Wards and shifts', Settings2, '/centre/beds/setup', can.setup]] as const;
    return <nav aria-label="Beds" className="mb-4 flex flex-wrap gap-2.5">{all.filter((x) => x[4] && x[0] !== at).map(([k, label, icon, path]) => <Button key={k} quiet icon={icon} className="!min-h-11" onClick={() => router.visit(path)}>{label}</Button>)}</nav>;
}
