import { employerRules, employerSays, type Check, type EmployersBoard } from '@bwm/domain/employers';
import { router, useForm } from '@inertiajs/react';
import { Building2, CalendarDays, ChevronRight, FilePenLine, Plus, ReceiptText, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { CentreShell } from '@/kit/CentreShell';
import { dayText, taking } from '@/kit/employers';
import { List } from '@/kit/List';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small, taken, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

export interface Agreement { name: string; contact: string; address: string; vat_number: string; agreed_on: string; until: string; pay_days: number; checks: { name: string; price: string; vat_kind: string }[] }
const vat: [string, string][] = [['standard', 'With VAT'], ['exempt', 'No VAT, exempt'], ['zero', 'VAT 0%']];
export const empty: Agreement = { name: '', contact: '', address: '', vat_number: '', agreed_on: '', until: '', pay_days: 30, checks: [{ name: 'Health check for work', price: '', vat_kind: 'standard' }] };
export const priced = (c: Check) => ({ name: c.name, price: String(c.cents / 100), vat_kind: c.vat_kind });

/** What was agreed on paper. The name of each check is what the employer reads on the invoice. */
export function AgreementForm({ start, id, today, onBack }: { start: Agreement; id: string | null; today: string; onBack: () => void }) {
    const form = useForm<Agreement>(start);
    const e = form.errors as Record<string, string | undefined>;
    const text = (k: 'name' | 'contact' | 'address' | 'vat_number', label: string, unit: string, max: number) => <Field label={label} unit={unit} htmlFor={`e-${k}`} error={e[k]}><input id={`e-${k}`} maxLength={max} autoComplete="off" value={form.data[k]} onChange={(ev) => { form.setData(k, ev.target.value); form.clearErrors(k); }} /></Field>;
    const set = (i: number, k: 'name' | 'price' | 'vat_kind', v: string) => { form.setData('checks', form.data.checks.map((c, n) => (n === i ? { ...c, [k]: v } : c))); form.clearErrors(); };
    const done = { onSuccess: (p: { props: Record<string, unknown> }) => { if (taken(p)) onBack(); } };
    return (
        <form noValidate className="grid gap-4" onSubmit={(ev) => { ev.preventDefault(); if (id) form.put(`/centre/employers/${id}`, done); else form.post('/centre/employers', done); }}>
            <div className="grid gap-4 sm:grid-cols-2">{text('name', 'Name of the employer', 'as on the invoice', 120)}{text('contact', 'Whom do you call?', 'name and phone', 160)}{text('address', 'Address', 'for the invoice', 300)}{text('vat_number', 'VAT number', 'if they have one', 10)}</div>
            <div className="grid gap-4 sm:grid-cols-3"><Field label="Agreement signed on" htmlFor="e-agreed" error={e.agreed_on}><input id="e-agreed" type="date" max={today} value={form.data.agreed_on} onChange={(ev) => { form.setData('agreed_on', ev.target.value); form.clearErrors('agreed_on'); }} /></Field>
                <Field label="Last day" unit="at most 12 months" htmlFor="e-until" error={e.until}><input id="e-until" type="date" min={today} value={form.data.until} onChange={(ev) => { form.setData('until', ev.target.value); form.clearErrors('until'); }} /></Field>
                <Field label="They pay within" htmlFor="e-pay" error={e.pay_days}><select id="e-pay" value={form.data.pay_days} onChange={(ev) => form.setData('pay_days', Number(ev.target.value))}>{employerRules.payDays.map((n) => <option key={n} value={n}>{n} days</option>)}</select></Field></div>
            <fieldset className="grid gap-3"><legend className="mb-1.5 font-semibold">What do you do for them? <span className="font-normal text-mute">The employer reads the name. Never name an illness</span></legend>
                {form.data.checks.map((c, i) => <div key={i} className="grid items-start gap-3 rounded-2xl border-[1.5px] border-line p-3 sm:grid-cols-[2fr_1fr_1fr_auto]">
                    <Field label="Name" htmlFor={`c-name-${i}`} error={e[`checks.${i}.name`]}><input id={`c-name-${i}`} maxLength={80} autoComplete="off" value={c.name} onChange={(ev) => set(i, 'name', ev.target.value)} /></Field>
                    <Field label="Price" unit="with VAT" htmlFor={`c-price-${i}`} error={e[`checks.${i}.price`]}><input id={`c-price-${i}`} inputMode="decimal" autoComplete="off" value={c.price} onChange={(ev) => set(i, 'price', ev.target.value)} /></Field>
                    <Field label="VAT" htmlFor={`c-vat-${i}`} error={e[`checks.${i}.vat_kind`]}><select id={`c-vat-${i}`} value={c.vat_kind} onChange={(ev) => set(i, 'vat_kind', ev.target.value)}>{vat.map(([k, w]) => <option key={k} value={k}>{w}</option>)}</select></Field>
                    {form.data.checks.length > 1 && <Button quiet icon={Trash2} className="sm:mt-7" aria-label={`Take out ${c.name || `line ${i + 1}`}`} onClick={() => form.setData('checks', form.data.checks.filter((_, n) => n !== i))} />}</div>)}
                {form.data.checks.length < employerRules.checksMost && <Button quiet icon={Plus} className="sm:justify-self-start" onClick={() => form.setData('checks', [...form.data.checks, { name: '', price: '', vat_kind: 'standard' }])}>One more</Button>}{wrong(e.checks)}</fieldset>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onBack}>Back</Button><Button type="submit" className="min-h-14 max-sm:flex-1" disabled={form.processing}>{id ? 'Save' : 'Let the employer in'}</Button></div>
        </form>
    );
}

/** Employers of the centre: who comes, who still needs a paper, and the money. */
export default function Employers({ board: b, ...frame }: CentreFrame & { board: EmployersBoard }) {
    const [add, setAdd] = useState(false);
    const on = b.employers.filter((e) => e.state === 'on').length;
    const next = b.days[0];
    const coming = b.days.reduce((n, d) => n + d.booked, 0);
    const series = [{ name: 'Came', values: b.months.came }, { name: 'Did not come', values: b.months.missed }];
    return (
        <CentreShell at="employers" title="Employers" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{b.noPaper.length ? `${b.noPaper.length} ${b.noPaper.length === 1 ? 'person waits' : 'people wait'} for a paper` : next ? `Next: ${next.employer}` : on ? 'No group is planned' : 'Work with employers near you'}</h2><p className="mt-1 text-lg">{next && !b.noPaper.length ? dayText(next) : 'They book a whole group. They learn who is fit for work, never why, and only after a yes.'}</p></div>
                {next && <Button icon={CalendarDays} className="max-sm:w-full" onClick={() => router.visit(`/centre/employers/days/${next.id}`)}>Open the next day</Button>}{!next && b.may.keep && !add && <Button icon={Plus} className="max-sm:w-full" onClick={() => setAdd(true)}>Let an employer in</Button>}</section>
            {add && <Card area="setup" title="Let an employer in" note="First sign an agreement with them, on paper. We do not write it for you" className="mt-4"><AgreementForm start={empty} id={null} today={b.today} onBack={() => setAdd(false)} /></Card>}
            <Tiles tiles={[{ area: 'centres', icon: Building2, value: String(on), label: 'Employers' }, { area: 'control', icon: CalendarDays, value: String(coming), label: 'People with a time', note: next ? `Next on ${day(next.day)}` : undefined }, { area: 'support', icon: FilePenLine, value: String(b.noPaper.length), label: 'Without a paper', note: b.noYes === null ? '30 days' : `${b.noYes} signed, no yes yet` },
                b.money ? { area: 'money', icon: ReceiptText, value: money(b.money.open), label: 'Still to be paid', note: b.money.late ? `${money(b.money.late)} is late` : 'Nothing is late' } : { area: 'money', icon: ReceiptText, value: String(b.months.came.at(-1) ?? 0), label: 'Came this month' }]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                {b.noPaper.length > 0 && <Card area="day" title="A doctor has to decide" note="They came, and no paper is signed"><ul className="grid max-h-96 gap-2.5 overflow-y-auto" tabIndex={0} aria-label="Without a paper">{b.noPaper.map((p) => <li key={`${p.worker}${p.dayId}`}><button type="button" className="flex min-h-14 w-full items-center gap-3 rounded-2xl border-[1.5px] border-line p-3 text-left hover:border-k-light" onClick={() => router.visit(`/centre/employers/people/${p.worker}`)}><span className="min-w-0 flex-1 break-words"><b className="font-head text-lg">{p.name}</b><span className="block text-mute">{p.employer}, {day(p.day)}{!p.filed && '. No file yet'}</span></span><ChevronRight aria-hidden className="shrink-0 text-mute" /></button></li>)}</ul></Card>}
                {b.money && b.money.toInvoice.length > 0 && <Card area="money" title="Months to invoice" note="One invoice for each employer"><ul className="grid gap-2.5">{b.money.toInvoice.map((r) => <li key={r.employer} className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border-[1.5px] border-line p-3"><span className="min-w-40 flex-1 break-words"><b className="font-head text-lg">{r.name}</b><span className="block text-mute">Until {r.title}: {r.people} {r.people === 1 ? 'person' : 'people'}, {money(r.cents)}</span></span><Button className={small} aria-label={`Make the invoice for ${r.name}`} onClick={() => router.post(`/centre/employers/${r.employer}/invoices`, { month: r.month })}>Make it</Button></li>)}</ul></Card>}
                <Card title="Days that come">{b.days.length ? <ul className="grid gap-2.5">{b.days.map((d) => <li key={d.id}><button type="button" className="flex min-h-14 w-full items-center gap-3 rounded-2xl border-[1.5px] border-line p-3 text-left hover:border-k-light" onClick={() => router.visit(`/centre/employers/days/${d.id}`)}><span className="min-w-0 flex-1 break-words"><b className="font-head text-lg">{d.employer}</b><span className="block">{dayText(d)}</span><span className="block text-mute">{taking(d)}</span></span><ChevronRight aria-hidden className="shrink-0 text-mute" /></button></li>)}</ul> : <p>None. Open an employer to make a day.</p>}</Card>
                <ChartCard className={(Number(b.noPaper.length > 0) + Number(!!b.money?.toInvoice.length)) % 2 ? 'lg:col-span-2' : ''} title="Who came" note="People of all employers, 6 months" first="Month" labels={b.months.labels} series={series}><ColumnChart label="Who came" labels={b.months.labels} series={series} /></ChartCard>
            </div>
            <Card title="All employers" className="mt-4" action={b.may.keep && !add && next ? <Button quiet icon={Plus} className="!min-h-11" onClick={() => setAdd(true)}>New</Button> : undefined}><List rows={b.employers} id={(e) => e.id} caption="All employers" empty="No employer is here yet." columns={[
                { title: 'Employer', cell: (e) => <b className="font-head text-lg break-words">{e.name}</b> }, { title: 'Now', cell: (e) => <Pill area={employerSays(e).area}>{employerSays(e).words}</Pill> }, { title: 'People', right: true, cell: (e) => e.workers }, ...(b.money ? [{ title: 'Owes', right: true, cell: (e: EmployersBoard['employers'][number]) => (e.owes ? money(e.owes) : '') }] : []),
                { title: '', right: true, cell: (e) => <Button quiet className={small} aria-label={`Open ${e.name}`} onClick={() => router.visit(`/centre/employers/${e.id}`)}>Open</Button> }]} /></Card>
        </CentreShell>
    );
}
