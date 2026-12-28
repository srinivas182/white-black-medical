import type { MethodPage } from '@bwm/domain/lab-quality';
import { CentreShell } from '@/kit/CentreShell';
import { MethodView } from '@/kit/methodPage';
import type { CentreFrame } from '@/kit/page';

export default function LabMethod({ method, ...frame }: CentreFrame & { method: MethodPage }) {
    return <CentreShell at={method.keep ? 'labQuality' : 'bench'} title="Method" frame={frame}><MethodView kind="lab" page={method} /></CentreShell>;
}
