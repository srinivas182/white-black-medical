import { levelSays, type AgentCentre, type AgentLine, type WayRow } from '@bwm/domain/agents';
import { answers } from '@bwm/domain/help';
import { router } from '@inertiajs/react';
import { Check, Clock, Copy, Link2, Megaphone, Share2, Users, Wallet, X } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { BarList } from './charts';
import { List } from './List';
import { day, money } from './money';
import { useMessage } from './page';
import { Shell, type MenuItem } from './Shell';
import { Button, Notice, Pill } from './ui';

export interface AgentFrame { me: { id: string; name: string; town: string; ended: boolean } }
type Key = 'home' | 'library' | 'team' | 'money';
const paths: Record<Key, string> = { home: '/agent', library: '/agent/library', team: '/agent/team', money: '/agent/money' };

export function AgentShell({ at, title, frame, children }: { at: Key; title: string; frame: AgentFrame; children: ReactNode }) {
    const menu: MenuItem<Key>[] = [{ key: 'home', label: 'My link', icon: Link2, area: 'store' }, { key: 'library', label: 'Posts', icon: Megaphone, area: 'day' }, { key: 'team', label: 'My team', icon: Users, area: 'support' }, { key: 'money', label: 'Money', icon: Wallet, area: 'money' }];
    return (
        <Shell brand="Agents" menu={menu} at={at} go={(k) => router.visit(paths[k])} person={frame.me.name} help={answers.agent} title={title} under="Agent">
            <Notice message={useMessage()} />
            {frame.me.ended && <p className="mb-4 rounded-2xl bg-[#fff1cf] p-3.5">Your link does not count any more. You can still read what was earned and paid.</p>}
            {children}
        </Shell>
    );
}

/** Copies, or opens the sharing of the phone. */
export function GiveLink({ link, words, label = 'Copy the link' }: { link: string; /** What stands beside the link in a message. */ words: string; label?: string }) {
    const [state, setState] = useState<'' | 'yes' | 'no'>('');
    const copy = () => { (navigator.clipboard?.writeText(link) ?? Promise.reject(new Error('none'))).then(() => setState('yes'), () => setState('no')); };
    const mayShare = typeof navigator !== 'undefined' && typeof navigator.share === 'function';
    return (
        <div><p className="num rounded-2xl bg-k-tint p-3.5 break-all select-all">{link}</p>
            <div className="mt-3 flex flex-wrap gap-2.5 max-sm:*:w-full"><Button icon={state === 'yes' ? Check : Copy} onClick={copy}>{state === 'yes' ? 'Copied' : label}</Button>{mayShare && <Button quiet icon={Share2} onClick={() => { navigator.share({ text: words, url: link }).catch(() => undefined); }}>Send it</Button>}</div>
            {state === 'no' && <p role="alert" className="mt-2">This browser does not copy. Press long on the link.</p>}</div>
    );
}

export const WayBars = ({ rows, name, empty }: { rows: WayRow[]; name: (key: string) => string; empty: string }) => rows.length === 0 ? <p>{empty}</p> : <BarList rows={rows.map((r) => ({ name: name(r.key), value: r.people, note: `opened ${r.views} ${r.views === 1 ? 'time' : 'times'}` }))} />;

export function AgentCentres({ centres, end }: { centres: AgentCentre[]; end?: (c: AgentCentre) => ReactNode }) {
    return <List rows={centres} id={(c) => c.id} caption="Centres" empty="No centre yet." columns={[
        { title: 'Centre', cell: (c) => <span><b className="font-head text-lg break-words">{c.name}</b><span className="block text-mute">Since {day(c.since)}</span></span> },
        { title: 'State', cell: (c) => c.ended ? <Pill area="setup" icon={X}>Does not count</Pill> : c.open ? <Pill area="money" icon={Check}>Open</Pill> : <Pill area="store" icon={Clock}>Closed</Pill> },
        ...(end ? [{ title: '', right: true, cell: end }] : []),
    ]} />;
}

export function AgentLines({ lines, caption }: { lines: AgentLine[]; caption: string }) {
    return <ul aria-label={caption} className="grid gap-1.5">{lines.map((l) => <li key={l.invoice} className="flex items-baseline justify-between gap-3 border-b border-line pb-1.5"><span className="min-w-0 break-words"><b>{l.centre}</b><span className="block text-mute">Invoice {l.number}, {day(l.month)}{l.cents < 0 && ', taken back'}. Level {l.level}: {levelSays(l.level).toLowerCase()}</span></span><b className="num whitespace-nowrap">{money(l.cents)}</b></li>)}</ul>;
}
