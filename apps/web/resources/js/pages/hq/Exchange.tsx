import type { HqExchange } from '@bwm/domain/exchange';
import { Building2, CircleAlert, CircleCheckBig, Timer } from 'lucide-react';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { when } from '@/kit/lab';
import { List } from '@/kit/List';
import { Tiles } from '@/kit/Tiles';
import { Card } from '@/kit/ui';

/** Does the exchange work at the centres. Numbers of today, never who, what or which patient. */
export default function Exchange({ page: p, ...frame }: HqFrame & { page: HqExchange }) {
    const n = p.numbers;
    return (
        <HqShell at="exchange" title="Data exchange" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{n.centres === 0 ? 'No centre has let a system in' : n.slow ? `${n.slow} slow answers today` : 'Everything answers in time'}</h2><p className="mt-1 text-lg">Other systems that read at a centre. You see numbers, never a patient and never the name of a system.</p></section>
            <Tiles tiles={[{ area: 'centres', icon: Building2, value: String(n.centres), label: 'Centres with a system' }, { area: 'money', icon: CircleCheckBig, value: String(n.answered), label: 'Answered', note: 'Today' }, { area: 'store', icon: CircleAlert, value: String(n.refused), label: 'Refused', note: 'Today' }, { area: 'day', icon: Timer, value: String(n.slow), label: 'Slow', note: 'Over 2 seconds, today' }]} />
            <Card title="Centres" note="The most refused and slow stand first" className="mt-4">
                <List rows={p.rows} id={(r) => r.id} caption="Centres" empty="A centre stands here as soon as its owner lets a system in." columns={[
                    { title: 'Centre', cell: (r) => <b className="font-head text-lg break-words">{r.name}</b> },
                    { title: 'Systems', right: true, cell: (r) => r.systems },
                    { title: 'Answered', right: true, cell: (r) => r.answered },
                    { title: 'Refused', right: true, cell: (r) => <span className={r.refused ? 'font-semibold text-bad' : ''}>{r.refused}</span> },
                    { title: 'Slow', right: true, cell: (r) => r.slow },
                    { title: 'Last answer', cell: (r) => (r.workedAt ? when(r.workedAt) : <span className="text-mute">Never</span>) },
                ]} />
            </Card>
        </HqShell>
    );
}
