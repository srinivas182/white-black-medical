import { liveHead, mustHave, outOf100, startNeeds, startSays, type ClaimsLivePage, type StartRow } from '@bwm/domain/claim-start';
import { money } from '@bwm/domain/place';
import { verdicts, type LookRow } from '@bwm/domain/result-watch';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Building2, CircleAlert, Hourglass, Pencil, Play, RefreshCw, Square, Target } from 'lucide-react';
import { useState } from 'react';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { when } from '@/kit/lab';
import { day } from '@/kit/money';
import { small, taken, WordsForm } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

const at = '/hq/claims-live';

function Limit({ k, now, unit, label, onDone }: { k: string; now: number | null; unit?: string; label: string; onDone: () => void }) {
    const form = useForm({ key: k, value: now === null ? '' : String(now), source: '' });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`${at}/limits`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label={label} unit={unit} htmlFor="l-value" error={form.errors.value}><input id="l-value" inputMode="numeric" maxLength={6} autoComplete="off" className="sm:!w-40" value={form.data.value} onChange={(e) => { form.setData('value', e.target.value); form.clearErrors('value'); }} /></Field>
            <Field label="Who decided it, and when?" htmlFor="l-source" error={form.errors.source}><input id="l-source" maxLength={200} autoComplete="off" value={form.data.source} onChange={(e) => { form.setData('source', e.target.value); form.clearErrors('source'); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

function Look({ l, p, open, onOpen }: { l: LookRow; p: ClaimsLivePage; open: boolean; onOpen: (k: string) => void }) {
    return (
        <li data-testid="look" className={`min-w-0 rounded-2xl border-[1.5px] p-3.5 ${l.verdict === 'bad' ? 'border-bad bg-[#fff5f6]' : 'border-line'}`}>
            <div className="flex flex-wrap items-start justify-between gap-2"><b className="min-w-0 flex-1 font-head text-lg break-words">{l.title}</b><Pill area={verdicts[l.verdict].area}>{verdicts[l.verdict].words}</Pill></div>
            <p className="text-mute">{l.about}.</p>
            <p className="mt-1.5">{l.value === null ? `The number stays hidden: fewer than ${p.leastCentres} centres, or too few claims.` : <><b className="num font-head text-2xl">{l.value}</b> of 100, from {l.of} claims</>}</p>
            <p className="break-words">{l.limit === null ? 'Nobody has decided what is too much.' : <>Too much: more than <b>{l.limit}</b>. <span className="text-mute">{l.source}, {l.by}, {day(l.on!.slice(0, 10))}</span></>}</p>
            {p.decides && (open ? <Limit k={l.key} now={l.limit} unit="of 100" label="More than this is too much" onDone={() => onOpen('')} /> : <Button quiet icon={Pencil} className={`${small} mt-2`} aria-label={`Decide: ${l.title}`} onClick={() => onOpen(l.key)}>{l.limit === null ? 'Decide' : 'Change'}</Button>)}
        </li>
    );
}

function Begin({ r, onDone }: { r: StartRow; onDone: () => void }) {
    const form = useForm({ agreed: '', words: '', sure: false });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`${at}/${r.id}/open`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="Who of the centre said yes?" htmlFor="o-agreed" error={form.errors.agreed}><input id="o-agreed" maxLength={80} autoComplete="off" value={form.data.agreed} onChange={(e) => { form.setData('agreed', e.target.value); form.clearErrors('agreed'); }} /></Field>
            {r.needs.length > 0 && <Field label="Why can it begin without the rest?" htmlFor="o-words" error={form.errors.words}><input id="o-words" maxLength={200} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>}
            <label className="flex min-h-11 items-start gap-3"><input type="checkbox" className="mt-0.5 !size-6 shrink-0 accent-k" checked={form.data.sure} onChange={(e) => { form.setData('sure', e.target.checked); form.clearErrors('sure'); }} /><span>They know that claims of real patients go out from now on, and that HQ sees how many go well.</span></label>
            {form.errors.sure && <p role="alert" className="font-semibold text-bad">{form.errors.sure}</p>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Play} disabled={form.processing}>Open this centre</Button></div>
        </form>
    );
}

function Row({ r, p }: { r: StartRow; p: ClaimsLivePage }) {
    const [open, setOpen] = useState<'' | 'begin' | 'stop'>('');
    const n = r.numbers;
    const first = outOf100(n.paid ?? 0, n.known ?? 0);
    const can = p.decides && r.state !== 'open' && mustHave(r.needs).length === 0;
    return (
        <li className="min-w-0 rounded-2xl border-[1.5px] border-line p-3.5" data-testid="start">
            <div className="flex flex-wrap items-start justify-between gap-2"><b className="min-w-0 flex-1 font-head text-lg break-words">{r.name}</b><Pill area={startSays[r.state].area}>{startSays[r.state].words}</Pill></div>
            {r.state === 'open' && <dl className="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">{([['Sent', n.sent ?? 0], ['First try', first === null ? 'None yet' : `${first}%`], ['Wait', n.waits ?? 0], ['No answer', n.lost ?? 0]] as const).map(([t, v]) => <div key={t}><dt className="text-mute">{t}</dt><dd className="num font-head text-xl font-bold">{v}</dd></div>)}</dl>}
            {r.day && <p className="mt-1.5 break-words text-mute">{r.state === 'open' ? `Open since ${day(r.day)}, by ${r.by}. ${r.agreed} said yes` : `Stopped on ${day(r.day)}, by ${r.by}`}{r.words && `. ${r.words}`}</p>}
            {r.needs.length > 0 && <ul className="mt-2 grid gap-1.5">{r.needs.map((k) => <li key={k} className="break-words"><b>{startNeeds[k].title}.</b> {startNeeds[k].todo}{!startNeeds[k].hard && <span className="text-mute"> It can begin without it, with a reason.</span>}</li>)}</ul>}
            {open === 'begin' ? <Begin r={r} onDone={() => setOpen('')} /> : open === 'stop' ? <WordsForm path={`${at}/${r.id}/stop`} label="Why do you stop it?" button="Stop new claims" onDone={() => setOpen('')} /> : (
                <div className="mt-2.5 flex flex-wrap gap-2.5">
                    {can && <Button icon={Play} className={small} disabled={p.stops !== null} aria-label={`Let ${r.name} begin`} onClick={() => setOpen('begin')}>Let it begin</Button>}
                    {p.decides && r.state === 'open' && <Button quiet icon={Square} className={small} aria-label={`Stop ${r.name}`} onClick={() => setOpen('stop')}>Stop</Button>}
                    <Button quiet icon={RefreshCw} className={small} aria-label={`Look again: ${r.name}`} onClick={() => router.post(`${at}/${r.id}/count`, {}, { preserveScroll: true })}>Look again</Button>
                </div>
            )}
        </li>
    );
}

/** Real claims, centre by centre: who can begin, how they do, and when the next one has to wait. */
export default function ClaimsLive({ page: p, ...frame }: HqFrame & { page: ClaimsLivePage }) {
    const [change, setChange] = useState('');
    const [most, setMost] = useState(8);
    const head = liveHead(p);
    const n = p.numbers;
    const first = outOf100(n.paid, n.known);
    const series = [{ name: 'Paid at the first try', values: p.weeks.paid }, { name: 'Came back', values: p.weeks.back }];
    const known = p.schemes.rows.filter((s) => s.of > 0);
    const waits = p.schemes.rows.filter((s) => s.waits > 0).sort((a, b) => b.waits - a.waits);
    return (
        <HqShell at="links" title="Claims live" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/hq/claims-links')}>Claims links</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{head.title}</h2><p className="mt-1 max-w-[62ch] text-lg break-words">{head.text}</p>{p.counted && <p className="mt-2 text-mute">Counted {when(p.counted)}. No patient and no illness comes to HQ.</p>}</section>
            <Tiles tiles={[
                { area: 'centres', icon: Building2, value: `${n.open} of ${p.most.value}`, label: 'Centres open', note: n.ready ? `${n.ready} can begin` : 'Nobody waits' }, { area: 'money', icon: Target, value: first === null ? 'None yet' : `${first}%`, label: 'Paid at the first try', note: `The goal is ${p.aim}%` },
                { area: 'day', icon: Hourglass, value: String(n.waits), label: 'Wait for an answer', note: 'Claims of open centres' }, { area: 'support', icon: CircleAlert, value: String(n.lost), label: 'No answer', note: 'A person has to call' },
            ]} />
            {p.stops && <p className="mt-4 rounded-2xl bg-[#fff1cf] p-3.5 break-words" data-testid="stops"><b>The next centre has to wait.</b> {p.stops} Claims that are on their way go on.</p>}
            <Card title="Centres" note="A person opens each one. Nothing opens by itself" className="mt-4">
                {p.rows.length ? <ul className="grid items-start gap-2.5 lg:grid-cols-2">{p.rows.slice(0, most).map((r) => <Row key={r.id} r={r} p={p} />)}</ul> : <p>No centre works with claims yet.</p>}
                {p.rows.length > most && <Button quiet className="mt-3 w-full" onClick={() => setMost(most + 12)}>Show {Math.min(12, p.rows.length - most)} more</Button>}{p.more > 0 && <p className="mt-2 text-mute">And {p.more} more centres.</p>}
                <div className="mt-4 border-t border-line pt-3"><p>So many may be open at the same time: <b>{p.most.value}</b>. <span className="text-mute">{p.most.source ? `${p.most.source}, ${p.most.by}` : 'That is our plan for the beginning.'}</span></p>{p.decides && (change === 'most' ? <Limit k="most" now={p.most.value} label="How many centres?" onDone={() => setChange('')} /> : <Button quiet icon={Pencil} className={`${small} mt-2`} aria-label="Change how many centres may be open" onClick={() => setChange('most')}>Change</Button>)}</div>
            </Card>
            <Card title="May the next centre begin?" note={`The last ${p.days} days, all centres. When one is too high, nobody new can begin`} className="mt-4"><ul className="grid items-start gap-2.5 lg:grid-cols-2">{p.looks.map((l) => <Look key={l.key} l={l} p={p} open={change === l.key} onOpen={setChange} />)}</ul></Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="First answers by week" note={p.weeks.hidden ? `${p.weeks.hidden} ${p.weeks.hidden === 1 ? 'week is' : 'weeks are'} left out: fewer than ${p.leastCentres} centres` : 'All centres'} first="Week from" labels={p.weeks.labels} series={series}><ColumnChart label="First answers by week" labels={p.weeks.labels} series={series} /></ChartCard>
                <Card area="money" title="Paid at the first try, by medical aid" note={`${p.days} days`}>{known.length ? <BarList max={100} format={(v) => `${v}%`} rows={known.map((s) => ({ name: s.name, value: outOf100(s.paid, s.of) ?? 0, note: `${s.of} answers` }))} /> : <p>Nothing to show yet.</p>}{p.schemes.hidden > 0 && <p className="mt-3 text-mute">{p.schemes.hidden} left out: fewer than {p.leastCentres} centres.</p>}</Card>
                <Card area="day" title="Money that waits" note="Sent, and no answer yet. All centres together">{waits.length ? <BarList format={money} rows={waits.map((s) => ({ name: s.name, value: s.waits }))} /> : <p>Nothing to show yet.</p>}</Card>
            </div>
        </HqShell>
    );
}
