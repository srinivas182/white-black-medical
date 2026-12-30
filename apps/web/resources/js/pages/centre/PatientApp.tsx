import { appHead, appSteps, type AppBoard } from '@bwm/domain/hospital-app';
import { router } from '@inertiajs/react';
import { MessageCircleHeart } from 'lucide-react';
import { BedTabs } from '@/kit/beds';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { AppNumbers, Changes } from '@/kit/patientapp';
import { Button, Card } from '@/kit/ui';

/** How patients of this hospital get along with the app. Sums, and nobody by name. */
export default function PatientApp({ board: b, ...frame }: CentreFrame & { board: AppBoard }) {
    const head = appHead(b);
    return (
        <CentreShell at="beds" title="How patients manage" frame={frame}>
            <BedTabs at="patients" can={{ ask: false, setup: false }} />
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{head.title}</h2><p className="mt-1 text-lg break-words">{head.text}</p>
                <p className="mt-2 text-mute">The last 8 weeks, only sums. It says something about our pages, not about a patient or a ward.</p>
                {frame.new?.includes('family-says') && <Button icon={MessageCircleHeart} className="mt-4 max-sm:w-full" onClick={() => router.visit('/centre/family-says')}>Read what families say</Button>}</section>
            <AppNumbers b={b} steps={appSteps} />
            <Card area="money" title="What was made better in the app" note="Written by HQ. The numbers are from your hospital" className="mt-4"><Changes rows={b.changes} /></Card>
        </CentreShell>
    );
}
