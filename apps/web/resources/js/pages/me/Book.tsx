import { newKey } from '@bwm/domain/bill';
import { readIdNumber } from '@bwm/domain/id-number';
import { waitMinutes, type FreeNow } from '@bwm/domain/package';
import { addDays } from '@bwm/domain/visit';
import { router, useForm } from '@inertiajs/react';
import { CalendarCheck, Radio } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { DayStrip } from '@/kit/DayStrip';
import { OwnLogo, ownStyle, type OwnLook } from '@/kit/look';
import { money } from '@/kit/money';
import { Emergency, MyShell, shortDay, type MyVisit } from '@/kit/MyShell';
import { Chips, idKinds, sexes } from '@/kit/PatientForm';
import { Button, Card, Field } from '@/kit/ui';

interface Named { id: string; name: string }
interface Props {
    centre: Named & { town: string; phone: string; look: OwnLook }; family: (Named & { /** Never been here. */ first: boolean })[]; services: (Named & { minutes: number })[]; people: Named[];
    service: string | null; staff: string | null; days: { day: string; name: string; number: string; free: number }[]; times: Record<string, { time: string; people: string[] }[]>; last: string;
    medicalAids: string[]; emergency: { title: string; number: string }[]; changeHours: number; visit: (MyVisit & { serviceId: string }) | null; /** Doctors who take a patient this minute. */ now?: FreeNow[];
}
const chip = (on: boolean) => `inline-flex min-h-12 items-center rounded-full border-2 px-4 text-left font-semibold ${on ? 'border-k bg-k text-white' : 'border-line hover:border-k-light'}`;

export default function Book({ centre, family, services, people, service, staff, days, times, last, medicalAids, emergency, changeHours, visit, now = [] }: Props) {
    const here = visit ? `/me/visits/${visit.link}/${visit.id}/move` : `/me/book/${centre.id}`;
    const [who, setWho] = useState(visit?.whoId ?? (family.length === 1 ? family[0]!.id : ''));
    const [picked, setPicked] = useState('');
    const [atOnce, setAtOnce] = useState<FreeNow | null>(null);
    const [slot, setSlot] = useState<{ time: string; staff: string } | null>(null);
    const form = useForm({ key: newKey(), reason: '', sex: '', id_kind: 'za', id_number: '', payer: '', scheme: '', member: '', plan: '', dependant: '', messages: '' });
    const { data, errors } = form;
    const person = family.find((f) => f.id === who);
    const first = !visit && !!person?.first;
    const day = days.some((d) => d.day === picked) ? picked : (days.find((d) => d.free > 0)?.day ?? days[0]?.day ?? '');
    const open = times[day] ?? [];
    const load = (change: { service?: string; staff?: string; day?: string }) => {
        setAtOnce(null);
        setSlot(null);
        router.get(here, { service: change.service ?? service ?? '', staff: change.staff ?? staff ?? '', ...(change.day && { day: change.day }) }, { preserveState: true, preserveScroll: true, replace: true, only: ['service', 'staff', 'days', 'times'] });
    };
    const change = (now: Partial<typeof data>) => { form.setData((d) => ({ ...d, ...now })); form.clearErrors(...(Object.keys(now) as (keyof typeof data)[])); };
    const text = (key: keyof typeof data) => ({ id: key, value: data[key], autoComplete: 'off', onChange: (e: { target: { value: string } }) => change({ [key]: e.target.value }) });
    const save = (e: FormEvent) => {
        e.preventDefault();
        if (!atOnce && (!slot || !service)) return;
        const wish = atOnce ? { service: atOnce.service, staff: atOnce.id, now: true } : { service, staff: slot!.staff, day, time: slot!.time };
        form.transform((d) => (visit ? wish : first ? { ...d, ...wish, who } : { key: d.key, reason: d.reason, ...wish, who }) as unknown as typeof d);
        const after = { preserveState: true, onSuccess: () => { setSlot(null); setAtOnce(null); } };
        if (visit) form.put(`/me/visits/${visit.link}/${visit.id}`, after); else form.post(here, after);
    };
    const name = person?.name.split(' ')[0] ?? '';

    return (
        <MyShell at="visits" title={visit ? 'Move a visit' : 'Book a visit'} under={`${centre.name}, ${centre.town}`}>
            <Emergency numbers={emergency} />
            {centre.look.logo && <p className="mb-4 flex flex-wrap items-center gap-3"><OwnLogo logo={centre.look.logo} className="h-14 max-w-52 !p-0" /><b className="font-head text-xl">{centre.name}</b></p>}
            <form onSubmit={save} noValidate style={ownStyle(centre.look.colour)} className="grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                <div className="grid min-w-0 gap-4">
                    <Card className="lg:p-7">
                        <div className="grid gap-5">
                            {!visit && now.length > 0 && <fieldset data-area="money"><legend className="mb-2 font-semibold">Free now, from home</legend><div className="grid gap-2.5">{now.map((n) => <button key={n.id} type="button" aria-pressed={atOnce?.id === n.id} onClick={() => { setAtOnce(atOnce?.id === n.id ? null : n); setSlot(null); }} className={`flex w-full flex-wrap items-center gap-x-3 gap-y-1 rounded-2xl border-2 p-3.5 text-left ${atOnce?.id === n.id ? 'border-k bg-k-tint' : 'border-k-light hover:border-k'}`}><Radio aria-hidden className="shrink-0 text-k" /><span className="min-w-40 flex-1"><b className="block font-head text-lg break-words">{n.name}</b>{n.serviceName}, {n.minutes} min</span><b className="num text-xl">{money(n.price)}</b></button>)}</div></fieldset>}
                            {visit ? <p className="text-lg">Now: <b>{shortDay(visit.day)}, {visit.time}</b> for {visit.who}, {visit.service}, with {visit.staff}.</p> : (
                                <>
                                    <fieldset><legend className="mb-2 font-semibold">Who is it for?</legend><div className="flex flex-wrap gap-2">{family.map((f) => <button key={f.id} type="button" aria-pressed={who === f.id} onClick={() => setWho(f.id)} className={chip(who === f.id)}>{f.name}</button>)}</div></fieldset>
                                    <fieldset><legend className="mb-2 font-semibold">What for?</legend><div className="flex flex-wrap gap-2">{services.map((s) => <button key={s.id} type="button" aria-pressed={service === s.id} onClick={() => load({ service: s.id, day })} className={chip(service === s.id)}>{s.name}, {s.minutes} min</button>)}</div></fieldset>
                                </>
                            )}
                            {service && !atOnce && people.length > 1 && <fieldset><legend className="mb-2 font-semibold">With whom?</legend><div className="flex flex-wrap gap-2"><button type="button" aria-pressed={!staff} onClick={() => load({ staff: '', day })} className={chip(!staff)}>Who is free first</button>{people.map((p) => <button key={p.id} type="button" aria-pressed={staff === p.id} onClick={() => load({ staff: p.id, day })} className={chip(staff === p.id)}>{p.name}</button>)}</div></fieldset>}
                            {service && !atOnce && (
                                <fieldset>
                                    <legend className="mb-2 font-semibold">When?</legend>
                                    <DayStrip wide days={days.map((d) => ({ ...d, off: d.free === 0, label: `${shortDay(d.day)}, ${d.free} free` }))} on={day} before="Earlier days" after="Later days" onDay={(d) => { setPicked(d); setSlot(null); }} onWeek={(by) => { const to = addDays(days[0]!.day, by); load({ day: to > last ? days[0]!.day : to }); }} />
                                    {open.length === 0 ? <p className="mt-3 rounded-2xl bg-k-tint p-4">No free time in these days. Look at later days, or call {centre.phone}.</p> : (
                                        <div className="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-5" role="group" aria-label="Free times">
                                            {open.map((t) => <button key={t.time} type="button" aria-pressed={slot?.time === t.time} onClick={() => setSlot({ time: t.time, staff: t.people[0]! })} className={`num min-h-12 rounded-2xl border-2 text-lg ${slot?.time === t.time ? 'border-k bg-k text-white' : 'border-line hover:border-k-light'}`}>{t.time}</button>)}
                                        </div>
                                    )}
                                </fieldset>
                            )}
                        </div>
                    </Card>
                    {first && (service || atOnce) && (
                        <Card title={`${name} is new here`} note="Only this once. The centre needs it for the file." className="lg:p-7">
                            <div className="grid gap-5">
                                <Chips name="Kind of ID" options={idKinds} value={data.id_kind} onChange={(v) => change({ id_kind: v, id_number: '' })} />
                                {data.id_kind !== 'none' && <Field label={data.id_kind === 'za' ? 'ID number' : 'Passport number'} htmlFor="id_number" error={errors.id_number}><input {...text('id_number')} inputMode={data.id_kind === 'za' ? 'numeric' : 'text'} className="!text-xl" onChange={(e) => { const found = data.id_kind === 'za' ? readIdNumber(e.target.value) : null; change({ id_number: e.target.value, ...(found && { sex: found.sex }) }); }} /></Field>}
                                <Chips name="Sex" options={sexes} value={data.sex} onChange={(v) => change({ sex: v })} error={errors.sex} />
                                <Chips name="Who pays?" options={{ cash: 'We pay ourselves', medical_aid: 'Medical aid' }} value={data.payer} onChange={(v) => change({ payer: v })} error={errors.payer} />
                                <Chips name="May the centre send reminders to your phone?" options={{ yes: 'Yes, send', no: 'No, do not' }} value={data.messages} onChange={(v) => change({ messages: v })} />
                                {data.payer === 'medical_aid' && (
                                    <div className="grid gap-4 rounded-3xl bg-k-tint p-4 sm:grid-cols-2">
                                        <Field label="Medical aid" htmlFor="scheme" error={errors.scheme}><input {...text('scheme')} list="schemes" /><datalist id="schemes">{medicalAids.map((m) => <option key={m} value={m} />)}</datalist></Field>
                                        <Field label="Member number" htmlFor="member" error={errors.member}><input {...text('member')} /></Field>
                                        <Field label="Dependant code" unit="on the card" htmlFor="dependant" error={errors.dependant}><input {...text('dependant')} inputMode="numeric" placeholder="00" /></Field>
                                    </div>
                                )}
                            </div>
                        </Card>
                    )}
                </div>
                <div className="grid gap-4 lg:sticky lg:top-4">
                    {!visit && (service || atOnce) && <Card title="Anything to say?" note="The desk can read this. You can leave it empty."><Field label="Why do you come?" htmlFor="reason" error={errors.reason}><input {...text('reason')} /></Field></Card>}
                    <section className="hero rounded-3xl p-5" aria-live="polite">
                        <p className="font-head text-2xl font-bold">{atOnce ? 'Now' : slot ? `${shortDay(day)}, ${slot.time}` : service ? 'Choose a time' : 'Choose what it is for'}</p>
                        {slot && <p className="text-lg">With {people.find((p) => p.id === slot.staff)?.name}</p>}
                        {atOnce && <><p className="text-lg">With {atOnce.name}, {money(atOnce.price)}</p><p>You go to the waiting room at once. If nobody comes in {waitMinutes} minutes, it ends and costs nothing.</p></>}
                        {(slot || atOnce) && !who && <p className="font-semibold">Choose who it is for.</p>}
                        <Button type="submit" icon={CalendarCheck} className="mt-3 w-full" disabled={(!slot && !atOnce) || !who || form.processing}>{visit ? 'Move my visit' : atOnce ? 'Go in now' : 'Book this visit'}</Button>
                        <Button quiet className="mt-2.5 w-full" onClick={() => router.visit(visit ? `/me/visits/${visit.link}/${visit.id}` : '/me/book')}>Back</Button>
                        {!atOnce && <p className="mt-3">{changeHours ? `You can move or cancel until ${changeHours} hours before.` : 'You can move or cancel until it starts.'}</p>}
                    </section>
                </div>
            </form>
        </MyShell>
    );
}
