import { MonitorOff } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { IconBox } from '@/kit/ui';

/** What the test viewer opens. It pretends nothing: there is no picture on it. */
export default function ImagingPractice({ number, ...frame }: CentreFrame & { number: number }) {
    return (
        <CentreShell at="imaging" title="Practice viewer" frame={frame}>
            <section className="hero flex items-start gap-4 rounded-3xl p-5 lg:p-7"><IconBox icon={MonitorOff} area="setup" /><div className="min-w-0"><h2 className="text-3xl">Here a licensed viewer would open order {number}</h2><p className="mt-1 text-lg">This is only for practice. No picture is shown, and nothing was sent to anybody. You can close this window.</p></div></section>
        </CentreShell>
    );
}
