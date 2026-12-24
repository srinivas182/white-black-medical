import type { Area } from '@bwm/design';
import { router } from '@inertiajs/react';
import { BadgeCheck, Building, Clock, EyeOff, Package, PencilLine, ScrollText, Store, Users, X, type LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { useMessage } from './page';
import { Shell, type MenuItem } from './Shell';
import { Notice, Pill } from './ui';

export type VendorStage = 'new' | 'active' | 'paused' | 'refused';
export interface VendorFrame { shop: { id: string; name: string; stage: VendorStage; reason: string | null }; me: { id: string; name: string; role: string; admin: boolean } }
export interface LicenceLine { id: string; kind: string; title: string; number: string; ends: string; left: number; state: 'waiting' | 'refused' | 'good' | 'soon' | 'ended' | 'old'; reason: string | null }
export interface ProductLine { id: string; number: number; name: string; brand: string; unit: string; group: string; price: number; photo: string | null; stock: 'here' | 'order'; days: number; stage: 'draft' | 'waiting' | 'approved' | 'refused'; reason: string | null; state: 'open' | 'new' | 'off' | 'closed' | 'licence' }

type Key = 'home' | 'products' | 'licences' | 'team' | 'company';
const paths: Record<Key, string> = { home: '/vendor', products: '/vendor/products', licences: '/vendor/licences', team: '/vendor/team', company: '/vendor/company' };
const help = [
    { question: 'Why do centres not see my product?', answer: 'Open Products. Under each one stands why: not sent yet, waiting for our yes, or a licence is missing or has ended.' },
    { question: 'Can I change the price?', answer: 'Yes, at any time. Open the product and change price and stock. It counts at once.' },
    { question: 'Can I change words and photos?', answer: 'Yes. Centres see the old ones until we say yes to the new ones.' },
    { question: 'Who pays me?', answer: 'The centre pays you directly, into your own account. We take nothing of it.' },
    { question: 'Which class is my product?', answer: 'It is on the papers of the maker. If you are not sure, ask the maker. Do not guess.' },
];

/** The frame of a vendor. */
export function VendorShell({ at, title, frame, children }: { at: Key; title: string; frame: VendorFrame; children: ReactNode }) {
    const menu: MenuItem<Key>[] = [
        { key: 'home', label: 'My shop', icon: Store, area: 'store' }, { key: 'products', label: 'Products', icon: Package, area: 'centres' }, { key: 'licences', label: 'Licences', icon: ScrollText, area: 'money' },
        ...(frame.me.admin ? [{ key: 'team', label: 'Team', icon: Users, area: 'support' } as const] : []), { key: 'company', label: 'Company', icon: Building, area: 'setup' },
    ];
    return (
        <Shell brand={frame.shop.name} menu={menu} at={at} go={(k) => router.visit(paths[k])} person={frame.me.name} help={help} title={title} under={frame.me.role} place={frame.shop.name}>
            <Notice message={useMessage()} />
            {children}
        </Shell>
    );
}

const states: Record<string, [Area, LucideIcon, string]> = {
    open: ['money', BadgeCheck, 'In the store'], draft: ['setup', PencilLine, 'Not sent yet'], waiting: ['day', Clock, 'We are checking it'], refused: ['support', X, 'Please correct'], off: ['control', EyeOff, 'You took it out'], closed: ['day', Clock, 'Waits for your shop'], licence: ['support', ScrollText, 'Licence is missing'], change: ['day', Clock, 'Change waits'],
};
/** Where a product stands, in one or two words. */
export function ProductState({ p }: { p: Pick<ProductLine, 'stage' | 'state'> }) {
    const keys = [p.state === 'new' ? null : p.state, p.state === 'new' || p.stage === 'refused' ? p.stage : p.stage === 'waiting' ? 'change' : p.stage === 'draft' ? 'draft' : null].filter((k): k is string => k !== null);
    return <span className="flex flex-wrap gap-1.5">{keys.map((k) => { const [area, icon, words] = states[k]!; return <Pill key={k} area={area} icon={icon}>{words}</Pill>; })}</span>;
}

const licenceStates: Record<LicenceLine['state'], [Area, LucideIcon, string]> = { waiting: ['day', Clock, 'We look it up'], refused: ['support', X, 'Not good'], good: ['money', BadgeCheck, 'Good'], soon: ['store', Clock, 'Ends soon'], ended: ['support', X, 'Ended'], old: ['setup', Clock, 'Replaced'] };
export function LicencePill({ state }: { state: LicenceLine['state'] }) {
    const [area, icon, words] = licenceStates[state];
    return <Pill area={area} icon={icon}>{words}</Pill>;
}
export const leftWords = (left: number): string => (left < 0 ? `Ended ${-left} ${left === -1 ? 'day' : 'days'} ago` : left === 0 ? 'Today is the last day' : `${left} ${left === 1 ? 'day' : 'days'} left`);
