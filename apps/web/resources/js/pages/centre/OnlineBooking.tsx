import { router, useForm } from '@inertiajs/react';
import { CalendarCheck, Check, ClipboardList, Globe, IdCard } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import type { CentreFrame } from '@/kit/page';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field } from '@/kit/ui';

interface Props extends CentreFrame {
    settings: { open: boolean; phone: string; town: string; lead_hours: number; days_ahead: number; change_hours: number; people: string[] };
    people: { id: string; name: string; hours: boolean }[]; services: { id: string; name: string; minutes: number; online: boolean }[];
    numbers: { online: number; all: number; coming: number; forms: number; unchecked: number }; days: { labels: string[]; values: number[] };
}
const hours = (n: number) => (n === 0 ? 'Until it starts' : n === 1 ? '1 hour before' : `${n} hours before`);

export default function OnlineBooking({ settings, people, services, numbers: n, days, ...frame }: Props) {
    const form = useForm({ ...settings, services: services.filter((s) => s.online).map((s) => s.id) });
    const { data, errors } = form;
    const flip = (key: 'people' | 'services', id: string) => form.setData(key, data[key].includes(id) ? data[key].filter((x) => x !== id) : [...data[key], id]);
    const save = (open: boolean) => { form.transform((d) => ({ ...d, open })); form.put('/centre/diary/online', { onSuccess: () => { form.setData('open', open); window.scrollTo(0, 0); } }); };
    const row = 'flex min-h-14 items-center gap-3 rounded-2xl border-[1.5px] border-line px-3.5 py-2';
    const box = '!min-h-6 !w-6 shrink-0 accent-k';
    return (
        <CentreShell at="diary" title="Online booking" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{settings.open ? 'Patients can book online' : 'Online booking is closed'}</h2><p className="mt-1 text-lg">{settings.open ? 'They find you by name or town. Your desk still books as before.' : 'Choose who and what can be booked. Then open it.'}</p></div>
                <Button quiet className="max-sm:w-full" onClick={() => router.visit('/centre/diary')}>Diary</Button>
            </section>
            <Tiles tiles={[
                { area: 'centres', icon: Globe, value: String(n.online), label: 'Booked by patients', note: n.all ? `${Math.round((100 * n.online) / n.all)}% of all, in 14 days` : 'In 14 days' },
                { area: 'money', icon: CalendarCheck, value: String(n.coming), label: 'Still to come', note: 'Booked by patients' },
                { area: 'support', icon: ClipboardList, value: `${n.forms} of ${n.coming}`, label: 'Forms filled in', note: 'Before the visit' },
                { area: 'day', icon: IdCard, value: String(n.unchecked), label: 'Check who it is', note: n.unchecked ? 'When they come to the desk' : 'All checked' },
            ]} />
            <form noValidate className="mt-4 grid items-start gap-4 lg:grid-cols-2" onSubmit={(e) => { e.preventDefault(); save(true); }}>
                <div className="grid gap-4">
                <Card title="Who can be booked?">
                    <div className="grid gap-2">{people.map((p) => <label key={p.id} className={row}><input type="checkbox" className={box} checked={data.people.includes(p.id)} onChange={() => flip('people', p.id)} /><span><b className="font-head text-lg">{p.name}</b>{!p.hours && <span className="block text-mute">No working hours yet</span>}</span></label>)}</div>
                </Card>
                <Card title="Rules">
                    <div className="grid gap-4">
                        <Field label="Book until" htmlFor="lead_hours"><select id="lead_hours" value={data.lead_hours} onChange={(e) => form.setData('lead_hours', Number(e.target.value))}>{[0, 1, 2, 4, 24, 48].map((h) => <option key={h} value={h}>{hours(h)}</option>)}</select></Field>
                        <Field label="How far ahead" htmlFor="days_ahead"><select id="days_ahead" value={data.days_ahead} onChange={(e) => form.setData('days_ahead', Number(e.target.value))}>{[7, 14, 30, 60, 90].map((d) => <option key={d} value={d}>{d} days</option>)}</select></Field>
                        <Field label="Move or cancel until" htmlFor="change_hours"><select id="change_hours" value={data.change_hours} onChange={(e) => form.setData('change_hours', Number(e.target.value))}>{[0, 2, 4, 12, 24, 48].map((h) => <option key={h} value={h}>{hours(h)}</option>)}</select></Field>
                    </div>
                </Card>
                </div>
                <div className="grid gap-4">
                <Card title="What patients see">
                    <div className="grid gap-4">
                        <Field label="Town or suburb" htmlFor="town" error={errors.town}><input id="town" value={data.town} onChange={(e) => form.setData('town', e.target.value)} placeholder="For example: Soweto" /></Field>
                        <Field label="Phone of your desk" htmlFor="phone" error={errors.phone}><input id="phone" type="tel" value={data.phone} onChange={(e) => form.setData('phone', e.target.value)} placeholder="011 123 4567" /></Field>
                        <p className="rounded-2xl bg-k-tint p-3.5">A new patient can book one visit. After your desk has seen the ID, up to four.</p>
                    </div>
                </Card>
                <Card title="What can be booked?" note="Leave out what needs a call first.">
                    <div className="grid gap-2">{services.map((s) => <label key={s.id} className={row}><input type="checkbox" className={box} checked={data.services.includes(s.id)} onChange={() => flip('services', s.id)} /><span><b className="font-head text-lg">{s.name}</b> <span className="text-mute">{s.minutes} min</span></span></label>)}</div>
                </Card>
                </div>
                <div className="flex flex-wrap gap-2.5 lg:col-span-2"><Button type="submit" icon={Check} className="max-sm:w-full" disabled={form.processing}>{settings.open ? 'Save' : 'Open online booking'}</Button>{settings.open && <Button quiet className="max-sm:w-full" disabled={form.processing} onClick={() => save(false)}>Close online booking</Button>}</div>
            </form>
            <ChartCard className="mt-4" title="Booked by patients" note="Per day, last 14 days" labels={days.labels} series={[{ name: 'Visits', values: days.values }]}><ColumnChart label="Visits booked by patients per day" labels={days.labels} series={[{ name: 'Visits', values: days.values }]} /></ChartCard>
        </CentreShell>
    );
}
