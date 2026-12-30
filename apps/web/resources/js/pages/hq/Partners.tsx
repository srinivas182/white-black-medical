import type { PartnerRow, PartnersPage } from '@bwm/domain/partners';
import { router } from '@inertiajs/react';
import { Banknote, Building2, FileText, Handshake, Plus } from 'lucide-react';
import { useState } from 'react';
import type { Area } from '@bwm/design';
import { Few } from '@/kit/few';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { List } from '@/kit/List';
import { money } from '@/kit/money';
import { AimLine, MonthChart } from '@/kit/partners';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

const next: Record<Exclude<PartnerRow['next'], ''>, [Area, string]> = { agree: ['day', 'A second person has to agree'], partner: ['centres', 'Waits for the partner'], terms: ['store', 'Nothing is agreed yet'] };

export default function Partners({ page: p, may, ...frame }: HqFrame & { page: PartnersPage; may: { write: boolean; pay: boolean } }) {
    const [adding, setAdding] = useState(false);
    return (
        <HqShell at="partners" title="Partners" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{p.numbers.centres} {p.numbers.centres === 1 ? 'centre' : 'centres'} came through partners</h2><p className="mt-1 max-w-[62ch] text-lg">A fee comes only out of what a centre has paid to us. Never from patients, orders or bills of a centre.</p></div>{may.write && !adding && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => setAdding(true)}>Add a partner</Button>}</section>
            {adding && <Few path="/hq/partners" button="Open the page of this partner" onDone={() => setAdding(false)} words="First look up the company, and call the person on a number that you found yourself." boxes={[{ key: 'name', label: 'Name of the company', most: 120 }, { key: 'town', label: 'Town', most: 80 }, { key: 'person', label: 'Who leads there?', most: 120 }, { key: 'phone', label: 'Phone number of this person', most: 30 }]} />}
            <Tiles tiles={[{ area: 'store', icon: Handshake, value: String(p.numbers.partners), label: 'Partners' }, { area: 'centres', icon: Building2, value: String(p.numbers.centres), label: 'Centres through them' }, { area: 'day', icon: FileText, value: money(Math.max(0, p.numbers.open)), label: 'To write on a paper' }, { area: 'money', icon: Banknote, value: money(p.numbers.unpaid), label: 'Written, not paid' }]} />
            <Card area="store" title="Partners" note="By name. Nobody is ranked" className="mt-4"><List rows={p.partners} id={(x) => x.id} caption="Partners" empty="No partner yet." columns={[
                { title: 'Name', cell: (x) => <span><b className="font-head text-lg break-words">{x.name}</b><span className="block text-mute">{x.town}, {x.centres} {x.centres === 1 ? 'centre' : 'centres'}</span></span> },
                { title: 'These three months', cell: (x) => <AimLine a={x.aim} /> }, { title: 'To pay', right: true, cell: (x) => money(x.open + x.unpaid) },
                { title: 'Next', cell: (x) => (x.ended ? <Pill area="setup">Ended</Pill> : x.next === '' ? 'Nothing' : <Pill area={next[x.next][0]}>{next[x.next][1]}</Pill>) },
                { title: '', right: true, cell: (x) => <Button quiet className={small} aria-label={`Open ${x.name}`} onClick={() => router.visit(`/hq/partners/${x.id}`)}>Open</Button> },
            ]} /></Card>
            <div className="mt-4 grid gap-4 lg:grid-cols-2"><MonthChart title="New centres through partners" note="Last 6 months" name="New centres" m={p.months} /></div>
        </HqShell>
    );
}
