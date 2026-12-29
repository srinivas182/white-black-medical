import { newKey } from '@bwm/domain/bill';
import type { CardNumber, Sheet } from '@bwm/domain/ward-paper';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { useState } from 'react';
import { ownStyle } from '@/kit/look';
import type { CentreFrame } from '@/kit/page';
import { Button } from '@/kit/ui';
import { WardPaper } from '@/kit/wardpaper';

/** The list of a ward, to print. That somebody printed it is written down: names of patients leave the program. */
export default function WardSheet({ paper: p, me, look }: CentreFrame & { paper: { centre: string; by: string; sheet: Sheet; numbers: CardNumber[]; why: boolean } }) {
    const [failed, setFailed] = useState(false);
    const print = async () => {
        const token = decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='))?.slice(11) ?? '');
        const r = await fetch('/centre/beds/paper/printed', { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token }, body: JSON.stringify({ person_id: me.id, key: newKey(), ward: p.sheet.id, people: p.sheet.rows.length, way: 'page', at: new Date().toISOString() }) }).catch(() => null);
        // The paper matters more than the line about it.
        setFailed(!r?.ok);
        window.print();
    };
    return (
        <main className="mx-auto max-w-[56rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="centres" style={ownStyle(look.colour)}>
            <Head title={`List of ${p.sheet.name}`} />
            <div className="mb-6 print:hidden"><div className="flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/beds/paper')}>Without network</Button><Button quiet onClick={() => router.visit(`/centre/beds/paper/${p.sheet.id}${p.why ? '' : '?why=1'}`)}>{p.why ? 'Leave out why they are here' : 'Add why they are here'}</Button><Button icon={Printer} className="max-sm:w-full" onClick={() => void print()}>Print this list</Button></div>
                {failed && <p role="alert" className="mt-3 font-semibold">The list was printed, and the program could not write that down. Please tell the person who leads the ward.</p>}
                <p className="mt-3 text-mute">Take only what you need. Why somebody is here stands on the paper only when you ask for it.</p></div>
            <WardPaper s={p.sheet} centre={p.centre} by={p.by} numbers={p.numbers} />
        </main>
    );
}
