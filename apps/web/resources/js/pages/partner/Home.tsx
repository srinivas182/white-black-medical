import type { PartnerHome } from '@bwm/domain/partners';
import { Building2, Check, Copy, DoorOpen, PhoneCall, Target } from 'lucide-react';
import { useState } from 'react';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import { AimLine, CentreList, MonthChart, PartnerShell, type PartnerFrame } from '@/kit/partners';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

function OwnLink({ link }: { link: string }) {
    const [state, setState] = useState<'' | 'yes' | 'no'>('');
    const copy = () => { (navigator.clipboard?.writeText(link) ?? Promise.reject(new Error('none'))).then(() => setState('yes'), () => setState('no')); };
    return (
        <Card area="store" title="Your link" note="The practice asks by itself. It reads your name, and that you get a fee" className="mt-4">
            <p className="num rounded-2xl bg-k-tint p-3.5 break-all select-all">{link}</p>
            <Button icon={state === 'yes' ? Check : Copy} className="mt-3 max-sm:w-full" onClick={copy}>{state === 'yes' ? 'Copied' : 'Copy the link'}</Button>
            {state === 'no' && <p role="alert" className="mt-2">This browser does not copy. Press long on the link.</p>}
        </Card>
    );
}

export default function Home({ page: p, ...frame }: PartnerFrame & { page: PartnerHome }) {
    const quiet = p.numbers.quiet;
    return (
        <PartnerShell at="home" title="My centres" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{quiet > 0 ? `${quiet} ${quiet === 1 ? 'centre stands' : 'centres stand'} still` : p.numbers.centres > 0 ? 'Your centres go on' : 'Bring your first centre'}</h2>
                <p className="mt-1 max-w-[62ch] text-lg">{quiet > 0 ? 'A call from you helps. The step is on the list.' : 'You see names and steps. Never patients, bills or people.'}</p></section>
            <Tiles tiles={[{ area: 'centres', icon: Building2, value: String(p.numbers.centres), label: 'Your centres' }, { area: 'store', icon: DoorOpen, value: String(p.numbers.asked), label: 'Ask to join' }, { area: 'money', icon: Target, value: p.aim.target > 0 ? `${p.aim.came} of ${p.aim.target}` : String(p.aim.came), label: 'New in three months' }, { area: 'support', icon: PhoneCall, value: String(quiet), label: 'Stand still', note: 'a week or more' }]} />
            {p.link && <OwnLink link={p.link} />}
            <Card area="centres" title="Centres" note="The owner decides if you see the set-up" className="mt-4"><CentreList centres={p.centres} /></Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="store" title="Ask to join" note="We call them and check the numbers">
                    <List rows={p.asked} id={(a) => String(a.number)} caption="Practices that ask" empty="Nobody asks now." columns={[{ title: 'Practice', cell: (a) => <span><b className="font-head text-lg break-words">{a.name}</b><span className="block text-mute">{a.town}</span></span> }, { title: 'Asked on', cell: (a) => day(a.on) }, { title: 'State', cell: (a) => <Pill area={a.stage === 'new' ? 'day' : 'centres'}>{a.stage === 'new' ? 'Nobody has looked yet' : 'We check it'}</Pill> }]} /></Card>
                <div className="grid gap-4"><Card area="money" title="These three months"><AimLine a={p.aim} /></Card><MonthChart title="New centres" note="Last 6 months" name="New centres" m={p.months} /></div>
            </div>
        </PartnerShell>
    );
}
