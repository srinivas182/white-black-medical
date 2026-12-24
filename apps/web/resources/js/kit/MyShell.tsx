import type { VisitState } from '@bwm/domain/visit';
import { router } from '@inertiajs/react';
import { CalendarDays, HeartPulse, House, ShieldCheck, UserPlus } from 'lucide-react';
import type { ReactNode } from 'react';
import { useMessage } from './page';
import { Shell, type MenuItem } from './Shell';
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
export const myHelp = [
    { question: 'How do I book for my child?', answer: 'Add your child under Add. Then book a visit and choose the child under "Who is it for?".' },
    { question: 'I cannot move my visit', answer: 'It is too close to the visit, or the desk booked it. Call the centre. The number stands on the page of the visit.' },
    { question: 'An old visit is missing', answer: 'Ask the desk of your centre for a code and type it under Visits, "I have a code". They look at your ID first.' },
    { question: 'Who can see this?', answer: 'You see your visits. The centre sees its own visits only. What you write before a visit is for the doctor and nurse. Your passport is only for you.' },
    { question: 'Something from my centre is missing', answer: 'Ask the desk for a code and type it under Visits. For a child of 12 years or older, and for other adults, it stays private.' },
];

export interface MyVisit { id: string; link: string; centre: string; centreId: string; who: string; whoId: string; staff: string; service: string; day: string; time: string; minutes: number; state: VisitState; ahead: boolean }

/** Thu 7 Jan */
export const shortDay = (iso: string): string => new Date(`${iso}T12:00:00Z`).toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'UTC' }).replace(',', '');

/** The frame for the pages of a patient. */
export function MyShell({ at, title, under, person = 'You', children }: { at: MyKey; title: string; under: string; person?: string; children: ReactNode }) {
    return <Shell menu={myMenu} at={at} go={(k) => router.visit(myPaths[k])} person={person} help={myHelp} title={title} under={under}><Notice message={useMessage()} />{children}</Shell>;
}

/** Help that cannot wait never starts with a form. */
export function Emergency({ numbers }: { numbers: { title: string; number: string }[] }) {
    return <p className="mb-4 rounded-2xl bg-[#fde7ea] p-3.5">Is it an emergency? Do not book, call now: {numbers.map((n) => <a key={n.number} href={`tel:${n.number}`} className="mr-4 inline-flex min-h-11 items-center gap-1.5 font-bold underline underline-offset-4">{n.title} {n.number}</a>)}</p>;
}
