import { kindWords, reasonWords, sideSays, sideWords, stopsUs, type SideKind, type SidePage, type SideReason, type SideRow } from '@bwm/domain/claim-trial';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, CircleAlert, CircleCheckBig, Coins, ListChecks, Scale } from 'lucide-react';
import { useState } from 'react';
import { BarList } from '@/kit/charts';
import { CentreShell } from '@/kit/CentreShell';
import { when } from '@/kit/lab';
import { List } from '@/kit/List';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { chip } from '@/kit/passport';
import { Chips, small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

/** First what the other system says. Ours comes up only when it says something else. */
function Say({ r, onDone }: { r: SideRow; onDone: () => void }) {
    const form = useForm({ kind: '' as SideKind | '', amount: '', reason: '' as SideReason | '', words: '' });
    const differs = form.errors.reason !== undefined || form.data.reason !== '';
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, reason: d.reason || null } as never)); form.post(`/centre/claims/${r.id}/side`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Chips label="What does the other system say?" options={Object.entries(kindWords) as [SideKind, string][]} value={form.data.kind} onPick={(kind) => { form.setData((d) => ({ ...d, kind, reason: '' })); form.clearErrors(); }} error={form.errors.kind} />
            {form.data.kind === 'less' && <Field label="How much does it pay?" unit={`of ${money(r.cents)}`} htmlFor="side-amount" error={form.errors.amount}><input id="side-amount" inputMode="decimal" maxLength={15} autoComplete="off" value={form.data.amount} onChange={(e) => { form.setData((d) => ({ ...d, amount: e.target.value, reason: '' })); form.clearErrors(); }} /></Field>}
            {differs && <><Chips label="Why are they different?" options={Object.entries(reasonWords).map(([k, v]): [SideReason, string] => [k as SideReason, v.title])} value={form.data.reason} onPick={(reason) => form.setData('reason', reason)} error={form.errors.reason} />
                <Field label="In a few words" htmlFor="side-words" error={form.errors.words}><input id="side-words" maxLength={300} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field></>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>{differs ? 'Write it down' : 'Compare'}</Button></div>
        </form>
    );
}

function Row({ r, open, onOpen }: { r: SideRow; open: boolean; onOpen: (id: string) => void }) {
    return (
        <li className={`min-w-0 rounded-2xl border-[1.5px] p-3.5 ${stopsUs(r) ? 'border-bad bg-[#fff5f6]' : 'border-line'}`}>
            <div className="flex flex-wrap items-start justify-between gap-3"><div className="min-w-0 flex-1"><Pill area={sideSays[r.state].area}>{sideSays[r.state].words}</Pill><b className="mt-1.5 block font-head text-lg break-words">{r.patient}, bill {r.bill}</b><span className="block break-words text-mute">{r.scheme}, {day(r.day)}, {money(r.cents)}</span></div>
                {!open && <Button quiet={r.state === 'same'} className={small} aria-label={`Compare bill ${r.bill}`} onClick={() => onOpen(r.id)}>{r.state === 'todo' ? 'Compare' : 'Again'}</Button>}</div>
            {r.theirs && r.ours && <dl className="mt-2 grid grid-cols-2 gap-3"><div className="min-w-0 rounded-xl bg-k-tint p-2.5"><dt className="text-mute">The other system</dt><dd className="font-semibold break-words">{sideWords(r.theirs, money)}</dd></div><div className="min-w-0 rounded-xl bg-k-tint p-2.5"><dt className="text-mute">Ours</dt><dd className="font-semibold break-words">{sideWords(r.ours, money)}</dd></div></dl>}
            {r.theirs?.reason && <p className="mt-2 break-words"><b>{reasonWords[r.theirs.reason].title}.</b> {r.theirs.words}</p>}
            {r.state === 'moved' && <p className="mt-2 font-semibold">Ours has a newer answer now. Compare it again.</p>}
            {r.theirs && <p className="mt-1 text-mute">{r.theirs.by}, {when(r.theirs.at)}</p>}
            {open && <Say r={r} onDone={() => onOpen('')} />}
        </li>
    );
}

/** Before a centre leaves its old system: do both say the same, and is the money right to the cent? */
export default function ClaimSides({ page: p, joint, ...frame }: CentreFrame & { page: SidePage; /** May open the page with the laboratory. */ joint: boolean }) {
    const [only, setOnly] = useState<'all' | SideRow['state']>('all');
    const [open, setOpen] = useState('');
    const n = p.numbers;
    const m = p.money;
    const rows = p.rows.filter((r) => only === 'all' || r.state === only);
    const ready = p.schemes.filter((s) => s.enough).length;
    const owed = p.schemes.filter((s) => s.open > 0).sort((a, b) => b.open - a.open);
    return (
        <CentreShell at="claims" title="Side by side" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/claims')}>All claims</Button>{joint && <Button quiet icon={Scale} onClick={() => router.visit('/centre/switching')}>With the laboratory</Button>}</div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{n.many === 0 ? 'No claim has gone out yet' : n.open ? `${n.open} ${n.open === 1 ? 'claim needs' : 'claims need'} a look` : n.done < n.many ? `${n.many - n.done} still to compare` : 'Both systems say the same'}</h2>
                <p className="mt-1 text-lg">Look in your old system, and type what it says. Keep it until {p.aim} claims in a row are right for each medical aid.</p></section>
            <Tiles tiles={[{ area: 'centres', icon: ListChecks, value: `${n.done} of ${n.many}`, label: 'Compared', note: `${p.days} days` }, { area: 'money', icon: CircleCheckBig, value: String(n.same), label: 'The same to the cent' }, { area: 'support', icon: CircleAlert, value: String(n.open), label: 'Need a look' }, { area: 'control', icon: Coins, value: String(m.items.length + m.more), label: 'Money does not fit', note: `${m.looked} claims checked` }]} />
            {p.gone.length > 0 && <Card area="support" title="Cancelled here, but still at the medical aid" note="Take them back, or they can still pay" className="mt-4"><ul className="grid gap-2.5 lg:grid-cols-2">{p.gone.map((g) => <li key={g.id} className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><span className="min-w-0"><b className="font-head text-lg break-words">{g.patient}, bill {g.bill}</b><span className="block break-words text-mute">{g.scheme}, {money(g.cents)}</span></span><Button className={small} aria-label={`Open the cancelled claim of bill ${g.bill}`} onClick={() => router.visit(`/centre/claims/${g.id}`)}>Open</Button></li>)}</ul></Card>}
            <Card title="Claims" note="What needs a look stands first" className="mt-4">
                <div role="group" aria-label="Which ones" className="mb-3 flex flex-wrap gap-2">{([['all', 'All'], ...Object.entries(sideSays).map(([k, v]) => [k, v.words])] as ['all' | SideRow['state'], string][]).map(([k, w]) => <button key={k} type="button" aria-pressed={only === k} className={chip(only === k)} onClick={() => setOnly(k)}>{w}</button>)}</div>
                {rows.length === 0 ? <p>None here.</p> : <ul aria-label="Claims to compare" tabIndex={0} className={`grid items-start gap-2.5 lg:grid-cols-2 ${open ? '' : 'max-h-[46rem] overflow-y-auto'}`}>{rows.map((r) => <Row key={r.id} r={r} open={open === r.id} onOpen={setOpen} />)}</ul>}
            </Card>
            <Card area="setup" title="Medical aids" note={`${ready} of ${p.schemes.length} have ${p.aim} in a row`} className="mt-4">
                <List rows={p.schemes} id={(s) => s.name} caption="Medical aids" empty="None yet." columns={[
                    { title: 'Medical aid', cell: (s) => <span><b className="font-head text-lg break-words">{s.name || 'No name'}</b>{s.does && <span className="block text-mute">Made up. {s.does}</span>}</span> },
                    { title: 'In a row', cell: (s) => <Pill area={s.enough ? 'money' : 'day'}>{s.enough ? p.aim : s.inRow} of {p.aim}</Pill> },
                    { title: 'Asked', right: true, cell: (s) => <span className="tabular-nums whitespace-nowrap">{money(s.asked)}</span> }, { title: 'They paid', right: true, cell: (s) => <span className="tabular-nums whitespace-nowrap">{money(s.came)}</span> },
                    { title: 'Others paid', right: true, cell: (s) => <span className="tabular-nums whitespace-nowrap">{money(s.own)}</span> }, { title: 'Credited', right: true, cell: (s) => <span className="tabular-nums whitespace-nowrap">{money(s.credited)}</span> }, { title: 'Open', right: true, cell: (s) => <span className="tabular-nums whitespace-nowrap">{money(s.open)}</span> },
                ]} />
            </Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area={m.items.length ? 'support' : 'money'} title={m.items.length ? 'Money that does not fit' : 'The money fits to the cent'} note="Bill, claim, answer, payment, own part and credit">
                    <dl className="grid gap-1.5">{([['Asked for', m.sum.asked], ['The medical aid paid', m.sum.came], ['The patient or others paid', m.sum.own], ['Taken off with a credit note', m.sum.credited], ['Still open', m.sum.open]] as const).map(([k, v]) => <div key={k} className="flex justify-between gap-3 border-b border-line pb-1.5"><dt>{k}</dt><dd className="font-semibold tabular-nums">{money(v)}</dd></div>)}</dl>
                    <p className="mt-2 flex items-center gap-2 font-semibold"><Scale size={20} aria-hidden className="shrink-0" />{m.fits ? 'The first line is the sum of the other four.' : 'The lines do not add up. Call our help.'}</p>
                    {m.items.length > 0 && <ul aria-label="Money that does not fit" className="mt-3 grid gap-2.5">{m.items.map((i, k) => <li key={k} className={`rounded-2xl border-[1.5px] p-3.5 ${i.hard ? 'border-bad bg-[#fff5f6]' : 'border-warn bg-[#fffaf0]'}`}><div className="flex flex-wrap justify-between gap-2"><b className="min-w-0 break-words">{i.title}</b><b className="tabular-nums">{money(i.cents)}</b></div><p>Bill {i.bill}. {i.text}</p><p className="font-semibold">{i.next}</p><Button quiet className={`mt-2 ${small}`} aria-label={`Open the claim of bill ${i.bill}`} onClick={() => router.visit(`/centre/claims/${i.claimId}`)}>Open</Button></li>)}</ul>}
                    {m.more > 0 && <p className="mt-2">And {m.more} more. Repair these first.</p>}
                </Card>
                {owed.length > 0 && <Card title="Still open, by medical aid" note="What nobody has paid yet"><BarList rows={owed.map((s) => ({ name: s.name || 'No name', value: s.open, note: `of ${money(s.asked)}` }))} format={money} /></Card>}
            </div>
        </CentreShell>
    );
}
