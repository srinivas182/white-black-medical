import { answers } from '@bwm/domain/help';
import { router } from '@inertiajs/react';
import { BookOpenCheck, MessageCircleQuestionMark, PhoneCall, Copy, Megaphone, HeartHandshake, Handshake, FlaskConical, PlugZap, Waypoints, Building2, DoorOpen, Globe, GraduationCap, Hammer, PackageCheck, PanelsTopLeft, Inbox, Languages, LibraryBig, LifeBuoy, LockKeyhole, Milestone, ScanEye, MessageSquareText, Package, Plus, ReceiptText, Rocket, Settings, ShieldCheck, Siren, Smartphone, Sprout, Store, TrendingUp, Truck } from 'lucide-react';
import type { ReactNode } from 'react';
import { useMessage } from './page';
import { Shell, type MenuGroup, type MenuItem } from './Shell';
import { Notice } from './ui';

export interface HqFrame { me: { name: string; role: string }; mayOpen: boolean; mayWatch: boolean; openAlarms: number; openReview: number; openLaunch: number; openTraining: number; openFixes: number; mayWords: boolean; /** What centres lend and nobody has read yet. Null: not here. */ library: number | null; /** Companies that bring centres. */ partners?: boolean; /** People who tell others about us. */ agents?: boolean; /** The public website. */ maySite: boolean; openSite: number; /** Null: not for this person. */ openLeads: number | null; openStarts: number; maySeeRequests: boolean; maySet: boolean; maySeeInvoices: boolean; mayStore: boolean; mayHelp: boolean; openHelp: number; openRequests: number; openStore: number; maySafety: boolean; openSafety: number; mayProtect: boolean; openProtect: number; mayMove: boolean; openLate: number; mayUpdate: boolean; openUpdates: number; mayTrends: boolean; mayCountries: boolean }
type Key = 'leads' | 'questions' | 'integrations' | 'website' | 'agents' | 'partners' | 'library' | 'review' | 'site' | 'countries' | 'exchange' | 'links' | 'watch' | 'first' | 'training' | 'fixes' | 'launch' | 'starts' | 'help' | 'requests' | 'list' | 'new' | 'packages' | 'invoices' | 'store' | 'late' | 'updates' | 'trends' | 'safety' | 'protection' | 'messages' | 'settings' | 'words' | 'tests' | 'results' | 'hospital' | 'wards' | 'care';
const paths: Record<Key, string> = { leads: '/hq/leads', questions: '/hq/questions', integrations: '/hq/integrations', website: '/hq/website', partners: '/hq/partners', agents: '/hq/agents', library: '/hq/library', review: '/hq/safety-review', site: '/hq/second-site', countries: '/hq/countries', exchange: '/hq/exchange', links: '/hq/claims-links', watch: '/hq/on-call', first: '/hq/first-orders', training: '/hq/training', fixes: '/hq/fixes', launch: '/hq/launch', starts: '/hq/starts', help: '/hq/help', words: '/hq/words', tests: '/hq/test-words', results: '/hq/results', hospital: '/hq/hospital-app', wards: '/hq/ward-by-ward', care: '/hq/hospitals', requests: '/hq/requests', list: '/hq', new: '/hq?new=1', packages: '/hq/packages', invoices: '/hq/invoices', store: '/hq/store', late: '/hq/late', updates: '/hq/updates', trends: '/hq/trends', safety: '/hq/safety', protection: '/hq/protection', messages: '/hq/messages', settings: '/hq/settings' };

/** Long menus are read in groups. The order here is the order on the screen. */
const groups: MenuGroup<Key>[] = [
    { title: 'Customers', keys: ['leads', 'requests', 'list', 'new'] },
    { title: 'New centres', keys: ['starts', 'training', 'wards', 'launch', 'partners', 'agents'] },
    { title: 'Money', keys: ['invoices', 'packages'] },
    { title: 'Help for centres', keys: ['help', 'care', 'fixes', 'library'] },
    { title: 'Shop', keys: ['store', 'first', 'late'] },
    { title: 'Website and words', keys: ['website', 'questions', 'countries', 'words', 'tests', 'results', 'hospital'] },
    { title: 'Privacy, risks', keys: ['safety', 'review', 'protection'] },
    { title: 'System', keys: ['watch', 'site', 'updates', 'trends'] },
    { title: 'Set-up', keys: ['integrations', 'links', 'exchange', 'messages', 'settings'] },
];

/** The frame of HQ. A page can handle a menu step itself with go. */
export function HqShell({ at, title, frame, go, children }: { at: Key; title: string; frame: HqFrame; go?: (key: Key) => boolean; children: ReactNode }) {
    const menu: MenuItem<Key>[] = [
        ...(frame.openLeads != null ? [{ key: 'leads', label: 'Leads', icon: PhoneCall, area: 'centres', count: frame.openLeads } as const] : []),
        ...(frame.maySeeRequests ? [{ key: 'requests', label: 'Requests', icon: Inbox, area: 'store', count: frame.openRequests } as const] : []),
        { key: 'list', label: 'Centres', icon: Building2, area: 'centres' },
        ...(frame.mayOpen ? [{ key: 'starts', label: 'First steps', icon: Sprout, area: 'day', count: frame.openStarts } as const] : []),
        ...(frame.mayOpen ? [{ key: 'training', label: 'Training', icon: GraduationCap, area: 'centres', count: frame.openTraining } as const] : []),
        ...(frame.mayOpen ? [{ key: 'wards', label: 'Ward by ward', icon: Milestone, area: 'money' } as const] : []),
        ...(frame.mayOpen ? [{ key: 'launch', label: 'Launch', icon: DoorOpen, area: 'support', count: frame.openLaunch } as const] : []),
        ...(frame.mayOpen ? [{ key: 'new', label: 'New', icon: Plus, area: 'control' } as const] : []),
        ...(frame.maySeeInvoices ? [{ key: 'invoices', label: 'Invoices', icon: ReceiptText, area: 'money' } as const, { key: 'packages', label: 'Packages', icon: Package, area: 'day' } as const] : []),
        ...(frame.maySite ? [{ key: 'website', label: 'Website', icon: PanelsTopLeft, area: 'support', count: frame.openSite } as const, { key: 'questions', label: 'Questions', icon: MessageCircleQuestionMark, area: 'money' } as const] : []),
        ...(frame.mayHelp ? [{ key: 'help', label: 'Help', icon: LifeBuoy, area: 'support', count: frame.openHelp } as const, { key: 'care', label: 'Hospitals', icon: HeartHandshake, area: 'day' } as const, { key: 'fixes', label: 'Fixes', icon: Hammer, area: 'money', count: frame.openFixes } as const] : []),
        ...(frame.library != null ? [{ key: 'library', label: 'Library', icon: LibraryBig, area: 'centres', count: frame.library } as const] : []),
        ...(frame.partners ? [{ key: 'partners', label: 'Partners', icon: Handshake, area: 'store' } as const] : []),
        ...(frame.agents ? [{ key: 'agents', label: 'Agents', icon: Megaphone, area: 'store' } as const] : []),
        ...(frame.mayStore ? [{ key: 'store', label: 'Store', icon: Store, area: 'store', count: frame.openStore } as const] : []),
        ...(frame.mayStore || frame.mayMove ? [{ key: 'first', label: 'First orders', icon: PackageCheck, area: 'money' } as const] : []),
        ...(frame.mayMove ? [{ key: 'late', label: 'Late orders', icon: Truck, area: 'day', count: frame.openLate } as const] : []),
        ...(frame.mayWatch ? [{ key: 'watch', label: 'On call', icon: Siren, area: 'store', count: frame.openAlarms } as const, { key: 'site', label: 'Second site', icon: Copy, area: 'money' } as const] : []),
        ...(frame.mayWatch ? [{ key: 'links', label: 'Claims links', icon: PlugZap, area: 'support' } as const, { key: 'exchange', label: 'Data exchange', icon: Waypoints, area: 'setup' } as const] : []),
        ...(frame.mayTrends ? [{ key: 'trends', label: 'Trends', icon: TrendingUp, area: 'support' } as const] : []),
        ...(frame.maySafety ? [{ key: 'safety', label: 'Safety', icon: ShieldCheck, area: 'control', count: frame.openSafety } as const] : []),
        ...(frame.maySafety ? [{ key: 'review', label: 'Safety review', icon: ScanEye, area: 'control', count: frame.openReview } as const] : []),
        ...(frame.mayProtect ? [{ key: 'protection', label: 'Protection', icon: LockKeyhole, area: 'support', count: frame.openProtect } as const] : []),
        ...(frame.mayCountries ? [{ key: 'countries', label: 'Countries', icon: Globe, area: 'centres' } as const] : []),
        ...(frame.mayWords || frame.mayUpdate ? [{ key: 'results', label: 'Results', icon: FlaskConical, area: 'setup' } as const, { key: 'hospital', label: 'Hospital app', icon: Smartphone, area: 'centres' } as const] : []),
        ...(frame.mayWords ? [{ key: 'words', label: 'Languages', icon: Languages, area: 'day' } as const, { key: 'tests', label: 'Words about tests', icon: BookOpenCheck, area: 'money' } as const] : []),
        ...(frame.mayUpdate ? [{ key: 'updates', label: 'Updates', icon: Rocket, area: 'money', count: frame.openUpdates } as const] : []),
        ...(frame.maySet ? [{ key: 'messages', label: 'Messages', icon: MessageSquareText, area: 'support' } as const, { key: 'integrations', label: 'Integrations', icon: PlugZap, area: 'day' } as const, { key: 'settings', label: 'Settings', icon: Settings, area: 'setup' } as const] : []),
    ];
    return (
        <Shell ask="hq" menu={menu} groups={groups} at={at} go={(k) => { if (!go?.(k)) router.visit(paths[k]); }} person={frame.me.name} help={answers.hq} title={title} under={frame.me.role} place="HQ">
            <Notice message={useMessage()} />
            {children}
        </Shell>
    );
}
