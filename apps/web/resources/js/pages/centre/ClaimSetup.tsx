import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, FileUp } from 'lucide-react';
import { useRef } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

interface Numbers { practice: string; registration: string }
interface Service { id: string; name: string; code: string; auth: boolean; referral: boolean }
interface CodeList { id: string; title: string; source: string; rows: number; state: 'on' | 'look'; sample: { code: string; words: string }[]; columns: string[]; on: string; by: string }
interface Page { centre: string; hint: string; mostBytes: number; people: ({ id: string; name: string; known: Numbers } & Numbers)[]; services: Service[]; lists: CodeList[] }
const box = '!size-6 !min-h-0 shrink-0';
const tick = 'flex min-h-11 items-center gap-3';

function ServiceRow({ s }: { s: Service }) {
    const form = useForm({ code: s.code, auth: s.auth, referral: s.referral });
    return (
        <li className="rounded-2xl border-[1.5px] border-line p-3.5"><form noValidate className="grid items-end gap-3 sm:grid-cols-[1.3fr_1fr_auto]" onSubmit={(e) => { e.preventDefault(); form.put(`/centre/claims/setup/services/${s.id}`, { preserveScroll: true, preserveState: true, onSuccess: () => form.setDefaults() }); }}>
            <div className="min-w-0"><b className="font-head text-lg break-words">{s.name}</b><label className={tick}><input type="checkbox" className={box} checked={form.data.auth} onChange={(e) => form.setData('auth', e.target.checked)} />Needs a yes before</label><label className={tick}><input type="checkbox" className={box} checked={form.data.referral} onChange={(e) => form.setData('referral', e.target.checked)} />Needs a referral</label></div>
            <Field label="Code" htmlFor={`code-${s.id}`} error={form.errors.code}><input id={`code-${s.id}`} aria-label={`Code of ${s.name}`} maxLength={20} autoComplete="off" value={form.data.code} onChange={(e) => { form.setData('code', e.target.value.toUpperCase()); form.clearErrors(); }} /></Field>
            <Button type="submit" quiet={!form.isDirty} disabled={form.processing || !form.isDirty} aria-label={`Save ${s.name}`}>Save</Button>
        </form></li>
    );
}

/** The list of the centre. We deliver none, because each list has an owner. */
function Lists({ p }: { p: Page }) {
    const form = useForm<{ title: string; source: string; may: boolean; file: File | null }>({ title: '', source: '', may: false, file: null });
    const pick = useRef<HTMLInputElement>(null);
    return (
        <Card area="day" title="Your list of codes for illnesses" note="With it the program finds codes, and sees which ones do not exist">
            {p.lists.map((l) => <div key={l.id} className={`mb-3 rounded-2xl border-2 p-3.5 ${l.state === 'on' ? 'border-line' : 'border-warn bg-[#fffaf0]'}`}><div className="flex flex-wrap items-center justify-between gap-2"><b className="font-head text-lg break-words">{l.title}</b><Pill area={l.state === 'on' ? 'money' : 'day'}>{l.state === 'on' ? 'Counts now' : 'Look at it first'}</Pill></div><p className="break-words text-mute">{l.rows} codes, loaded {day(l.on)} by {l.by}. {l.source}</p>
                <ul className="mt-2 grid gap-1">{l.sample.map((x) => <li key={x.code} className="break-words"><b>{x.code}</b> {x.words}</li>)}</ul>
                <p className="mt-2">{l.columns.includes('use') ? 'The list says which codes are exact enough.' : 'The list does not say which codes are exact enough.'} {l.columns.includes('first') ? 'It says which ones can stand first.' : 'It does not say which ones can stand first.'}</p>
                {l.state === 'look' && <Button className="mt-3" onClick={() => router.post(`/centre/claims/setup/lists/${l.id}`, {}, { preserveScroll: true })}>Use this list</Button>}</div>)}
            <details open={p.lists.length === 0}><summary className="flex min-h-12 cursor-pointer items-center font-semibold">Load a list</summary>
                <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post('/centre/claims/setup/lists', { preserveScroll: true, forceFormData: true, onSuccess: () => form.reset() }); }}>
                    <p>A CSV file with a column Code and a column Description. In South Africa the Department of Health publishes the ICD-10 Master Industry Table on its website. WHO owns ICD-10: ask if your centre may use it in this program.</p>
                    <Field label="Name of the list" htmlFor="list-title" error={form.errors.title}><input id="list-title" maxLength={100} autoComplete="off" value={form.data.title} onChange={(e) => { form.setData('title', e.target.value); form.clearErrors('title'); }} /></Field>
                    <Field label="Where is it from, and why may you use it?" htmlFor="list-source" error={form.errors.source}><input id="list-source" maxLength={300} autoComplete="off" value={form.data.source} onChange={(e) => { form.setData('source', e.target.value); form.clearErrors('source'); }} /></Field>
                    <div><Button quiet icon={FileUp} className="max-w-full break-all" onClick={() => pick.current?.click()}>{form.data.file ? form.data.file.name : 'Choose the file'}</Button><input ref={pick} type="file" aria-label="The list" accept=".csv,.txt,text/csv" className="hidden" onChange={(e) => { form.setData('file', e.target.files?.[0] ?? null); form.clearErrors('file'); }} />{wrong(form.errors.file)}</div>
                    <div><label className={tick}><input type="checkbox" className={box} checked={form.data.may} onChange={(e) => { form.setData('may', e.target.checked); form.clearErrors('may'); }} />Our centre may use this list</label>{wrong(form.errors.may)}</div>
                    <Button type="submit" className="sm:justify-self-start" disabled={form.processing}>{form.processing ? 'Reading' : 'Read the list'}</Button>
                </form></details>
        </Card>
    );
}

export default function ClaimSetup({ page: p, ...frame }: CentreFrame & { page: Page }) {
    const form = useForm({ centre: p.centre, people: Object.fromEntries(p.people.map((m) => [m.id, { practice: m.practice, registration: m.registration }])) as Record<string, Numbers> });
    const errors = form.errors as Record<string, string | undefined>;
    const put = (id: string, k: keyof Numbers, v: string) => { form.setData('people', { ...form.data.people, [id]: { ...form.data.people[id]!, [k]: v } }); form.clearErrors(); };
    return (
        <CentreShell at="claims" title="Settings of claims" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/claims')}>All claims</Button></div>
            <div className="grid items-start gap-4 lg:grid-cols-2">
                <div className="grid min-w-0 gap-4">
                    <Card area="setup" title="Numbers" note="They stand on every claim">
                        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.put('/centre/claims/setup/numbers', { preserveScroll: true, preserveState: true, onSuccess: () => form.setDefaults() }); }}>
                            <Field label="Practice number of the centre" unit="7 digits" htmlFor="centre-number" error={errors.centre}><input id="centre-number" inputMode="numeric" autoComplete="off" value={form.data.centre} onChange={(e) => { form.setData('centre', e.target.value.trim()); form.clearErrors(); }} /></Field>
                            {p.people.map((m) => <fieldset key={m.id} className="grid gap-3 rounded-2xl border-[1.5px] border-line p-3.5 sm:grid-cols-2"><legend className="px-1 font-head text-lg font-bold">{m.name}</legend>
                                <Field label="Practice number" htmlFor={`p-${m.id}`} error={errors[`people.${m.id}.practice`]}><input id={`p-${m.id}`} inputMode="numeric" autoComplete="off" placeholder={m.known.practice} value={form.data.people[m.id]?.practice ?? ''} onChange={(e) => put(m.id, 'practice', e.target.value.trim())} /></Field>
                                <Field label="Registration number" htmlFor={`r-${m.id}`} error={errors[`people.${m.id}.registration`]}><input id={`r-${m.id}`} maxLength={30} autoComplete="off" placeholder={m.known.registration} value={form.data.people[m.id]?.registration ?? ''} onChange={(e) => put(m.id, 'registration', e.target.value)} /></Field></fieldset>)}
                            <p className="text-mute">Grey numbers come from the prescriptions of this person. Leave the field empty to use them.</p>
                            <Button type="submit" className="sm:justify-self-start" disabled={form.processing || !form.isDirty}>Save the numbers</Button>
                        </form>
                    </Card>
                    <Lists p={p} />
                </div>
                <Card area="money" title="Codes of your services" note="Type them from your own tariff book. We deliver none"><ul className="grid gap-2.5">{p.services.map((s) => <ServiceRow key={s.id} s={s} />)}</ul></Card>
            </div>
        </CentreShell>
    );
}
