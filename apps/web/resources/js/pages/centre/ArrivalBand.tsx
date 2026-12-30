import { sexWords, type Sex } from '@bwm/domain/trips';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Button } from '@/kit/ui';

interface Band { id: string; number: number; name: string; unknown: boolean; age: string; sex: Sex; came: string; on: boolean }

/** A strip with the number, for somebody who cannot say a name. Nothing about why this person is here. */
export default function ArrivalBand({ band: b, me }: CentreFrame & { band: Band }) {
    return (
        <main className="mx-auto max-w-[56rem] p-4 sm:p-8 print:m-0 print:max-w-none print:p-0" data-area="support">
            <Head title="Band" />
            <div className="print:hidden"><h1 className="mb-4 text-3xl">Band for number {b.number}</h1><div className="mb-6 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/emergency-board')}>Board</Button><Button icon={Printer} onClick={() => window.print()}>Print</Button></div></div>
            <section aria-label="Band" className="flex flex-wrap items-center gap-x-8 gap-y-2 rounded-2xl border-2 border-ink bg-white p-4 print:rounded-none">
                <b className="num font-head text-6xl leading-none">{b.number}</b><div className="min-w-0"><p className="font-head text-2xl leading-tight font-bold break-words">{b.name}</p><p className="text-lg">{[b.sex === 'unknown' ? 'Sex not known' : sexWords[b.sex], b.age && `about ${b.age}`].filter(Boolean).join(', ')}</p><p className="text-lg">Came {day(b.came.slice(0, 10))}, {b.came.slice(11)}</p></div>
            </section>
            <div className="mt-6 grid gap-2 print:hidden"><p><b>1.</b> Two people look at the band and at the patient, and say the number aloud.</p><p><b>2.</b> Put it on now, before any blood is taken.</p><p><b>3.</b> When the name is known, print a new one. Take the old one off only when the new one is on.</p>{!b.on && <p role="alert" className="font-semibold text-bad">This patient is not here any more.</p>}<p className="text-mute">Printed by {me.name}. The number belongs to this visit only.</p></div>
        </main>
    );
}
