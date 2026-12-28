import { land } from '@bwm/domain/place';
import { newKey } from '@bwm/domain/bill';
import { basisWords, shareOf, statementWords, type Basis, type DoctorRow, type MonthChoice } from '@bwm/domain/finance';
import { router, useForm } from '@inertiajs/react';
import { FileText, HandCoins, MessageCircleQuestion, Percent, Plus, Send, Trash2, Users } from 'lucide-react';
import { useState } from 'react';
import { BarList } from '@/kit/charts';
import { Closed, FinanceShell, MonthPick } from '@/kit/finance';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

interface Props extends CentreFrame { page: { month: string; months: MonthChoice[]; closed: boolean; ended: boolean; doctors: DoctorRow[]; services: { id: string; name: string }[] }; maySet: boolean; today: string }
interface Own { id: string; kind: 'percent' | 'cents'; value: string }
interface Terms { from: string; basis: Basis; percent: string; way: 'none' | 'to' | 'by'; fixed: string; services: Own[]; words: string }
const number = (t: string) => Number(t.replace(',', '.').replace('%', '').trim());

function TermsForm({ doctor: d, services, today, onDone }: { doctor: DoctorRow; services: { id: string; name: string }[]; today: string; onDone: () => void }) {
    const t = d.terms;
    const form = useForm<Terms>({
        from: t ? today : `${today.slice(0, 7)}-01`, basis: t?.basis ?? 'paid', percent: t ? String(t.percent).replace('.', ',') : '', way: !t || t.fixed === 0 ? 'none' : t.fixed > 0 ? 'to' : 'by', fixed: t && t.fixed !== 0 ? String(Math.abs(t.fixed) / 100).replace('.', ',') : '',
        services: (t?.services ?? []).map((s) => ({ id: s.id, kind: s.cents === null ? 'percent' as const : 'cents' as const, value: String(s.cents === null ? s.percent : s.cents / 100).replace('.', ',') })), words: '',
    });
    const { data: f } = form;
    const e = form.errors as Record<string, string>;
    const own = (i: number, more: Partial<Own>) => { form.setData('services', f.services.map((s, j) => (j === i ? { ...s, ...more } : s))); form.clearErrors(); };
    const percent = number(f.percent);
    return (
        <form noValidate className="mt-4 grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(x) => { x.preventDefault(); form.post(`/centre/finance/doctors/${d.id}/terms`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Chips label="The share is worked out" options={Object.entries(basisWords) as [Basis, string][]} value={f.basis} onPick={(k) => form.setData('basis', k)} />
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Share of the doctor" unit="percent" htmlFor="percent" error={e.percent}><input id="percent" inputMode="decimal" autoComplete="off" value={f.percent} onChange={(x) => { form.setData('percent', x.target.value); form.clearErrors('percent'); }} /></Field>
                <Field label="From" unit="day of the bill" htmlFor="from" error={e.from}><input id="from" type="date" value={f.from} onChange={(x) => form.setData('from', x.target.value)} /></Field>
            </div>
            {f.percent !== '' && percent >= 0 && percent <= 100 && <p aria-live="polite">Of a bill of {money(50_000)} the doctor gets <b>{money(shareOf(50_000, { percent }))}</b>, and the centre keeps {money(50_000 - shareOf(50_000, { percent }))}. VAT is taken off before.</p>}
            <Chips label="A fixed amount each month" options={[['none', 'None'], ['to', 'The centre gives it to the doctor'], ['by', 'The doctor pays it for rooms and help']]} value={f.way} onPick={(k) => form.setData('way', k)} />
            {f.way !== 'none' && <Field label="Fixed amount" unit={`${land().moneyName} each month`} htmlFor="fixed" error={e.fixed}><input id="fixed" inputMode="decimal" autoComplete="off" value={f.fixed} onChange={(x) => { form.setData('fixed', x.target.value); form.clearErrors('fixed'); }} /></Field>}
            <fieldset><legend className="mb-1.5 font-semibold">Services with an own rule <span className="font-normal text-mute">(not needed)</span></legend>
                <ul className="grid gap-2.5">{f.services.map((s, i) => (
                    <li key={i} className="grid gap-2 rounded-2xl bg-white p-3 sm:grid-cols-[1.5fr_1.4fr_.7fr_auto]">
                        <select aria-label={`Service ${i + 1}`} value={s.id} onChange={(x) => own(i, { id: x.target.value })}><option value="">Choose a service</option>{services.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}</select>
                        <select aria-label={`Way of service ${i + 1}`} value={s.kind} onChange={(x) => own(i, { kind: x.target.value as Own['kind'] })}><option value="percent">Percent</option><option value="cents">Rand each time</option></select>
                        <input aria-label={`Value of service ${i + 1}`} inputMode="decimal" value={s.value} onChange={(x) => own(i, { value: x.target.value })} />
                        <Button quiet icon={Trash2} aria-label={`Remove service ${i + 1}`} onClick={() => form.setData('services', f.services.filter((_, j) => j !== i))} />
                        {wrong(e[`services.${i}.id`] ?? e[`services.${i}.value`])}
                    </li>
                ))}</ul>
                <Button quiet icon={Plus} className="mt-2 !min-h-11 !text-base" onClick={() => form.setData('services', [...f.services, { id: '', kind: 'percent', value: '' }])}>Add a service</Button>
            </fieldset>
            <Field label="A few words" unit="not needed, the doctor reads them" htmlFor="term-words" error={e.words}><input id="term-words" maxLength={200} autoComplete="off" value={f.words} onChange={(x) => form.setData('words', x.target.value)} /></Field>
            <p>The rules of the {land().offices.council.name} on sharing fees and the tax law count here. Let a lawyer and your accountant read the contract first. A written contract stays the one that counts.</p>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save what we agreed</Button></div>
        </form>
    );
}

function ExtraForm({ doctor: d, month, onDone }: { doctor: DoctorRow; month: string; onDone: () => void }) {
    const form = useForm({ key: newKey(), month, off: false, amount: '', words: '' });
    return (
        <form noValidate className="mt-4 grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(x) => { x.preventDefault(); form.post(`/centre/finance/doctors/${d.id}/extras`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Chips label="An amount" options={[['more', 'More for the doctor'], ['less', 'Less for the doctor']]} value={form.data.off ? 'less' : 'more'} onPick={(k) => form.setData('off', k === 'less')} />
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Amount" unit={`${land().moneyName}`} htmlFor="extra-amount" error={form.errors.amount}><input id="extra-amount" inputMode="decimal" autoComplete="off" value={form.data.amount} onChange={(x) => form.setData('amount', x.target.value)} /></Field>
                <Field label="What for?" unit="no names of patients" htmlFor="extra-words" error={form.errors.words}><input id="extra-words" maxLength={120} autoComplete="off" value={form.data.words} onChange={(x) => form.setData('words', x.target.value)} /></Field>
            </div>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Add it</Button></div>
        </form>
    );
}

export default function FinanceDoctors({ page: p, maySet, today, ...frame }: Props) {
    const [form, setForm] = useState<{ id: string; what: 'terms' | 'extra' } | null>(null);
    const title = p.months.find((m) => m.month === p.month)?.title ?? '';
    const with_ = p.doctors.filter((d) => d.preview);
    const total = with_.reduce((a, d) => a + (d.statement?.total ?? d.preview!.total), 0);
    const count = (s: string) => with_.filter((d) => d.statement?.state === s).length;
    const post = (path: string, data: Record<string, string | boolean> = {}) => router.post(`/centre/finance${path}`, data, { preserveScroll: true });
    return (
        <FinanceShell at="doctors" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><p className="text-lg">Shares of doctors, {title}</p><h2 className="num text-5xl">{money(total)}</h2><p className="mt-1">{p.closed ? <Closed /> : p.ended ? 'Send each doctor a statement. The doctor says yes, or asks.' : 'The month goes on. These numbers still move.'}</p></div>
                <div className="max-sm:w-full"><MonthPick month={p.month} months={p.months} path="/centre/finance/doctors" /></div>
            </section>
            <Tiles tiles={[
                { area: 'support', icon: Users, value: String(with_.length), label: 'Doctors with a share', note: `Of ${p.doctors.length} in the care team` },
                { area: 'day', icon: Send, value: String(count('sent')), label: 'Wait for the doctor', note: title },
                { area: 'store', icon: MessageCircleQuestion, value: String(count('asked')), label: 'Questions', note: 'Answer these first' },
                { area: 'money', icon: HandCoins, value: String(with_.filter((d) => d.statement?.state === 'agreed' && !d.statement.paid).length), label: 'Agreed, not paid', note: 'Pay at your own bank' },
            ]} />
            <div className="mt-4 grid items-start gap-4 xl:grid-cols-[1.7fr_1fr]">
                <ul className="grid gap-4" aria-label="Doctors">
                    {p.doctors.length === 0 && <li><Card>Invite a doctor under Team first.</Card></li>}
                    {p.doctors.map((d) => {
                        const s = d.statement;
                        const moved = s && d.preview && s.total !== d.preview.total && !p.closed;
                        return (
                            <li key={d.id} aria-label={d.name}><Card title={d.name} note={d.terms?.words ?? 'Nothing agreed yet'} action={d.preview ? <b className="num whitespace-nowrap text-2xl">{money(s?.total ?? d.preview.total)}</b> : undefined}>
                                {d.next && <p className="mb-2">From {day(d.next.from)}: {d.next.words}</p>}
                                {d.preview && <p className="flex flex-wrap items-center gap-2">{s ? <Pill area={s.paid || s.state === 'agreed' ? 'money' : s.state === 'asked' ? 'store' : 'day'}>{s.paid ? `Paid on ${day(s.paid)}` : statementWords[s.state]}</Pill> : <Pill area="control">No statement yet</Pill>}<span className="text-mute">Worked out on {money(d.preview.base)}</span></p>}
                                {s?.answer && <p className="mt-2 rounded-2xl bg-[#fff1cf] p-3 break-words"><b>{d.name}:</b> {s.answer}</p>}
                                {moved && <p className="mt-2 font-semibold">The numbers changed since then. Now it would be {money(d.preview!.total)}. Send it again.</p>}
                                {d.extras.length > 0 && <ul className="mt-3 grid gap-2">{d.extras.map((x) => <li key={x.id} className="flex flex-wrap items-center gap-3 rounded-2xl border border-line p-2.5"><span className="min-w-40 flex-1 break-words">{x.words}</span><b className="whitespace-nowrap">{money(x.cents)}</b>{!p.closed && <Button quiet className={small} aria-label={`Take back ${x.words}`} onClick={() => post(`/extras/${x.id}/back`)}>Take back</Button>}</li>)}</ul>}
                                <div className="mt-4 flex flex-wrap gap-2.5">
                                    {d.preview && p.ended && !p.closed && (!s || moved || s.state === 'asked') && !s?.paid && <Button icon={Send} aria-label={`Send the statement to ${d.name}`} onClick={() => post(`/doctors/${d.id}/statement`, { month: p.month })}>{s ? 'Send it again' : 'Send the statement'}</Button>}
                                    {s?.state === 'agreed' && <Button quiet={!!s.paid} icon={HandCoins} aria-label={`${s.paid ? 'Not paid yet' : 'We paid it'}: ${d.name}`} onClick={() => post(`/statements/${s.id}/paid`, { paid: !s.paid })}>{s.paid ? 'Not paid yet' : 'We paid it'}</Button>}
                                    {s && <Button quiet icon={FileText} aria-label={`See the statement of ${d.name}`} onClick={() => router.visit(`/centre/statements/${s.id}`)}>See it</Button>}
                                    {d.preview && !p.closed && !s?.paid && <Button quiet icon={Plus} aria-label={`Add an amount for ${d.name}`} onClick={() => setForm({ id: d.id, what: 'extra' })}>An amount</Button>}
                                    {maySet && <Button quiet={!!d.terms} icon={Percent} aria-label={`What we agreed with ${d.name}`} onClick={() => setForm({ id: d.id, what: 'terms' })}>{d.terms ? 'Change the share' : 'Write down the share'}</Button>}
                                </div>
                                {form?.id === d.id && (form.what === 'terms' ? <TermsForm doctor={d} services={p.services} today={today} onDone={() => setForm(null)} /> : <ExtraForm doctor={d} month={p.month} onDone={() => setForm(null)} />)}
                            </Card></li>
                        );
                    })}
                </ul>
                <div className="grid gap-4">
                    <Card title="Shares" note={title}>{with_.length ? <BarList rows={with_.map((d) => ({ name: d.name, value: shown(d) }))} format={money} /> : <p>No shares yet.</p>}</Card>
                    <Card title="Who sees this"><p>The owner and finance. Each doctor sees only the own statement, and never the one of a colleague. A practice manager does not see shares.</p></Card>
                </div>
            </div>
        </FinanceShell>
    );
}
const shown = (d: DoctorRow) => d.statement?.total ?? d.preview?.total ?? 0;
