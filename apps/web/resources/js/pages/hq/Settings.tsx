import { launchHead, type LaunchDoor } from '@bwm/domain/launch';
import { router } from '@inertiajs/react';
import { Building, Flag, HeartPulse, PlugZap, Smartphone } from 'lucide-react';
import { ConnectionCards, works, type ConnectionKind } from '@/kit/ConnectionCards';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { Button, Card, IconBox } from '@/kit/ui';

/** Two pages of the menu: Integrations (services from outside) and Settings (our own things). */
export default function Settings({ part, connections, doors, ...frame }: HqFrame & { part: 'integrations' | 'settings'; connections: ConnectionKind[]; doors: LaunchDoor[] }) {
    const done = doors.reduce((n, d) => n + d.done, 0);
    const all = doors.reduce((n, d) => n + d.of, 0);
    const head = launchHead(doors);
    if (part === 'integrations') {
        const on = connections.filter(works).length;
        return (
            <HqShell at="integrations" title="Integrations" frame={frame}>
                <section className="hero flex items-center gap-4 rounded-3xl p-5 lg:p-7"><IconBox icon={PlugZap} /><div><h2 className="text-3xl">{on} of {connections.length} services work</h2><p className="mt-1 text-lg">SMS, WhatsApp, email and other services from outside. The keys are stored locked.</p></div></section>
                <h2 className="mt-6 mb-3 text-2xl">Services of HQ</h2>
                <ConnectionCards connections={connections} base="/hq/settings" canShare />
            </HqShell>
        );
    }
    return (
        <HqShell at="settings" title="Settings" frame={frame}>
            <section className="hero flex items-center gap-4 rounded-3xl p-5 lg:p-7">
                <IconBox icon={Flag} />
                <div className="flex-1"><h2 className="text-3xl">{done} of {all} points for going live</h2><div className="mt-3 h-3 overflow-hidden rounded-full bg-white" aria-hidden><svg width="100%" height="12"><rect width={`${(done / all) * 100}%`} height="12" rx="6" className="fill-k" /></svg></div></div>
            </section>
            <Card title="Our company" note="Name, address, VAT number and bank details on the invoices to centres" className="mt-4"><Button quiet icon={Building} className="max-sm:w-full" onClick={() => router.visit('/hq/invoices#company')}>Open company details</Button></Card>
            <Card title="Phone apps" note="Versions, store links, notifications, and how people reach us" className="mt-4"><Button quiet icon={Smartphone} className="max-sm:w-full" onClick={() => router.visit('/hq/apps')}>Open phone apps</Button></Card>
            <Card title="Warning levels" note="Signs on vitals work only after a doctor approved the numbers" className="mt-4"><Button quiet icon={HeartPulse} className="max-sm:w-full" onClick={() => router.visit('/hq/settings/levels')}>Open the levels</Button></Card>
            <Card title="Before going live" note={`No real patients until the first door is open. Now: ${head.title}`} className="mt-4"><Button quiet icon={Flag} className="max-sm:w-full" onClick={() => router.visit('/hq/launch')}>Open Launch</Button></Card>
        </HqShell>
    );
}
