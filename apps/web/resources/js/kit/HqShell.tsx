import { router } from '@inertiajs/react';
import { Building2, Inbox, MessageSquareText, Package, Plus, ReceiptText, Settings, Store } from 'lucide-react';
import type { ReactNode } from 'react';
import { useMessage } from './page';
import { Shell, type MenuItem } from './Shell';
import { Notice } from './ui';

export interface HqFrame { me: { name: string; role: string }; mayOpen: boolean; maySeeRequests: boolean; maySet: boolean; maySeeInvoices: boolean; mayStore: boolean; openRequests: number; openStore: number }
type Key = 'requests' | 'list' | 'new' | 'packages' | 'invoices' | 'store' | 'messages' | 'settings';
const paths: Record<Key, string> = { requests: '/hq/requests', list: '/hq', new: '/hq?new=1', packages: '/hq/packages', invoices: '/hq/invoices', store: '/hq/store', messages: '/hq/messages', settings: '/hq/settings' };
const help = [
    { question: 'What do I check before a yes?', answer: 'The practice number in the official register, the person by phone on a number you found yourself, and the signed agreement.' },
    { question: 'The owner came too late', answer: 'An invitation works for 7 days. Open Centres and tap Invite again.' },
    { question: 'Can I look inside a centre?', answer: 'No. HQ sees the name, the package, the date, and if somebody has come in.' },
    { question: 'Do we earn from patients?', answer: 'No. We sell packages and add-ons. What a centre earns goes straight to the centre.' },
    { question: 'A vendor sells something unsafe', answer: 'Open Store, then the vendor, and tap Close for now. All its products are gone at once.' },
    { question: 'What is a cell?', answer: 'A cell holds about 1,000 centres on their own servers. A problem in one cell does not touch the others.' },
];

/** The frame of HQ. A page can handle a menu step itself with go. */
export function HqShell({ at, title, frame, go, children }: { at: Key; title: string; frame: HqFrame; go?: (key: Key) => boolean; children: ReactNode }) {
    const menu: MenuItem<Key>[] = [
        ...(frame.maySeeRequests ? [{ key: 'requests', label: 'Requests', icon: Inbox, area: 'store', count: frame.openRequests } as const] : []),
        { key: 'list', label: 'Centres', icon: Building2, area: 'centres' },
        ...(frame.mayOpen ? [{ key: 'new', label: 'New', icon: Plus, area: 'control' } as const] : []),
        ...(frame.maySeeInvoices ? [{ key: 'invoices', label: 'Invoices', icon: ReceiptText, area: 'money' } as const, { key: 'packages', label: 'Packages', icon: Package, area: 'day' } as const] : []),
        ...(frame.mayStore ? [{ key: 'store', label: 'Store', icon: Store, area: 'store', count: frame.openStore } as const] : []),
        ...(frame.maySet ? [{ key: 'messages', label: 'Messages', icon: MessageSquareText, area: 'support' } as const, { key: 'settings', label: 'Settings', icon: Settings, area: 'setup' } as const] : []),
    ];
    return (
        <Shell menu={menu} at={at} go={(k) => { if (!go?.(k)) router.visit(paths[k]); }} person={frame.me.name} help={help} title={title} under={frame.me.role} place="HQ">
            <Notice message={useMessage()} />
            {children}
        </Shell>
    );
}
