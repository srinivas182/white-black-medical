import { boardTitle, freeBays, waitOrder, type Wall } from '@bwm/domain/emergency-board';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { FreshLine } from '@/kit/beds';
import { Bays } from '@/kit/emergency';
import type { CentreFrame } from '@/kit/page';
import { Button } from '@/kit/ui';
import { useLive } from '@/kit/useLive';

/** For a large screen that only the team can see. No name, no reason: they are not even sent. */
export default function EmergencyWall({ board: b }: CentreFrame & { board: Wall }) {
    const { stale } = useLive('board', b, 10);
    const head = boardTitle(b);
    const known = new Set(b.bays.map((x) => x.id));
    const nowhere = waitOrder(b.rows.filter((r) => r.bay === null || !known.has(r.bay)));
    // People without a place come first: nobody sees them when nobody looks for them.
    const bays = [...(nowhere.length ? [{ id: 'nowhere', name: 'No place yet', many: true, dirty: null, since: null }] : []), ...b.bays];
    return (
        <main className="min-h-screen bg-white p-4 lg:p-8" data-area="centres">
            <Head title="Emergency board" />
            <section data-area={head.state === 'bad' ? 'store' : head.state === 'look' ? 'day' : 'money'} className="hero mb-5 flex flex-wrap items-center gap-x-10 gap-y-3 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h1 className="text-4xl lg:text-5xl">{head.title}</h1><FreshLine at={b.at.slice(11)} stale={stale} /></div>
                <dl className="flex flex-wrap gap-8">{[['Here', b.rows.length], ['On the way', b.coming], ['Free bays', freeBays(b)]].map(([k, v]) => <div key={k}><dt className="text-lg">{k}</dt><dd className="num font-head text-5xl font-bold">{v}</dd></div>)}</dl></section>
            {bays.length > 0 ? <Bays wall bays={bays} rows={waitOrder(b.rows).map((r) => (r.bay === null || !known.has(r.bay) ? { ...r, bay: 'nowhere' } : r))} /> : <p className="text-2xl">Nobody is here, and no bays are written down yet.</p>}
            <div className="mt-6 flex flex-wrap items-center gap-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/emergency-board')}>Back</Button><p className="text-mute">No names here. Hang it where visitors cannot see it.</p></div>
        </main>
    );
}
