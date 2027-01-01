import { router } from '@inertiajs/react';
import { Building2, Check, ChevronRight, Landmark, MapPin, Package, MessageSquareText, Palette, Percent, PlugZap, Waypoints, type LucideIcon } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { ConnectionCards, works, type ConnectionKind } from '@/kit/ConnectionCards';
import { MoneyChanges, type MoneyChange } from '@/kit/MoneyChanges';
import type { CentreFrame } from '@/kit/page';
import { Card, Choice, IconBox } from '@/kit/ui';
import { paces, type Pace } from '@/kit/updates';

type Row = [LucideIcon, string, string, string];
const Links = ({ of }: { of: Row[] }) => <ul className="grid gap-2.5 lg:grid-cols-2">{of.map(([icon, title, note, to]) => <li key={title}><button type="button" onClick={() => router.visit(to)} className="flex min-h-16 w-full items-center gap-3 rounded-2xl bg-k-tint p-3 text-left"><IconBox icon={icon} size={36} /><span className="flex-1"><b className="font-head text-lg">{title}</b><span className="block text-mute">{note}</span></span><ChevronRight aria-hidden className="text-k" /></button></li>)}</ul>;

export default function Settings({ part, connections, ready, changes, pace, ...frame }: CentreFrame & { /** Two pages of the menu. */ part: 'integrations' | 'settings'; pace: Pace; connections: ConnectionKind[]; ready: { address: boolean; bank: boolean; vat: boolean }; changes: MoneyChange[] }) {
    const count = connections.filter((c) => works(c) || (!c.connected && c.shared)).length;
    const more: Row[] = [
        [MapPin, 'Address and discount limit', ready.address ? 'Address is filled in' : 'Address is missing', '/centre/bills?settings=1'],
        [Landmark, 'Your bank details on bills', ready.bank ? 'Filled in' : 'Not on your bills yet', '/centre/bills?settings=1'],
        [Package, 'Package and invoices', 'What you have, and add-ons', '/centre/package'],
        [Percent, 'VAT', ready.vat ? 'Registered' : 'Not registered', '/centre/prices'],
    ];
    const own: typeof more = [
        [Building2, 'Company on our invoices to you', 'Legal name, address and VAT number', '/centre/package'],
        [Palette, 'Logo, name and colour', frame.look.logo ? 'Your logo is there' : 'No logo yet', '/centre/settings/look'],
        [MessageSquareText, 'Own message texts', 'Your words for SMS to patients', '/centre/settings/texts'],
    ];
    if (part === 'integrations') {
        return (
            <CentreShell at="integrations" title="Integrations" frame={frame}>
                <section className="hero flex items-center gap-4 rounded-3xl p-5 lg:p-7">
                    <IconBox icon={count === connections.length ? Check : PlugZap} />
                    <div><h2 className="text-3xl">{count} of {connections.length} connections work</h2><p className="mt-1 text-lg">Your own accounts, in your own name. You can change them at any time.</p></div>
                </section>
                <MoneyChanges changes={changes} />
                <h2 className="mt-6 mb-3 text-2xl">Connections</h2>
                <ConnectionCards connections={connections} base="/centre/settings" />
                {frame.new.includes('exchange') && <Card title="Other systems" note="They read here. You decide who, and each patient decides too" className="mt-4"><Links of={[[Waypoints, 'Systems that read here', 'Let one in, stop it, and see each time it read', '/centre/exchange']]} /></Card>}
            </CentreShell>
        );
    }
    return (
        <CentreShell at="settings" title="Settings" frame={frame}>
            <MoneyChanges changes={changes} />
            <Card title="Your look and words"><Links of={own} /></Card>
            <Card title="New functions" note="We give them to a few centres first. When do you want them?" className="mt-4">
                <div role="group" aria-label="When do you get new functions?" className="grid gap-2.5 lg:grid-cols-3">{paces.map(([key, title, note]) => <Choice key={key} on={pace === key} title={title} note={note} onPick={() => pace !== key && router.put('/centre/settings/news', { pace: key }, { preserveScroll: true })} />)}</div>
            </Card>
            <Card title="Bills and money" className="mt-4">
                <Links of={more} />
            </Card>
        </CentreShell>
    );
}
