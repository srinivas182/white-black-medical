import { linkSays, type HqLinks } from '@bwm/domain/claims';
import { router } from '@inertiajs/react';
import { CircleAlert, ClipboardCheck, Hourglass, Plug, PlugZap, Rocket } from 'lucide-react';
import { useState } from 'react';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { when } from '@/kit/lab';
import { List } from '@/kit/List';
import { chip } from '@/kit/passport';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

/** Which centres can reach the medical aids. HQ sees the line, never who or what. */
export default function ClaimLinks({ page: p, ...frame }: HqFrame & { page: HqLinks }) {
    const [only, setOnly] = useState<'all' | 'down' | 'works' | 'off'>('all');
    const n = p.numbers;
    const rows = p.rows.filter((r) => only === 'all' || r.state === only);
    return (
        <HqShell at="links" title="Claims links" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{n.down ? `${n.down} ${n.down === 1 ? 'link gives' : 'links give'} no answer` : n.works ? 'Every link works' : 'No centre is connected yet'}</h2><p className="mt-1 text-lg">{n.works + n.down + n.off} of {p.active} centres have a link to the medical aids. You see if it works, never a patient or a claim. {n.down > 1 && 'When many are down at the same time, it is the service. Call them, not the centres.'}</p></section>
            <div className="mt-4 flex flex-wrap gap-2.5"><Button icon={Rocket} className="max-sm:w-full" onClick={() => router.visit('/hq/claims-live')}>Claims live</Button><Button quiet icon={ClipboardCheck} className="max-sm:w-full" onClick={() => router.visit('/hq/switch-trial')}>Trial and certificate of the switch</Button></div>
            <Tiles tiles={[{ area: 'money', icon: PlugZap, value: String(n.works), label: 'Work' }, { area: 'support', icon: CircleAlert, value: String(n.down), label: 'No answer' }, { area: 'control', icon: Plug, value: String(n.off), label: 'Turned off' }, { area: 'day', icon: Hourglass, value: String(n.waiting), label: 'Wait for an answer', note: 'Questions and claims' }]} />
            <Card title="Centres" note="What does not work stands first" className="mt-4">
                <div role="group" aria-label="Which ones" className="mb-3 flex flex-wrap gap-2">{([['all', 'All'], ['down', 'No answer'], ['works', 'Work'], ['off', 'Turned off']] as const).map(([k, w]) => <button key={k} type="button" aria-pressed={only === k} className={chip(only === k)} onClick={() => setOnly(k)}>{w}</button>)}</div>
                <List rows={rows} id={(r) => r.id} caption="Centres" empty={p.rows.length ? 'None here.' : 'A centre stands here as soon as its owner has connected a service.'} columns={[
                    { title: 'Centre', cell: (r) => <span><b className="font-head text-lg break-words">{r.name}</b><span className="block text-mute">{r.service === 'test' ? 'Test service' : r.service}</span></span> },
                    { title: 'Link', cell: (r) => <Pill area={linkSays[r.state].area}>{r.state === 'off' ? 'Turned off' : linkSays[r.state].words}</Pill> },
                    { title: 'Last answer', cell: (r) => (r.workedAt ? when(r.workedAt) : <span className="text-mute">Never</span>) },
                    { title: 'Waits', right: true, cell: (r) => <span>{r.waiting}{r.lost > 0 && <span className="block font-semibold text-bad">{r.lost} given up</span>}</span> },
                ]} />
            </Card>
        </HqShell>
    );
}
