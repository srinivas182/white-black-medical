import { say, t } from '@bwm/domain/words';
import { answers } from '@bwm/domain/help';
import type { VisitState } from '@bwm/domain/visit';
import { router } from '@inertiajs/react';
import { CalendarDays, HeartPulse, House, ShieldCheck, UserPlus } from 'lucide-react';
import type { ReactNode } from 'react';
import { useMessage } from './page';
import { Shell, type MenuItem } from './Shell';
import { Unclear } from './Unclear';
import { Notice } from './ui';

export type MyKey = 'home' | 'visits' | 'passport' | 'add' | 'privacy';
export const myPaths: Record<MyKey, string> = { home: '/me', visits: '/me/visits', passport: '/me/passport', add: '/me?add', privacy: '/me/privacy' };
export const myMenu: MenuItem<MyKey>[] = [
    { key: 'home', label: 'Home', icon: House, area: 'day' },
    { key: 'visits', label: 'Visits', icon: CalendarDays, area: 'centres' },
    { key: 'passport', label: 'Passport', icon: HeartPulse, area: 'store' },
    { key: 'add', label: 'Add', icon: UserPlus, area: 'support' },
    { key: 'privacy', label: 'Privacy', icon: ShieldCheck, area: 'control' },
];
export const myHelp = answers.me;
export const myHelpAt = '/me/help';

export interface MyVisit { id: string; link: string; centre: string; centreId: string; who: string; whoId: string; staff: string; service: string; day: string; time: string; minutes: number; state: VisitState; ahead: boolean; /** Seen from home. */ video: boolean }

/** Thu 7 Jan */
export const shortDay = (iso: string): string => new Date(`${iso}T12:00:00Z`).toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'UTC' }).replace(',', '').split(' ').map(say).join(' ');

/** The frame for the pages of a patient. */
export function MyShell({ at, title, under, person = t`You`, children }: { at: MyKey | 'help'; title: string; under: string; person?: string; children: ReactNode }) {
    return <Shell ask="me" menu={myMenu} at={at as MyKey} go={(k) => router.visit(myPaths[k])} person={person} help={myHelp} askAt={myHelpAt} title={title} under={under}><Notice message={useMessage()} />{children}<Unclear /></Shell>;
}

/** Help that cannot wait never starts with a form. */
export function Emergency({ numbers, writing }: { numbers: { title: string; number: string }[]; /** Beside a question, not a booking. */ writing?: boolean }) {
    return <p className="mb-4 rounded-2xl bg-[#fde7ea] p-3.5">{writing ? t`Is it an emergency? Do not write, call now:` : t`Is it an emergency? Do not book, call now:`}{' '}{numbers.map((n) => <a key={n.number} href={`tel:${n.number}`} className="mr-4 inline-flex min-h-11 items-center gap-1.5 font-bold underline underline-offset-4">{say(n.title)} {n.number}</a>)}</p>;
}
