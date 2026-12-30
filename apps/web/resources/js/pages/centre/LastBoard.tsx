import { lastNext, type LastBoard as Board, type LastRow } from '@bwm/domain/close-care';
import { router } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import { useState } from 'react';
import { BedTabs } from '@/kit/beds';
import { at } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { Chips, small } from '@/kit/special';
import { Button, Card } from '@/kit/ui';

/** No tiles and no chart here, on purpose. Only names, and what is still to do for them. */
export default function LastBoard({ board: b, ...frame }: CentreFrame & { board: Board }) {
    const [show, setShow] = useState<'open' | 'all'>('open');
    const rows: LastRow[] = b.rows.filter((r) => show === 'all' || !r.ready);
    return (
        <CentreShell at="beds" title="When somebody has died" frame={frame}>
            <BedTabs at="last" can={{ ask: false, setup: false }} shift={frame.new.includes('ward-nurse')} round={!!frame.can.round && frame.new.includes('ward-round')} />
            <section data-area="setup" className="rounded-3xl border-2 border-line bg-white p-5 lg:p-7"><h2 className="text-3xl">Take the time that it needs</h2><p className="mt-1 text-lg">Here stands what is still to do, for each person by name. Nothing goes to a family by itself.</p>{!b.signed && <p className="mt-3 rounded-2xl bg-[#fff1cf] p-3.5"><b>Your hospital has not signed its steps yet.</b> The time and who takes over can be written already.</p>}</section>
            <div className="mt-4"><Chips label="Show" options={[['open', 'Something is still to do'], ['all', 'The last 60 days']] as ['open' | 'all', string][]} value={show} onPick={setShow} /></div>
            <Card title="People" className="mt-4">{rows.length === 0 ? <p>{show === 'open' ? 'Everything is written down.' : 'Nobody.'}</p> : <ul className="grid gap-4">{rows.map((r) => <li key={r.id} className="flex flex-wrap items-center gap-3 border-b border-line pb-4 last:border-0 last:pb-0"><p className="min-w-52 flex-1 break-words"><b className="font-head text-xl">{r.name}</b><span className="block text-mute">File {r.number}, {at(r.day)}</span><span className="block text-lg">{r.ready ? 'Everything is written down' : <><b>Next:</b> {lastNext(r)}</>}</span></p><Button quiet className={small} aria-label={`Open: ${r.name}`} onClick={() => router.visit(`/centre/stays/${r.id}/last`)}>Open</Button></li>)}</ul>}</Card>
            <Button quiet icon={Pencil} className="mt-4 max-sm:w-full" onClick={() => router.visit('/centre/beds/last/sheets')}>Steps and papers of your hospital</Button>
        </CentreShell>
    );
}
