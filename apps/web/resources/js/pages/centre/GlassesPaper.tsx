import type { GlassesScript } from '@bwm/domain/specialists';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { GlassesArticle } from '@/kit/eyes';
import { useMessage } from '@/kit/page';
import { Button, Notice } from '@/kit/ui';

export default function GlassesPaperPage({ script: s, patient }: { script: GlassesScript; patient: string }) {
    return (
        <main className="mx-auto max-w-[48rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="setup">
            <Head title={`Glasses ${s.number}`} />
            <div className="print:hidden"><Notice message={useMessage()} /><div className="mb-6 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/eyes/patients/${patient}`)}>Back</Button>{s.state !== 'stopped' && <Button icon={Printer} className="max-sm:flex-1" onClick={() => window.print()}>Print or save as PDF</Button>}</div></div>
            <GlassesArticle p={s.paper} number={s.number} signed={s.signed} stopped={s.state === 'stopped' ? s.why : undefined} />
        </main>
    );
}
