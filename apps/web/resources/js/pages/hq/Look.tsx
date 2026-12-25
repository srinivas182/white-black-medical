import { router } from '@inertiajs/react';
import { ArrowLeft, Eye } from 'lucide-react';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { List } from '@/kit/List';
import type { LookLine } from '@/kit/support';
import { Button, Card } from '@/kit/ui';

/** One part of a centre, for reading. */
export default function Look({ look, request, area, table, ...frame }: HqFrame & { look: LookLine; request: string; area: string; table: { columns: string[]; rows: string[][] } }) {
    const rows = table.rows.map((cells, i) => ({ id: String(i), cells }));
    return (
        <HqShell at="help" title={look.areas[area] ?? ''} frame={frame}>
            <section className="mb-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#fff1cf] p-4"><Eye size={26} aria-hidden /><p className="min-w-48 flex-1"><b className="block font-head text-lg">You are inside a centre until {look.until}</b>The centre sees each page you open. Nothing can be changed here.</p><Button onClick={() => router.post(`/hq/help/looks/${look.id}/leave`)}>I am finished</Button></section>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/hq/help/${request}`)}>Question</Button>{Object.entries(look.areas).filter(([key]) => key !== area).map(([key, title]) => <Button key={key} quiet onClick={() => router.visit(`/hq/help/looks/${look.id}/${key}`)}>{title}</Button>)}</div>
            <Card title={look.areas[area]}><List rows={rows} id={(r) => r.id} caption={look.areas[area] ?? ''} empty="Nothing is set up here yet." columns={table.columns.map((title, i) => ({ title, cell: (r: { cells: string[] }) => (i === 0 ? <b>{r.cells[i]}</b> : r.cells[i]) }))} /></Card>
        </HqShell>
    );
}
