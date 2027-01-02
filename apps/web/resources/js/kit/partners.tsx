import { answers } from '@bwm/domain/help';
import { aimSays, farSays, share, termSays, type Aim, type FeeLine, type MoneyPage, type PartnerCentre, type Term, type TermState } from '@bwm/domain/partners';
import { router } from '@inertiajs/react';
import { Building2, Check, Clock, Handshake, Users, Wallet, X, type LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import type { Area } from '@bwm/design';
import { ChartCard, ColumnChart } from './charts';
import { List } from './List';
import { day, money } from './money';
import { useMessage } from './page';
import { Shell, type MenuItem } from './Shell';
import { Notice, Pill } from './ui';

export interface PartnerFrame { partner: { id: string; name: string; ended: boolean }; me: { id: string; name: string; lead: boolean }; /** Agreements that wait for a yes. */ asks: number }
type Key = 'home' | 'talks' | 'money' | 'people';
const paths: Record<Key, string> = { home: '/partner', talks: '/partner/talks', money: '/partner/money', people: '/partner/people' };

export function PartnerShell({ at, title, frame, children }: { at: Key; title: string; frame: PartnerFrame; children: ReactNode }) {
    const menu: MenuItem<Key>[] = [
        { key: 'home', label: 'My centres', icon: Building2, area: 'centres' }, { key: 'talks', label: 'Talks', icon: Handshake, area: 'store' },
        ...(frame.me.lead ? [{ key: 'money', label: 'Money', icon: Wallet, area: 'money', count: frame.asks } as const, { key: 'people', label: 'Team', icon: Users, area: 'support' } as const] : []),
    ];
    return (
        <Shell ask="partner" brand={frame.partner.name} menu={menu} at={at} go={(k) => router.visit(paths[k])} person={frame.me.name} help={answers.partner} title={title} under={`${frame.partner.name}, partner`}>
            <Notice message={useMessage()} />
            {frame.partner.ended && <p className="mb-4 rounded-2xl bg-[#fff1cf] p-3.5">We do not work together any more. You can still read what was agreed and paid.</p>}
            {children}
        </Shell>
    );
}

export const Bar = ({ percent }: { percent: number }) => <span aria-hidden className="mt-1.5 block h-2.5 rounded-full bg-line"><span className="block h-2.5 rounded-full bg-k" style={{ width: `${percent}%` }} /></span>;
export function AimLine({ a }: { a: Aim }) {
    return <div><p className="break-words">{aimSays(a)}{a.target > 0 && `, until ${day(a.until)}`}</p>{a.target > 0 && <Bar percent={share(a.came, a.target)} />}</div>;
}

export function CentreList({ centres, end }: { centres: PartnerCentre[]; end?: (c: PartnerCentre) => ReactNode }) {
    return <List rows={centres} id={(c) => c.id} caption="Centres" empty="No centre yet." columns={[
        { title: 'Centre', cell: (c) => <span><b className="font-head text-lg break-words">{c.name}</b><span className="block text-mute">Since {day(c.since)}{c.far && `, ${c.far.package}`}</span></span> },
        { title: 'Steps', cell: (c) => <span>{farSays(c.far)}{c.far && !c.far.ready && <Bar percent={share(c.far.done, c.far.of)} />}{c.far && !c.far.ready && c.far.quiet >= 7 && <span className="block font-semibold">Nothing new for {c.far.quiet} days</span>}</span> },
        { title: 'State', cell: (c) => c.ended ? <Pill area="setup" icon={X}>Does not count</Pill> : c.open ? <Pill area="money" icon={Check}>Open</Pill> : <Pill area="store" icon={Clock}>Closed</Pill> },
        ...(end ? [{ title: '', right: true, cell: end }] : []),
    ]} />;
}

const termLooks: Record<TermState, [Area, LucideIcon, string]> = { hq: ['day', Clock, 'Waits for HQ'], partner: ['store', Clock, 'Waits for the partner'], yes: ['money', Check, 'Agreed'], no: ['setup', X, 'Does not count'] };
export function TermCard({ t, children }: { t: Term; children?: ReactNode }) {
    const [area, icon, words] = termLooks[t.state];
    return (
        <li data-testid="term" className="grid gap-2 rounded-2xl border-[1.5px] border-line p-3.5">
            <div className="flex flex-wrap items-center justify-between gap-2"><b className="font-head text-lg">From {day(t.from)}</b><Pill area={area} icon={icon}>{words}</Pill></div>
            <p className="break-words">{termSays(t, t.once > 0 ? money(t.once) : null)}</p>
            <p>{t.target > 0 ? `Target: ${t.target} new ${t.target === 1 ? 'centre' : 'centres'} in three months` : 'No target'}</p>
            <p className="break-words whitespace-pre-line text-mute">{t.words}</p>
            {t.yes && <p className="text-mute">{t.yes.by} said yes on {day(t.yes.on)}</p>}
            {t.state === 'no' && t.why && <p className="break-words">{t.why}</p>}
            {children}
        </li>
    );
}

export function FeeLines({ lines, caption }: { lines: FeeLine[]; caption: string }) {
    return <ul aria-label={caption} className="grid gap-1.5">{lines.map((l) => <li key={l.invoice} className="flex items-baseline justify-between gap-3 border-b border-line pb-1.5"><span className="min-w-0 break-words"><b>{l.centre}</b><span className="block text-mute">Invoice {l.number}, {day(l.month)}{l.cents < 0 && ', taken back'}</span></span><b className="num whitespace-nowrap">{money(l.cents)}</b></li>)}</ul>;
}

export function MonthChart({ title, note, name, m, format }: { title: string; note: string; name: string; m: MoneyPage['months']; format?: (n: number) => string }) {
    const series = [{ name, values: m.values }];
    return m.values.every((v) => v === 0) ? null : <ChartCard title={title} note={note} first="Month" labels={m.labels} series={series} format={format}><ColumnChart labels={m.labels} series={series} format={format} label={`${title}, last 6 months: ${m.values.map((v, i) => `${m.labels[i]} ${format ? format(v) : v}`).join(', ')}.`} /></ChartCard>;
}
