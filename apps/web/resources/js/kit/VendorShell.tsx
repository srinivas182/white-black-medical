import type { Area } from '@bwm/design';
import { answers } from '@bwm/domain/help';
import { router } from '@inertiajs/react';
import { BadgeCheck, BadgePercent, Building, ClipboardList, Clock, EyeOff, Package, PackageCheck, PencilLine, ReceiptText, RotateCcw, ScrollText, Store, Truck, Users, Wallet, Warehouse, Wrench, X, type LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { useMessage } from './page';
import { Shell, type MenuItem } from './Shell';
import { Notice, Pill } from './ui';

export type VendorStage = 'new' | 'active' | 'paused' | 'refused';
export interface VendorFrame { /** New functions that this vendor has. */ new: string[]; shop: { id: string; name: string; stage: VendorStage; reason: string | null }; me: { id: string; name: string; role: string; /** Key of the role. */ key: string; admin: boolean; /** Only for people of one branch. */ branch: { id: string; name: string } | null } }
export interface LicenceLine { id: string; kind: string; title: string; number: string; ends: string; left: number; state: 'waiting' | 'refused' | 'good' | 'soon' | 'ended' | 'old'; reason: string | null }
export interface ProductLine { id: string; number: number; name: string; brand: string; unit: string; group: string; price: number; photo: string | null; stock: 'here' | 'order'; days: number; stage: 'draft' | 'waiting' | 'approved' | 'refused'; reason: string | null; state: 'open' | 'new' | 'off' | 'closed' | 'licence' }

type Key = 'used' | 'package' | 'service' | 'returns' | 'quotes' | 'home' | 'deliveries' | 'branches' | 'orders' | 'products' | 'licences' | 'money' | 'team' | 'company';
const paths: Record<Key, string> = { used: '/vendor/used', home: '/vendor', package: '/vendor/package', service: '/vendor/service', returns: '/vendor/returns', quotes: '/vendor/quotes', orders: '/vendor/orders', branches: '/vendor/branches', deliveries: '/vendor/deliveries', money: '/vendor/money', products: '/vendor/products', licences: '/vendor/licences', team: '/vendor/team', company: '/vendor/company' };

/** The frame of a vendor. */
export function VendorShell({ at, title, frame, children }: { at: Key | 'help'; title: string; frame: VendorFrame; children: ReactNode }) {
    const branch = frame.me.branch;
    const drives: MenuItem<Key>[] = frame.new.includes('delivery-app') ? [{ key: 'deliveries', label: 'Deliveries', icon: Truck, area: 'centres' }] : [];
    const after = frame.new.includes('after-sale');
    const service: MenuItem<Key>[] = after ? [{ key: 'service', label: 'Service', icon: Wrench, area: 'money' }] : [];
    const goods: MenuItem<Key>[] = after ? [{ key: 'returns', label: 'Returns', icon: RotateCcw, area: 'support' }] : [];
    const quotes: MenuItem<Key>[] = after ? [{ key: 'quotes', label: 'Prices', icon: BadgePercent, area: 'store' }] : [];
    const used: MenuItem<Key>[] = frame.new.includes('used-goods') ? [{ key: 'used', label: 'Used', icon: PackageCheck, area: 'centres' }] : [];
    // People with one kind of work see only that. The server checks it too.
    const menu: MenuItem<Key>[] = frame.me.key === 'sales-agent' ? quotes : frame.me.key === 'returns-officer' ? [...service, ...goods] : branch ? [{ key: 'branches', label: 'My branch', icon: Warehouse, area: 'store' }, { key: 'orders', label: 'Orders', icon: ClipboardList, area: 'day' }, ...used, ...drives, ...service] : [
        { key: 'home', label: 'My shop', icon: Store, area: 'store' }, { key: 'orders', label: 'Orders', icon: ClipboardList, area: 'day' }, ...used, ...quotes, ...drives, ...service, ...goods, { key: 'branches', label: 'Branches', icon: Warehouse, area: 'support' }, { key: 'products', label: 'Products', icon: Package, area: 'centres' }, { key: 'licences', label: 'Licences', icon: ScrollText, area: 'money' },
        ...(frame.me.admin ? [{ key: 'money', label: 'Getting paid', icon: Wallet, area: 'control' } as const, ...(frame.new.includes('vendor-package') ? [{ key: 'package', label: 'Our package', icon: ReceiptText, area: 'day' } as const] : []), { key: 'team', label: 'Team', icon: Users, area: 'support' } as const] : []), { key: 'company', label: 'Company', icon: Building, area: 'setup' },
    ];
    return (
        <Shell ask="vendor" brand={frame.shop.name} menu={menu} at={at as Key} go={(k) => router.visit(branch && k === 'branches' ? `/vendor/branches/${branch.id}` : paths[k])} person={frame.me.name} help={answers.vendor} askAt="/vendor/help" title={title} under={frame.me.role} place={branch?.name ?? frame.shop.name}>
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
