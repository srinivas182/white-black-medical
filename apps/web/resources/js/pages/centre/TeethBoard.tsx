import type { SpecialBoard } from '@bwm/domain/specialists';
import { CalendarPlus, Check, Hourglass, Wallet } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Board } from '@/kit/special';

export default function TeethBoard({ board: b, ...frame }: CentreFrame & { board: SpecialBoard & { money: number } }) {
    const n = b.numbers;
    return (
        <CentreShell at="teeth" title="Teeth" frame={frame}>
            <Board board={b} title={n.book ? `${n.book} said yes and ${n.book === 1 ? 'has' : 'have'} no visit` : 'Everybody who said yes has a visit'} text={n.book ? 'Call them, and book the first one.' : `${n.offered} wait for a yes.`}
                tiles={[
                    { area: 'support', icon: CalendarPlus, value: String(n.book), label: 'To book' }, { area: 'day', icon: Hourglass, value: String(n.offered), label: 'Wait for a yes' },
                    { area: 'money', icon: Wallet, value: money(b.money), label: 'Agreed, still to do' }, { area: 'centres', icon: Check, value: String(n.month), label: 'Done this month' },
                ]}
                filters={[['book', 'To book'], ['offered', 'Wait for a yes'], ['over', 'Price ended'], ['yes', 'Visit booked'], ['draft', 'Not shown yet']]} caption="Plans that are open" empty="No plan is open. Find a patient, open Teeth, and make one." open={(r) => `/centre/teeth/patients/${r.patientId}`}
                done={{ title: 'Work and plans', a: 'Work done', b: 'Plans agreed' }} kinds={{ title: 'What was done', note: 'Last 6 months' }} />
        </CentreShell>
    );
}
