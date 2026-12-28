import { betterHead, checkSays, checkWhats, checkWhen, firstResults, outOf100, type BetterPage, type CheckRow, type CheckWhat, type FirstResult } from '@bwm/domain/claim-start';
import { money } from '@bwm/domain/place';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, CircleAlert, Clock, Hourglass, Plus, ShieldCheck, Target, Undo2, X } from 'lucide-react';
import { useState } from 'react';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

const at = '/centre/claims/better';

function CheckForm({ p, scheme, onDone }: { p: BetterPage; scheme: string; onDone: () => void }) {
    const form = useForm({ scheme, service: '', what: 'always' as CheckWhat, number: '', words: '', key: crypto.randomUUID() });
    const ask = checkWhats[form.data.what].number;
    return (
        <Card title="Write a check" note="It warns before a claim is finished. A person decides" className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(at, { preserveScroll: true, onSuccess: (r) => { if (taken(r)) onDone(); } }); }}>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Medical aid" htmlFor="c-scheme" error={form.errors.scheme}><select id="c-scheme" value={form.data.scheme} onChange={(e) => form.setData('scheme', e.target.value)}><option value="">Every medical aid</option>{p.schemes.map((s) => <option key={s} value={s}>{s}</option>)}</select></Field>
                    <Field label="Service" htmlFor="c-service" error={form.errors.service}><select id="c-service" value={form.data.service} onChange={(e) => form.setData('service', e.target.value)}><option value="">Every service</option>{p.services.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</select></Field>
                    <Field label="When does it warn?" htmlFor="c-what" error={form.errors.what}><select id="c-what" value={form.data.what} onChange={(e) => { form.setData((d) => ({ ...d, what: e.target.value as CheckWhat, number: '' })); form.clearErrors(); }}>{(Object.entries(checkWhats) as [CheckWhat, { title: string }][]).map(([k, w]) => <option key={k} value={k}>{w.title}</option>)}</select></Field>
                    {ask && <Field label={ask} htmlFor="c-number" error={form.errors.number}><input id="c-number" inputMode="decimal" maxLength={12} autoComplete="off" value={form.data.number} onChange={(e) => { form.setData('number', e.target.value); form.clearErrors('number'); }} /></Field>}
                </div>
                <Field label="What has somebody to look at?" htmlFor="c-words" error={form.errors.words}><input id="c-words" maxLength={120} autoComplete="off" placeholder="For example: Ask for the letter first" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
                <p className="text-mute">Never write the name of a patient here.</p>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={ShieldCheck} className="max-sm:flex-1" disabled={form.processing}>Try it on old claims</Button></div>
            </form>
        </Card>
    );
}

function One({ c, p }: { c: CheckRow; p: BetterPage }) {
    const says = checkSays(c, p.few);
    const n = c.right + c.wrong;
    return (
        <li className="min-w-0 rounded-2xl border-[1.5px] border-line p-3.5" data-testid="check">
            <div className="flex flex-wrap items-start justify-between gap-2"><b className="min-w-0 flex-1 font-head text-lg break-words">{c.words}</b><Pill area={c.state === 'on' ? 'money' : 'day'} icon={c.state === 'on' ? Check : Clock}>{c.state === 'on' ? 'Warns' : 'Waits for a second person'}</Pill></div>
            <p className="break-words text-mute">{checkWhen(c, money)}</p>
            <div className="mt-2.5 flex h-3 overflow-hidden rounded-full bg-line" role="img" aria-label={`${c.right} rightly, ${c.wrong} for nothing`}>{n > 0 && <><span className="bg-k" style={{ width: `${(100 * c.right) / n}%` }} /><span className="bg-[#ffb300]" style={{ width: `${(100 * c.wrong) / n}%` }} /></>}</div>
            <p className="mt-1.5">In {p.back} days it would have warned <b>{n}</b> {n === 1 ? 'time' : 'times'}: <b>{c.right}</b> came back, <b>{c.wrong}</b> {c.wrong === 1 ? 'was' : 'were'} paid at once.</p>
            <p className="mt-1"><Pill area={says.area}>{says.words}</Pill></p>
            <p className="mt-1.5 text-mute">{c.by}, {day(c.day)}{c.onBy && `. Turned on by ${c.onBy}`}</p>
            <div className="mt-2.5 flex flex-wrap gap-2.5">
                {c.state === 'draft' && !c.mine && <Button className={small} icon={Check} aria-label={`Turn it on: ${c.words}`} onClick={() => router.post(`${at}/${c.id}/on`, {}, { preserveScroll: true })}>Turn it on</Button>}
                {c.state === 'draft' && c.mine && <p className="self-center">A colleague who works with claims turns it on.</p>}
                <Button quiet className={small} icon={X} aria-label={`${c.state === 'on' ? 'Turn it off' : 'Throw it away'}: ${c.words}`} onClick={() => router.post(`${at}/${c.id}/off`, {}, { preserveScroll: true })}>{c.state === 'on' ? 'Turn it off' : 'Throw it away'}</Button>
            </div>
        </li>
    );
}

/** How many claims are paid at the first try, what comes back most, and checks that this centre makes itself. */
export default function ClaimsBetter({ page: p, ...frame }: CentreFrame & { page: BetterPage }) {
    const [write, setWrite] = useState<string | null>(null);
    const head = betterHead(p);
    const n = p.numbers;
    const now = outOf100(n.paid, n.known);
    const series = [{ name: 'Paid at the first try', values: p.weeks.paid }, { name: 'Came back', values: p.weeks.back }];
    const open = (scheme: string) => { setWrite(scheme); window.scrollTo({ top: 0 }); };
    const kinds = (Object.entries(p.kinds) as [FirstResult, number][]).map(([k, value]) => ({ name: firstResults[k], value }));
    return (
        <CentreShell at="claims" title="Paid at the first try" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/claims')}>All claims</Button></div>
            {write !== null ? <CheckForm p={p} scheme={write} onDone={() => setWrite(null)} /> : (
                <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{head.title}</h2><p className="mt-1 max-w-[62ch] text-lg break-words">{head.text}</p></div><Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => open('')}>Write a check</Button></section>
            )}
            <Tiles tiles={[
                { area: 'money', icon: Target, value: now === null ? 'None yet' : `${now}%`, label: 'Paid at the first try', note: `${n.known} answers in ${p.days} days` }, { area: 'support', icon: Undo2, value: String(n.known - n.paid), label: 'Came back', note: `${p.days} days` },
                { area: 'day', icon: Hourglass, value: String(n.waits), label: 'Wait for an answer', note: 'On their way' }, { area: 'centres', icon: ShieldCheck, value: String(p.checks.filter((c) => c.state === 'on').length), label: 'Own checks', note: 'That warn now' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="support" title="What comes back most" note={`${n.bad} of ${n.all} claims in ${p.back} days`}>{p.reasons.length ? <ul className="grid gap-2.5">{p.reasons.map((r, i) => <li key={i} className="rounded-2xl border-[1.5px] border-line p-3.5" data-testid="reason"><div className="flex items-start justify-between gap-3"><b className="min-w-0 break-words">{r.words || firstResults[r.result]}</b><b className="num font-head text-2xl">{r.many}</b></div><p className="break-words text-mute">{r.scheme || 'No medical aid written'}. {firstResults[r.result]}</p><Button quiet className={`${small} mt-2`} aria-label={`Write a check for: ${r.words || firstResults[r.result]}`} onClick={() => open(r.scheme)}>Write a check</Button></li>)}</ul> : <p>Nothing came back.</p>}</Card>
                <Card area="money" title="Your own checks" note="They warn. They never change a claim">{p.checks.length ? <ul className="grid gap-2.5">{p.checks.map((c) => <One key={c.id} c={c} p={p} />)}</ul> : <p>None yet. Take something that came back twice, and write what somebody has to look at.</p>}
                    {p.off.length > 0 && <details className="mt-3"><summary className="min-h-11 cursor-pointer py-2 font-semibold">Turned off</summary><ul className="grid gap-1.5">{p.off.map((o) => <li key={o.id} className="break-words">{o.words} <span className="text-mute">{o.by}, {day(o.day)}</span></li>)}</ul></details>}</Card>
                <ChartCard title="By week" note="The first answer to each claim" first="Week from" labels={p.weeks.labels} series={series}><ColumnChart label="Claims by week" labels={p.weeks.labels} series={series} /></ChartCard>
                <Card title="How they came back" note={`${p.back} days`}>{kinds.length ? <BarList rows={kinds} /> : <p>Nothing came back.</p>}</Card>
            </div>
            <p className="mt-4 flex items-start gap-2 text-mute"><CircleAlert size={20} aria-hidden className="mt-0.5 shrink-0" />A claim is only sent as it was. Nothing here says which code pays more.</p>
        </CentreShell>
    );
}
