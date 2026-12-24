import { router } from '@inertiajs/react';
import { Building2, Inbox, MessageSquareText, Plus, Settings } from 'lucide-react';
import type { ReactNode } from 'react';
import { useMessage } from './page';
import { Shell, type MenuItem } from './Shell';
import { Notice } from './ui';

export interface HqFrame { me: { name: string; role: string }; mayOpen: boolean; maySeeRequests: boolean; maySet: boolean; openRequests: number }
type Key = 'requests' | 'list' | 'new' | 'messages' | 'settings';
const paths: Record<Key, string> = { requests: '/hq/requests', list: '/hq', new: '/hq?new=1', messages: '/hq/messages', settings: '/hq/settings' };
const help = [
    { question: 'What do I check before a yes?', answer: 'The practice number in the official register, the person by phone on a number you found yourself, and the signed agreement.' },
    { question: 'The owner came too late', answer: 'An invitation works for 7 days. Open Centres and tap Invite again.' },
    { question: 'Can I look inside a centre?', answer: 'No. HQ sees the name, the package, the date, and if somebody has come in.' },
    { question: 'What is a cell?', answer: 'A cell holds about 1,000 centres on their own servers. A problem in one cell does not touch the others.' },
];

/** The frame of HQ. A page can handle a menu step itself with go. */
export function HqShell({ at, title, frame, go, children }: { at: Key; title: string; frame: HqFrame; go?: (key: Key) => boolean; children: ReactNode }) {
    const menu: MenuItem<Key>[] = [
        ...(frame.maySeeRequests ? [{ key: 'requests', label: 'Requests', icon: Inbox, area: 'store', count: frame.openRequests } as const] : []),
        { key: 'list', label: 'Centres', icon: Building2, area: 'centres' },
        ...(frame.mayOpen ? [{ key: 'new', label: 'New', icon: Plus, area: 'control' } as const] : []),
        ...(frame.maySet ? [{ key: 'messages', label: 'Messages', icon: MessageSquareText, area: 'support' } as const, { key: 'settings', label: 'Settings', icon: Settings, area: 'setup' } as const] : []),
    ];
    return (
        <Shell menu={menu} at={at} go={(k) => { if (!go?.(k)) router.visit(paths[k]); }} person={frame.me.name} help={help} title={title} under={frame.me.role} place="HQ">
            <Notice message={useMessage()} />
            {children}
        </Shell>
    );
}
