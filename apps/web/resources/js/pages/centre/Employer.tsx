import { employerRules, employerSays, type EmployerPage } from '@bwm/domain/employers';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, CalendarPlus, ChevronRight, PenLine, Plus, UserPlus } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { Bills, dayText, ListForm, People, taking } from '@/kit/employers';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken, WordsForm } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { AgreementForm, priced } from './Employers';

const stateWords = { invited: ['day', 'Invited'], ended: ['control', 'Invitation ended'], active: ['money', 'Can sign in'], stopped: ['control', 'Stopped'] } as const;

function NewDay({ e, onBack }: { e: EmployerPage; onBack: () => void }) {
    const form = useForm({ day: '', starts: '08:00', ends: '12:00', minutes: 20, at_once: 1, place: 'here' as 'here' | 'there', address: e.address, check: e.checks[0]?.key ?? '' });
    const er = form.errors as Record<string, string | undefined>;
    const field = (k: 'day' | 'starts' | 'ends', label: string, type: string) => <Field label={label} htmlFor={`d-${k}`} error={er[k]}><input id={`d-${k}`} type={type} min={type === 'date' ? e.today : undefined} max={type === 'date' ? e.until : undefined} value={form.data[k]} onChange={(ev) => { form.setData(k, ev.target.value); form.clearErrors(k); }} /></Field>;
    const [h, m] = [form.data.starts, form.data.ends].map((x) => Number(x.slice(0, 2)) * 60 + Number(x.slice(3, 5))) as [number, number];
    const room = Math.max(0, Math.floor((m - h) / form.data.minutes)) * form.data.at_once;
    return (
        <form noValidate className="grid gap-4" onSubmit={(ev) => { ev.preventDefault(); form.post(`/centre/employers/${e.id}/days`); }}>
            <Chips label="Where?" options={[['here', 'At our centre'], ['there', 'We go to them']]} value={form.data.place} onPick={(place) => form.setData('place', place)} />
            {form.data.place === 'there' && <Field label="Address" htmlFor="d-address" error={er.address}><input id="d-address" maxLength={200} value={form.data.address} onChange={(ev) => { form.setData('address', ev.target.value); form.clearErrors('address'); }} /></Field>}
            <Field label="What is done?" htmlFor="d-check" error={er.check}><select id="d-check" value={form.data.check} onChange={(ev) => form.setData('check', ev.target.value)}>{e.checks.map((c) => <option key={c.key} value={c.key}>{c.name}, {money(c.cents)}</option>)}</select></Field>
            <div className="grid gap-4 sm:grid-cols-3">{field('day', 'Day', 'date')}{field('starts', 'From', 'time')}{field('ends', 'To', 'time')}</div>
            <div className="grid gap-4 sm:grid-cols-2"><Field label="Time for each person" htmlFor="d-minutes" error={er.minutes}><select id="d-minutes" value={form.data.minutes} onChange={(ev) => form.setData('minutes', Number(ev.target.value))}>{employerRules.minutes.map((n) => <option key={n} value={n}>{n} minutes</option>)}</select></Field><Field label="People at the same time" htmlFor="d-once" error={er.at_once}><input id="d-once" type="number" min={1} max={20} value={form.data.at_once} onChange={(ev) => { form.setData('at_once', Number(ev.target.value)); form.clearErrors('at_once'); }} /></Field></div>
            <p className="rounded-2xl bg-k-tint p-3.5"><b>Room for {Number.isFinite(room) ? room : 0} people.</b> This day does not stand in the diary. Keep the doctor and the room free there.</p>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onBack}>Back</Button><Button type="submit" className="min-h-14 max-sm:flex-1" disabled={form.processing}>Open the day</Button></div>
        </form>
    );
}

function Invite({ id, onBack }: { id: string; onBack: () => void }) {
    const form = useForm({ name: '', phone: '' });
    return (
        <form noValidate className="mb-4 grid gap-3 rounded-2xl bg-k-tint p-4 sm:grid-cols-2" onSubmit={(ev) => { ev.preventDefault(); form.post(`/centre/employers/${id}/contacts`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onBack(); } }); }}>
            <Field label="Name" htmlFor="i-name" error={form.errors.name}><input id="i-name" maxLength={100} autoComplete="off" value={form.data.name} onChange={(ev) => { form.setData('name', ev.target.value); form.clearErrors('name'); }} /></Field><Field label="Phone" htmlFor="i-phone" error={form.errors.phone}><input id="i-phone" inputMode="tel" autoComplete="off" value={form.data.phone} onChange={(ev) => { form.setData('phone', ev.target.value); form.clearErrors('phone'); }} /></Field>
            <div className="flex flex-wrap gap-2.5 sm:col-span-2"><Button quiet onClick={onBack}>Back</Button><Button type="submit" disabled={form.processing}>Invite</Button></div>
        </form>
    );
}

/** One employer: agreement, people who sign in, the list, days and invoices. */
export default function Employer({ employer: e, ...frame }: CentreFrame & { employer: EmployerPage }) {
    const [form, setForm] = useState<'' | 'edit' | 'day' | 'invite' | 'list' | 'stop'>('');
    const says = employerSays(e);
    const on = e.state === 'on';
    const close = () => setForm('');
    const filed = e.workers.filter((w) => w.filed).length;
    return (
        <CentreShell at="employers" title="Employer" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/employers')}>All employers</Button></div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><Pill area={says.area}>{says.words}</Pill><h2 className="mt-1.5 text-3xl break-words">{e.name}</h2><p className="mt-1 text-lg break-words">{e.stopped ? `Stopped: ${e.stopped.why}` : `Until ${day(e.until)}. Call ${e.contact}`}</p></div>{on && form !== 'day' && <Button icon={CalendarPlus} className="max-sm:w-full" onClick={() => setForm('day')}>New day for a group</Button>}</section>
            {form === 'day' && <Card area="day" title="New day for a group" className="mt-4"><NewDay e={e} onBack={close} /></Card>}
            {form === 'edit' && <Card area="setup" title="Change the agreement" note="Write down only what you both signed" className="mt-4"><AgreementForm id={e.id} today={e.today} start={{ name: e.name, contact: e.contact, address: e.address, vat_number: e.vatNumber, agreed_on: e.agreedOn, until: e.until, pay_days: e.payDays, checks: e.checks.map(priced) }} onBack={close} /></Card>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]">
                <div className="grid min-w-0 gap-4">
                    <Card title="Days">{e.days.length ? <ul className="grid gap-2.5">{e.days.map((d) => <li key={d.id}><button type="button" className="flex min-h-14 w-full items-center gap-3 rounded-2xl border-[1.5px] border-line p-3 text-left hover:border-k-light" onClick={() => router.visit(`/centre/employers/days/${d.id}`)}><span className="min-w-0 flex-1 break-words"><b className="font-head text-lg">{dayText(d)}</b><span className="block text-mute">{d.what}. {taking(d)}</span></span><ChevronRight aria-hidden className="shrink-0 text-mute" /></button></li>)}</ul> : <p>No day yet.</p>}</Card>
                    {e.invoices && <Card title="Invoices" note="The money goes straight to your account">{e.toInvoice.map((r) => <p key={r.month} className="mb-3 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-k-tint p-3.5"><span>Until {r.title}: {r.people} {r.people === 1 ? 'person' : 'people'}, <b>{money(r.cents)}</b></span><Button className={small} onClick={() => router.post(`/centre/employers/${e.id}/invoices`, { month: r.month })}>Make the invoice</Button></p>)}<Bills rows={e.invoices} path="/centre/employers/invoices" /></Card>}
                    <Card title={`${e.workers.length} ${e.workers.length === 1 ? 'person' : 'people'} in the list`} note={`${filed} with a file here. The employer does not see who has one`} action={on ? <Button quiet icon={Plus} className="!min-h-11" onClick={() => setForm('list')}>Add</Button> : undefined}>
                        {form === 'list' && <div className="mb-4"><ListForm path={`/centre/employers/${e.id}/people`} onDone={close} /></div>}
                        <People rows={e.workers} note={(w) => (w.filed ? 'file here' : '')} /></Card>
                </div>
                <div className="grid min-w-0 gap-4">
                    <Card title="Who can sign in there" note="They see times, papers with a yes, and invoices" action={on && e.may.keep && form !== 'invite' ? <Button quiet icon={UserPlus} className="!min-h-11" onClick={() => setForm('invite')}>Invite</Button> : undefined}>{form === 'invite' && <Invite id={e.id} onBack={close} />}
                        {e.people.length ? <ul className="grid gap-2.5">{e.people.map((p) => <li key={p.id} className="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-2.5 last:border-0"><span className="min-w-0 break-words"><b>{p.name}</b><span className="block text-mute">{p.phone}</span></span><span className="flex flex-wrap items-center gap-2"><Pill area={stateWords[p.state][0]}>{stateWords[p.state][1]}</Pill>{e.may.keep && p.state !== 'stopped' && <Button quiet className={small} aria-label={`Stop the access of ${p.name}`} onClick={() => router.post(`/centre/employers/contacts/${p.id}/stop`, {}, { preserveScroll: true })}>Stop</Button>}</span></li>)}</ul> : <p>Nobody yet.</p>}</Card>
                    <Card title="The agreement" action={on && e.may.keep ? <Button quiet icon={PenLine} className="!min-h-11" onClick={() => setForm('edit')}>Change</Button> : undefined}><dl className="grid gap-2.5"><div><dt className="text-mute">Signed on</dt><dd>{day(e.agreedOn)}</dd></div><div><dt className="text-mute">They pay within</dt><dd>{e.payDays} days</dd></div>{e.checks.map((c) => <div key={c.key}><dt className="break-words text-mute">{c.name}</dt><dd className="font-semibold">{money(c.cents)}</dd></div>)}</dl>
                        {on && e.may.keep && (form === 'stop' ? <div className="mt-4"><p className="mb-2">All of them are signed out at once, and see nothing more. Papers that they printed stay with them.</p><WordsForm path={`/centre/employers/${e.id}/stop`} name="words" label="Why does it end?" button="Stop it now" onDone={close} /></div> : <Button quiet className={`mt-4 ${small}`} onClick={() => setForm('stop')}>Stop this employer</Button>)}</Card>
                </div>
            </div>
        </CentreShell>
    );
}
