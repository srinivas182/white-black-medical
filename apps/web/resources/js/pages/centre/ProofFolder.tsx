import { levelSays, share, type FolderRepair, type ProofFolder as Folder } from '@bwm/domain/checks';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, BookOpenCheck, Eye, ListChecks, Printer, Wrench } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { photoPath } from '@/kit/checks';
import { OwnLogo, ownStyle, type OwnLook } from '@/kit/look';
import { day } from '@/kit/money';
import { Tiles } from '@/kit/Tiles';
import { Button, Field, Pill } from '@/kit/ui';

const Part = ({ id, title, none, children }: { id: string; title: string; none: string | null; children: ReactNode }) => <section id={id} className="scroll-mt-4 border-b border-line py-5"><h2 className="mb-2.5 text-xl">{title}</h2>{none ? <p>{none}</p> : children}</section>;
const Pictures = ({ title, of, r }: { title: string; of: Folder['repairs'][number]['before']; r: FolderRepair }) => (of.length ? <figure><figcaption className="text-mute">{title}</figcaption><div className="flex flex-wrap gap-2">{of.map((m) => <img key={m.id} src={photoPath(m.id)} alt={`${title}: ${r.title}`} className="h-32 w-48 rounded-xl border border-line object-cover" />)}</div></figure> : null);
function stand(r: FolderRepair): { area: 'money' | 'centres' | 'support' | 'day' | 'store'; words: string } {
    if (r.look === 'wait') return { area: 'centres', words: 'Done, nobody has looked yet' };
    if (r.done) return { area: 'money', words: r.look === 'fine' ? 'Done and looked at' : 'Done' };
    if (r.look === 'back') return { area: 'store', words: 'Looked at, not fine yet' };
    return r.late ? { area: 'support', words: 'Late' } : { area: 'day', words: 'Open' };
}

/** All of some months in one place, for whoever inspects. It shows what is missing too. */
export default function ProofFolder({ folder: f, look, by }: { folder: Folder; look: OwnLook; by: string }) {
    const [from, setFrom] = useState(f.from);
    const [to, setTo] = useState(f.to);
    const n = f.numbers;
    const series = [{ name: 'In time', values: f.months.a }, { name: 'Late', values: f.months.b }];
    const some = f.months.a.some((v) => v > 0) || f.months.b.some((v) => v > 0);
    return (
        <main className="mx-auto max-w-[62rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="money" style={ownStyle(look.colour)}>
            <Head title={`Checks and policies, ${f.centre}`} />
            <div className="mb-6 flex flex-wrap items-end gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/quality')}>Back</Button>
                <Field label="From" htmlFor="p-from"><input id="p-from" type="date" max={to} value={from} onChange={(e) => setFrom(e.target.value)} /></Field><Field label="To" htmlFor="p-to"><input id="p-to" type="date" max={f.today} value={to} onChange={(e) => setTo(e.target.value)} /></Field>
                <Button quiet disabled={!from || !to || from > to} onClick={() => router.visit(`/centre/checks/folder?from=${from}&to=${to}`)}>Show</Button><Button icon={Printer} onClick={() => window.print()}>Print or save</Button></div>
            <header className="border-b-2 border-ink pb-5"><OwnLogo logo={look.logo} className="mb-2 h-16 max-w-64 !p-0" /><p className="font-head text-2xl font-bold break-words">{f.centre}</p><h1 className="mt-2 text-3xl">Checks and policies</h1><p className="mt-1 text-lg">{day(f.from)} to {day(f.to)}</p></header>
            <Tiles tiles={[{ area: 'centres', icon: ListChecks, value: share(n.inTime, n.walks), label: 'Walks in time', note: `${n.inTime} of ${n.walks}` }, { area: 'money', icon: Eye, value: share(n.good, n.seen), label: 'Points that were fine', note: `${n.good} of ${n.seen}` }, { area: 'day', icon: Wrench, value: share(n.repairedInTime, n.repaired), label: 'Repaired in time', note: `${n.repairedInTime} of ${n.repaired}` }, { area: 'control', icon: BookOpenCheck, value: share(n.has, n.must), label: 'Policies read, today', note: `${n.has} of ${n.must}` }]} />
            <nav aria-label="Parts" className="mt-4 flex flex-wrap gap-2 print:hidden">{[['walks', 'Walks'], ['repairs', 'Repairs'], ['policies', 'Policies'], ['risks', 'Risks']].map(([k, w]) => <a key={k} href={`#${k}`} className="inline-flex min-h-11 items-center rounded-2xl border-[1.5px] border-line px-4 font-semibold">{w}</a>)}</nav>
            {some && <ChartCard className="mt-4 break-inside-avoid" title="Walks, in time and late" note="Per month. Late: more days since the walk before than the list says. A list that waits today counts as late" first="Month" labels={f.months.labels} series={series}><ColumnChart label="Walks per month, in time and late" labels={f.months.labels} series={series} /></ChartCard>}
            <Part id="walks" title={`Walks, ${f.walks.length}`} none={f.walks.length ? null : 'None in this time.'}><ul className="grid gap-2.5">{f.walks.map((w) => <li key={w.id} className="break-inside-avoid break-words"><b>{day(w.at)}, {w.list}, {w.place}:</b> {w.good} of {w.seen} fine, {w.by}{w.sent && ` (kept on a phone, sent ${day(w.sent)})`}.{w.missing.length > 0 && ` Not fine: ${w.missing.join('; ')}.`}</li>)}</ul></Part>
            <Part id="repairs" title={`Repairs, ${f.repairs.length}`} none={f.repairs.length ? null : 'None in this time.'}><ul className="grid gap-4">{f.repairs.map((r) => { const s = stand(r); return (
                <li key={r.id} data-testid="repair" className="break-inside-avoid"><div className="flex flex-wrap items-center gap-2"><b className="min-w-48 flex-1 break-words">{r.title}</b><Pill area={s.area}>{s.words}</Pill></div><p className="break-words">{r.who}, until {day(r.due)}{r.done && `. Done ${day(r.done)}: ${r.note}`}.{r.look === 'fine' && ` Looked at by ${r.looked}${r.alone ? ', who did it too: nobody else was there' : ', somebody else'}.`}</p><div className="mt-1.5 flex flex-wrap gap-5"><Pictures title="Before" of={r.before} r={r} /><Pictures title={r.look === 'back' ? 'Sent back' : 'After'} of={r.after} r={r} /></div></li>); })}</ul></Part>
            <Part id="policies" title="Policies today" none={f.policies.length ? null : 'No policy counts today.'}><ul className="grid gap-2">{f.policies.map((p) => <li key={p.id} className="break-words"><b>{p.name}:</b> version {p.number}. {p.over ? 'Its last day has passed:' : 'Counts until'} {p.until && day(p.until)}. Read by {p.readers} of {p.people}.</li>)}</ul></Part>
            <Part id="risks" title={`Risks, ${f.risks.length}`} none={f.risks.length ? null : 'None is written down.'}><ul className="grid gap-2">{f.risks.map((r) => <li key={r.id} className="break-inside-avoid break-words"><b>{r.number}. {r.title}:</b> {r.open ? `${levelSays[r.level].words.toLowerCase()}, ${r.size} of 9 (${f.words.likely[r.likely - 1]}, ${f.words.bad[r.bad - 1]}). ${r.who} looks again on ${day(r.look)}${r.late ? ', which has passed' : ''}.` : `over. At first ${r.first} of 9.`}</li>)}</ul></Part>
            {f.findings > 0 && <p className="mt-5"><b>{f.findings} {f.findings === 1 ? 'finding' : 'findings'} of an inspection</b> {f.findings === 1 ? 'is' : 'are'} still open. They stand under Inspections.</p>}
            {f.more && <p className="mt-5"><b>There is more.</b> Only the newest 200 stand here. Choose a shorter time to see all.</p>}
            <p className="mt-5">This folder shows what stands in the program, also what is late. It is no certificate, and it does not say that the centre meets a standard. The lists and policies are the centre&rsquo;s own. No name of a patient stands in it.</p>
            <p className="mt-3 text-mute">Made on {day(f.today)} by {by}</p>
        </main>
    );
}
