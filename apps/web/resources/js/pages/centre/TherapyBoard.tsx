import type { SpecialBoard } from '@bwm/domain/specialists';
import { Activity, CalendarCheck, HeartCrack, MoonStar } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { Board } from '@/kit/special';

export default function TherapyBoard({ board: b, ...frame }: CentreFrame & { board: SpecialBoard }) {
    const n = b.numbers;
    return (
        <CentreShell at="therapy" title="Therapy" frame={frame}>
            <Board board={b} title={n.pain ? `${n.pain} ${n.pain === 1 ? 'patient has' : 'patients have'} pain at home` : 'No bad pain at home'} text={n.pain ? 'Their exercises are closed until you look. Call them today.' : `${n.on} patients on the way to a goal.`}
                tiles={[
                    { area: 'support', icon: HeartCrack, value: String(n.pain), label: 'Pain at home' }, { area: 'day', icon: MoonStar, value: String(n.quiet), label: 'Quiet for a week' },
                    { area: 'money', icon: Activity, value: String(n.on), label: 'Patients now' }, { area: 'centres', icon: CalendarCheck, value: String(n.month), label: 'Sessions this month' },
                ]}
                filters={[['pain', 'Pain'], ['quiet', 'Quiet'], ['book', 'No visit'], ['going', 'Goes on']]} caption="Patients" empty="Nobody has a plan now. Find a patient, open Therapy, and begin." open={(r) => `/centre/therapy/${r.id}`}
                done={{ title: 'Sessions', a: 'Sessions', b: 'Plans closed' }} kinds={{ title: 'Kinds of therapy', note: 'Patients now' }} />
        </CentreShell>
    );
}
