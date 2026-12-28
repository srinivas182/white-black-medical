import { land, firstIdKind, idKinds } from '@bwm/domain/place';
import { readIdNumber } from '@bwm/domain/id-number';
import { router, useForm, usePage } from '@inertiajs/react';
import { Banknote, Check, CreditCard, FolderOpen, IdCard, Sparkles, UserPlus } from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Button, Card, Choice, Field, IconBox } from './ui';

export interface MedicalAid { scheme: string; plan: string; member: string; dependant: string }
export interface PatientFile {
    id: string; number: number; /** The number in the list that was brought in. */ oldNumber?: string | null; name: string; firstName: string; lastName: string; birthDate: string; age: number; sex: string;
    idKind: string; idNumber: string | null; phone: string | null; payer: string; medicalAid: MedicalAid | null; since: string; messages: 'yes' | 'no' | 'stop' | null; app: boolean;
}
interface Double { id: string; number: number; name: string; birthDate: string; why: string; sure: boolean }

export const sexes = { female: 'Female', male: 'Male', other: 'Other' } as const;
export { idKinds };
export const day = (iso: string) => new Date(`${iso}T00:00:00Z`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });

export function Chips<K extends string>({ name, options, value, onChange, error }: { name: string; options: Record<K, string>; value: string; onChange: (v: K) => void; error?: string }) {
    return (
        <fieldset>
            <legend className="mb-1 font-semibold">{name}</legend>
            <div className="flex flex-wrap gap-2">
                {(Object.entries(options) as [K, string][]).map(([key, label]) => <button key={key} type="button" aria-pressed={value === key} onClick={() => onChange(key)} className={`inline-flex min-h-12 items-center gap-1.5 rounded-full border-2 px-4 font-semibold ${value === key ? 'border-k bg-k text-white' : 'border-line hover:border-k-light'}`}>{value === key && <Check size={18} aria-hidden />}{label}</button>)}
            </div>
            {error && <p role="alert" className="mt-1.5 font-semibold text-bad">{error}</p>}
        </fieldset>
    );
}

/** The server found somebody who looks the same. Nobody goes on without an answer. */
function Doubles({ doubles, onOther, busy }: { doubles: Double[]; onOther: () => void; busy: boolean }) {
    const box = useRef<HTMLDivElement>(null);
    useEffect(() => { box.current?.focus(); box.current?.scrollIntoView({ block: 'center' }); }, [doubles]);
    const sure = doubles.some((d) => d.sure);
    return (
        <div ref={box} tabIndex={-1} role="alert" className="rounded-3xl bg-[#fff1cf] p-4 sm:p-5">
            <h3 className="text-xl">{sure ? 'This ID number is in your files already' : 'Is this the same person?'}</h3>
            <p className="mt-1">{sure ? 'Open the file that is there. If the number is wrong, correct it here.' : 'Two files for one person are dangerous: allergies can be missed.'}</p>
            <ul className="my-3 grid gap-2.5">
                {doubles.map((d) => (
                    <li key={d.id} className="flex flex-wrap items-center gap-3 rounded-2xl bg-white p-3.5">
                        <span className="min-w-44 flex-1"><b className="font-head text-lg">{d.name}</b><span className="block">Born {day(d.birthDate)}, file {d.number}</span><span className="block text-mute">{d.why}</span></span>
                        <Button icon={FolderOpen} className="max-sm:w-full" onClick={() => router.visit(`/centre/patients/${d.id}`)} aria-label={`Yes, open the file of ${d.name}`}>Yes, open this file</Button>
                    </li>
                ))}
            </ul>
            {!sure && <Button quiet disabled={busy} className="max-sm:w-full" onClick={onOther}>No, this is somebody else</Button>}
        </div>
    );
}

export function PatientForm({ patient, medicalAids, onBack }: { patient?: PatientFile; medicalAids: string[]; onBack: () => void }) {
    const doubles = usePage().props.doubles as Double[] | null | undefined;
    const started = useRef(Date.now());
    const [read, setRead] = useState(false);
    const form = useForm({
        id_kind: patient?.idKind ?? firstIdKind(), id_number: patient?.idNumber ?? '', first_name: patient?.firstName ?? '', last_name: patient?.lastName ?? '',
        birth_date: patient?.birthDate ?? '', sex: patient?.sex ?? '', phone: patient?.phone ?? '', payer: patient?.payer ?? '',
        scheme: patient?.medicalAid?.scheme ?? '', plan: patient?.medicalAid?.plan ?? '', member: patient?.medicalAid?.member ?? '', dependant: patient?.medicalAid?.dependant ?? '',
        messages: patient?.messages === 'yes' || patient?.messages === 'no' ? patient.messages : '',
    });
    const { data, errors } = form;
    /** Changes fields and takes away their old errors, so a corrected field never still looks wrong. */
    const change = (now: Partial<typeof data>) => { form.setData((d) => ({ ...d, ...now })); form.clearErrors(...(Object.keys(now) as (keyof typeof data)[])); };
    const text = (key: keyof typeof data) => ({ id: key, value: data[key], autoComplete: 'off', onChange: (e: { target: { value: string } }) => change({ [key]: e.target.value }) });

    const typeId = (value: string) => {
        const found = data.id_kind === 'za' ? readIdNumber(value) : null;
        setRead(!!found);
        change({ id_number: value, ...(found && { birth_date: found.birthDate, sex: found.sex }) });
    };
    const send = (notSame: string[]) => {
        form.transform((d) => ({ ...d, not_same: notSame, seconds: Math.round((Date.now() - started.current) / 1000) }));
        if (patient) form.put(`/centre/patients/${patient.id}`, { preserveScroll: true, onSuccess: (p) => { if ((p.props.message as { kind?: string } | null)?.kind === 'done') onBack(); } });
        else form.post('/centre/patients', { preserveScroll: true });
    };

    return (
        <Card title={patient ? `Correct ${patient.name}` : 'Register a patient'} note={patient ? 'The log keeps what was changed and by whom.' : land().idNumber?.kind === 'za' ? 'Start with the ID number: it fills in the rest.' : 'Look at the paper that shows who it is.'} className="lg:max-w-4xl lg:p-7">
            <form onSubmit={(e: FormEvent) => { e.preventDefault(); send([]); }} noValidate className="grid gap-5">
                <Chips name="Kind of ID" options={idKinds()} value={data.id_kind} onChange={(v) => { setRead(false); change({ id_kind: v, id_number: '' }); }} />
                {data.id_kind !== 'none' && (
                    <div>
                        <Field label={data.id_kind !== 'passport' ? 'ID number' : 'Passport number'} htmlFor="id_number" error={errors.id_number}>
                            <input {...text('id_number')} onChange={(e) => typeId(e.target.value)} inputMode={land().idNumber?.digits && data.id_kind !== 'passport' ? 'numeric' : 'text'} placeholder={data.id_kind === 'za' ? '13 numbers' : data.id_kind === 'passport' ? '' : land().idNumber?.hint} className="!text-xl" />
                        </Field>
                        <p role="status" className="mt-1.5 flex items-center gap-1.5 empty:hidden">{read && <><Sparkles size={19} aria-hidden className="text-k" />The number is right. Birth date and sex are filled in.</>}</p>
                    </div>
                )}
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="First name" htmlFor="first_name" error={errors.first_name}><input {...text('first_name')} /></Field>
                    <Field label="Last name" htmlFor="last_name" error={errors.last_name}><input {...text('last_name')} /></Field>
                    <Field label="Birth date" htmlFor="birth_date" error={errors.birth_date}><input {...text('birth_date')} type="date" /></Field>
                    <Field label="Phone number" unit="if there is one" htmlFor="phone" error={errors.phone}><input {...text('phone')} type="tel" inputMode="tel" placeholder={land().phone.example} /></Field>
                </div>
                {data.phone.trim() !== '' && <Chips name="May we send reminders to this phone?" options={{ yes: 'Yes', no: 'No' }} value={data.messages} onChange={(v) => change({ messages: v })} />}
                {patient?.messages === 'stop' && <p className="rounded-2xl bg-[#fff1cf] p-3.5">This person wrote STOP. Choose Yes only if they ask for messages again.</p>}
                <Chips name="Sex" options={sexes} value={data.sex} onChange={(v) => change({ sex: v })} error={errors.sex} />
                <fieldset>
                    <legend className="mb-1 font-semibold">Who pays?</legend>
                    <div className="grid gap-2.5 sm:grid-cols-2">
                        <Choice on={data.payer === 'cash'} onPick={() => change({ payer: 'cash' })} title="The patient" note="Cash, card or bank transfer" icon={Banknote} area="money" />
                        <Choice on={data.payer === 'medical_aid'} onPick={() => change({ payer: 'medical_aid' })} title="Medical aid" note="Keep the card at hand" icon={CreditCard} area="support" />
                    </div>
                    {errors.payer && <p role="alert" className="mt-1.5 font-semibold text-bad">{errors.payer}</p>}
                </fieldset>
                {data.payer === 'medical_aid' && (
                    <div className="grid gap-4 rounded-3xl bg-k-tint p-4 sm:grid-cols-2">
                        <Field label="Medical aid" htmlFor="scheme" error={errors.scheme}><input {...text('scheme')} list="schemes" /><datalist id="schemes">{medicalAids.map((m) => <option key={m} value={m} />)}</datalist></Field>
                        <Field label="Member number" htmlFor="member" error={errors.member}><input {...text('member')} /></Field>
                        <Field label="Plan" unit="if you know it" htmlFor="plan" error={errors.plan}><input {...text('plan')} /></Field>
                        <Field label="Dependant code" unit="on the card" htmlFor="dependant" error={errors.dependant}><input {...text('dependant')} inputMode="numeric" placeholder="00" /></Field>
                    </div>
                )}
                {doubles && doubles.length > 0 && <Doubles doubles={doubles} busy={form.processing} onOther={() => send(doubles.map((d) => d.id))} />}
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onBack}>Back</Button><Button type="submit" icon={patient ? Check : UserPlus} className="flex-1 sm:flex-none" disabled={form.processing}>{patient ? 'Save' : 'Register'}</Button></div>
                {!patient && <p className="flex items-start gap-2 text-mute"><IconBox icon={IdCard} size={36} />Check that the photo on the ID is the person in front of you.</p>}
            </form>
        </Card>
    );
}
