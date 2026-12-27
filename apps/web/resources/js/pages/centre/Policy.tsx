import type { PolicyPage } from '@bwm/domain/checks';
import { CentreShell } from '@/kit/CentreShell';
import { MethodView } from '@/kit/methodPage';
import type { CentreFrame } from '@/kit/page';

export default function Policy({ policy, ...frame }: CentreFrame & { policy: PolicyPage }) {
    return <CentreShell at="quality" title="Policy" frame={frame}><MethodView kind="policy" page={policy} /></CentreShell>;
}
