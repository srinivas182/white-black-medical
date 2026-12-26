import type { SpecialBoard } from '@bwm/domain/specialists';
import { Eye, PackageCheck, Ruler, TriangleAlert } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { Board } from '@/kit/special';

export default function EyesBoard({ board: b, ...frame }: CentreFrame & { board: SpecialBoard }) {
    const n = b.numbers;
    const wait = (n.late ?? 0) + (n.here ?? 0);
    return (
        <CentreShell at="eyes" title="Eyes" frame={frame}>
            <Board board={b} title={wait ? `${wait} ${wait === 1 ? 'order needs' : 'orders need'} you` : 'All orders are on their way'} text={`${n.late} late, ${n.here} to measure, ${n.ready} ready to collect.`}
                tiles={[
                    { area: 'support', icon: TriangleAlert, value: String(n.late), label: 'Late' }, { area: 'day', icon: Ruler, value: String(n.here), label: 'To measure' },
                    { area: 'money', icon: PackageCheck, value: String(n.ready), label: 'Ready to collect' }, { area: 'setup', icon: Eye, value: String(n.month), label: 'Tests this month' },
                ]}
                filters={[['late', 'Late'], ['here', 'To measure'], ['ready', 'Ready'], ['ordered', 'Ordered']]} caption="Glasses on order" empty="Nothing is on order." open={(r) => `/centre/eyes/patients/${r.patientId}`}
                done={{ title: 'Tests and glasses', a: 'Tests', b: 'Glasses collected' }} kinds={{ title: 'Prescriptions', note: 'Last 6 months' }} />
        </CentreShell>
    );
}
