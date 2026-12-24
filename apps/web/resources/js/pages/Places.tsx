import type { Area } from '@bwm/design';
import { router } from '@inertiajs/react';
import { Building2, ChevronRight, DoorOpen, LogOut, ShieldCheck, Smile, type LucideIcon } from 'lucide-react';
import { Door } from '@/kit/Door';
import { signOut } from '@/kit/Shell';
import { Button, IconBox } from '@/kit/ui';

function Place({ icon, area, title, text, go }: { icon: LucideIcon; area: Area; title: string; text: string; go: () => void }) {
    return (
        <li data-area={area}>
            <button type="button" onClick={go} className="hero flex min-h-20 w-full items-center gap-4 rounded-3xl p-4 text-left">
                <IconBox icon={icon} />
                <span className="min-w-0 flex-1"><span className="block font-head text-xl font-bold">{title}</span><span>{text}</span></span>
                <ChevronRight className="text-k" aria-hidden />
            </button>
        </li>
    );
}

export default function Places({ centres, hqRole }: { centres: { id: string; name: string; package: string }[]; hqRole: string | null }) {
    return (
        <Door icon={DoorOpen} title="Where to?" text="One phone number, all your places.">
            <ul className="grid gap-3">
                {centres.map((c) => <Place key={c.id} icon={Building2} area="centres" title={c.name} text={c.package} go={() => router.post(`/start/centres/${c.id}`)} />)}
                {hqRole && <Place icon={ShieldCheck} area="control" title="HQ" text={hqRole} go={() => router.visit('/hq')} />}
                <Place icon={Smile} area="support" title="My own care" text="You and your family" go={() => router.visit('/me')} />
            </ul>
            <Button quiet icon={LogOut} className="mt-4 w-full" onClick={signOut}>Sign out</Button>
        </Door>
    );
}
