import type { WardCan } from '@bwm/domain/wards';
import { router } from '@inertiajs/react';
import { BadgeCheck, Banknote, BedDouble, CalendarClock, CalendarDays, DoorOpen, Luggage, MessageCircleHeart, Printer, Settings2, Sparkles, Stethoscope, TriangleAlert, UserPlus } from 'lucide-react';
import { Button } from './ui';

/** The way between the pages of the beds. */
export function BedTabs({ at, can, ahead = false, admits = false, prices = false, board = true, access = false, clean = false, family = false, round = false, cases = false, paper = false }: { at: 'paper' | 'round' | 'cases' | 'board' | 'ask' | 'plan' | 'setup' | 'coming' | 'admissions' | 'prices' | 'access' | 'clean' | 'family'; can: Partial<WardCan> & Pick<WardCan, 'ask' | 'setup'>; /** People prepare at home here. */ ahead?: boolean; /** People are taken in here. */ admits?: boolean; /** Prices of a stay. */ prices?: boolean; /** Who opens patients of which ward. */ access?: boolean; /** The list for people who clean. */ clean?: boolean; /** News for the family. */ family?: boolean; /** The round of the doctor, and calls. */ round?: boolean; /** Days of the medical aid, and costs. */ cases?: boolean; /** The ward without network. */ paper?: boolean; /** Somebody who only works with prices sees no beds. */ board?: boolean }) {
    const all = [['board', 'Beds', BedDouble, '/centre/beds', board], ['round', 'Round and calls', Stethoscope, '/centre/beds/round', round], ['cases', 'Days and costs', CalendarClock, '/centre/beds/cases', cases], ['clean', 'Cleaning', Sparkles, '/centre/beds/clean', clean], ['coming', 'Who comes', Luggage, '/centre/beds/coming', ahead], ['admissions', 'Taking in', BadgeCheck, '/centre/beds/admissions', admits], ['prices', 'Prices of a stay', Banknote, '/centre/beds/prices', prices], ['ask', 'Ask for a bed', UserPlus, '/centre/beds/ask', can.ask], ['plan', 'Who works', CalendarDays, '/centre/beds/plan', board], ['family', 'Family news', MessageCircleHeart, '/centre/beds/family', family], ['paper', 'Without network', Printer, '/centre/beds/paper', paper], ['access', 'Who opens what', DoorOpen, '/centre/beds/access', access], ['setup', 'Wards and shifts', Settings2, '/centre/beds/setup', can.setup]] as const;
    return <nav aria-label="Beds" className="mb-4 flex flex-wrap gap-2.5">{all.filter((x) => x[4] && x[0] !== at).map(([k, label, icon, path]) => <Button key={k} quiet icon={icon} className="!min-h-11" onClick={() => router.visit(path)}>{label}</Button>)}</nav>;
}

/** When the page was last fresh. An old page says so loudly. */
export function FreshLine({ at, stale }: { at: string; stale: boolean }) {
    return stale ? <p role="alert" className="mt-2 flex items-center gap-2 font-semibold text-[#a3123f]"><TriangleAlert size={20} aria-hidden />This is from {at}. Nothing new comes in. Look at your internet.</p> : <p className="mt-2 text-mute">Fresh at {at}. It looks for news by itself.</p>;
}
