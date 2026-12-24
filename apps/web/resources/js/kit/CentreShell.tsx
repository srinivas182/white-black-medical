import { router } from '@inertiajs/react';
import { CalendarDays, HeartPulse, History, ListOrdered, MessageSquareText, Package, ReceiptText, Settings, Store, Sun, TrendingUp, Users, Wallet } from 'lucide-react';
import type { ReactNode } from 'react';
import { useMessage, type CentreFrame } from './page';
import { Shell, type MenuItem } from './Shell';
import { Notice } from './ui';

type Key = 'home' | 'queue' | 'diary' | 'patients' | 'bills' | 'income' | 'prices' | 'store' | 'team' | 'activity' | 'messages' | 'package' | 'settings';
const paths: Record<Key, string> = { home: '/centre', queue: '/centre/queue', diary: '/centre/diary', patients: '/centre/patients', bills: '/centre/bills', income: '/centre/income', prices: '/centre/prices', store: '/centre/store', team: '/centre/team', activity: '/centre/activity', messages: '/centre/messages', package: '/centre/package', settings: '/centre/settings' };
const help = [
    { question: 'A menu is missing', answer: 'It may not be in your package. The owner can add it: Settings, Package and invoices.' },
    { question: 'Somebody cannot wait', answer: 'Open Queue and tap Urgent next to the person. Say in a few words why. They go first.' },
    { question: 'No free times show', answer: 'The owner or practice manager sets the working hours: Diary, Hours and rooms.' },
    { question: 'There is a mistake on a bill', answer: 'A finished bill never changes. The owner or practice manager opens it and taps Cancel this bill. Then make a new one.' },
    { question: 'The patient has no ID with them', answer: 'Choose "No ID now". Name and birth date are enough. Add the number at the next visit.' },
    { question: 'How do I add someone?', answer: 'Open Team, tap Invite, type the name and phone number, and choose the role.' },
    { question: 'Someone left. What now?', answer: 'Open Team and tap Stop access. It ends at once on every device. The log stays.' },
    { question: 'Who sells in the store?', answer: 'Outside companies. We checked each one and its licences. You will pay them directly, not us.' },
    { question: 'Can HQ see our records?', answer: 'No. HQ sees the name and package of your centre, nothing inside.' },
];

/** The frame for everyone who works in a centre. The menu shows only what the role may do. */
export function CentreShell({ at, title, frame, children }: { at: Key; title: string; frame: CentreFrame; children: ReactNode }) {
    const menu: MenuItem<Key>[] = [
        { key: 'home', label: 'My day', icon: Sun, area: 'centres' },
        ...(frame.can.queue ? [{ key: 'queue', label: 'Queue', icon: ListOrdered, area: 'support' } as const] : []),
        ...(frame.can.diary ? [{ key: 'diary', label: 'Diary', icon: CalendarDays, area: 'control' } as const] : []),
        ...(frame.can.patients ? [{ key: 'patients', label: 'Patients', icon: HeartPulse, area: 'store' } as const] : []),
        ...(frame.can.bills ? [{ key: 'bills', label: 'Bills', icon: ReceiptText, area: 'day' } as const] : []),
        ...(frame.can.income ? [{ key: 'income', label: 'Income', icon: TrendingUp, area: 'centres' } as const] : []),
        { key: 'prices', label: 'Prices', icon: Wallet, area: 'money' },
        ...(frame.can.store ? [{ key: 'store', label: 'Store', icon: Store, area: 'store' } as const] : []),
        ...(frame.can.team ? [{ key: 'team', label: 'Team', icon: Users, area: 'support' } as const] : []),
        ...(frame.can.activity ? [{ key: 'activity', label: 'Activity', icon: History, area: 'control' } as const] : []),
        ...(frame.can.messages ? [{ key: 'messages', label: 'Messages', icon: MessageSquareText, area: 'support' } as const] : []),
        ...(frame.can.package && !frame.can.connect ? [{ key: 'package', label: 'Package', icon: Package, area: 'setup' } as const] : []),
        ...(frame.can.connect ? [{ key: 'settings', label: 'Settings', icon: Settings, area: 'setup' } as const] : []),
    ];
    return (
        <Shell brand={frame.centre.name} look={frame.look} menu={menu} at={at} go={(k) => router.visit(paths[k])} title={title} under={frame.me.roles.join(', ')} place={frame.centre.name} person={frame.me.name} help={help}>
            <Notice message={useMessage()} />
            {children}
        </Shell>
    );
}
