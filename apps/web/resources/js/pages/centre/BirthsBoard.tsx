import type { SpecialBoard } from '@bwm/domain/specialists';
import { Baby, CalendarCheck, CalendarX, Siren } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { Board } from '@/kit/special';

export default function BirthsBoard({ board: b, ...frame }: CentreFrame & { board: SpecialBoard }) {
    const n = b.numbers;
    return (
        <CentreShell at="births" title="Mothers and babies" frame={frame}>
            <Board board={b} title={n.danger ? `${n.danger} ${n.danger === 1 ? 'family needs' : 'families need'} you now` : n.due ? `${n.due} ${n.due === 1 ? 'family' : 'families'} to see` : 'Everybody is seen'} text={n.danger ? 'Somebody saw a sign of danger, and nobody has answered yet.' : 'First day, day 3 to 6, and week 6.'}
                tiles={[
                    { area: 'support', icon: Siren, value: String(n.danger), label: 'Signs of danger' }, { area: 'day', icon: CalendarCheck, value: String(n.due), label: 'To see now' },
                    { area: 'store', icon: CalendarX, value: String(n.missed), label: 'Not seen in time' }, { area: 'centres', icon: Baby, value: String(n.month), label: 'Births this month' },
                ]}
                filters={[['danger', 'Danger'], ['due', 'To see'], ['missed', 'Not seen'], ['fine', 'Goes well']]} caption="Mothers" empty="No birth in the last 60 days. Find the mother, open Birth, and write it down." open={(r) => `/centre/births/${r.id}`}
                done={{ title: 'Births, and mothers seen on day 3 to 6', a: 'Births', b: 'Seen on day 3 to 6' }} kinds={{ title: 'How babies were born', note: 'Last 6 months' }} />
        </CentreShell>
    );
}
