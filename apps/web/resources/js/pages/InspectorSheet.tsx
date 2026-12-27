import type { Sheet } from '@bwm/domain/inspect';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { OwnLogo, ownStyle } from '@/kit/look';
import { day } from '@/kit/money';
import { Button } from '@/kit/ui';

const shown = (v: string) => (/^\d{4}-\d{2}-\d{2}$/.test(v) ? day(v) : /^\d{4}-\d{2}-\d{2} \d\d:\d\d$/.test(v) ? `${day(v.slice(0, 10))}, ${v.slice(11)}` : v || '–');

/** One list as the centre keeps it: a table on a large screen and on paper, cards on a phone. */
export default function InspectorSheet({ sheet: s, back, outside }: { sheet: Sheet; back: string; outside?: boolean }) {
    return (
        <main className="mx-auto max-w-6xl p-4 sm:p-8 print:max-w-none print:p-0" data-area="control" style={ownStyle(s.look.colour)}>
            <Head title={s.title} />
            <div className="mb-6 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit(back)}>Back</Button><Button quiet icon={Printer} onClick={() => window.print()}>Print</Button></div>
            <header className="flex flex-wrap items-start justify-between gap-4 border-b-2 border-ink pb-4"><div className="min-w-0"><h1 className="text-3xl break-words">{s.title}</h1><p className="break-words">{s.about}</p></div><div className="flex items-center gap-3"><OwnLogo logo={s.look.logo} /><p className="break-words"><b>{s.centre}</b><span className="block text-mute">{day(s.from)} to {day(s.until)}</span></p></div></header>
            {s.rows.length === 0 ? <p className="mt-6 rounded-2xl bg-k-tint p-4 text-lg">Nothing is written down here for this time. That can also mean that the centre keeps it somewhere else.</p> : <>
                <table className="mt-5 w-full text-left max-md:hidden print:table"><caption className="sr-only">{s.title}</caption><thead><tr>{s.columns.map((c) => <th key={c} scope="col" className="border-b border-line py-2 pr-4 font-semibold text-mute">{c}</th>)}</tr></thead><tbody>{s.rows.map((r, i) => <tr key={i} className="border-b border-line align-top">{r.map((v, n) => <td key={n} className="py-2.5 pr-4 break-words">{n === 0 ? <b>{shown(v)}</b> : shown(v)}</td>)}</tr>)}</tbody></table>
                <ul aria-label={s.title} className="mt-5 grid gap-3 md:hidden print:hidden">{s.rows.map((r, i) => <li key={i} className="rounded-2xl border-[1.5px] border-line p-3.5"><dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1">{r.map((v, n) => <div key={n} className="contents"><dt className="text-mute">{s.columns[n]}</dt><dd className="text-right font-semibold break-words">{shown(v)}</dd></div>)}</dl></li>)}</ul>
            </>}
            {s.more && <p className="mt-4 font-semibold">There are more lines. {outside ? 'Ask the centre for a shorter time.' : 'Choose a shorter time.'}</p>}
        </main>
    );
}
