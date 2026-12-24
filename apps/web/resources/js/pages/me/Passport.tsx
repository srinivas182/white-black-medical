import type { Area } from '@bwm/design';
import { byMonth, entryKinds, missingWords, paperKinds, setsOf, sourceOf, type Entry, type EntryKind, type OwnMedicine, type PaperKind, type PassportPage } from '@bwm/domain/passport';
import { numberText, shownValues, trendFrom, trendOf, trends } from '@bwm/domain/vitals';
import { router, useForm } from '@inertiajs/react';
import { Camera, Check, FileText, HeartPulse, Info, KeyRound, Pill as PillIcon, Plus, ShieldAlert, Stethoscope, Syringe, Trash2, X, type LucideIcon } from 'lucide-react';
import { useRef, useState, type ChangeEvent, type ReactNode } from 'react';
import { ChartCard, LineChart } from '@/kit/charts';
import { MyShell } from '@/kit/MyShell';
import { day } from '@/kit/money';
import { shrink } from '@/kit/photo';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, IconBox, Pill } from '@/kit/ui';

const looks: Record<EntryKind, [Area, LucideIcon]> = { visit: ['centres', Stethoscope], vitals: ['store', HeartPulse], treatment: ['support', Syringe], medicine: ['money', PillIcon], paper: ['control', FileText] };
const chip = (on: boolean) => `inline-flex min-h-11 items-center rounded-full border-2 px-4 font-semibold ${on ? 'border-k bg-k text-white' : 'border-line hover:border-k-light'}`;
const when = (at: string) => (at.length > 10 ? `${day(at.slice(0, 10))}, ${at.slice(11)}` : day(at));

function MedicineForm({ who, onDone }: { who: string; onDone: () => void }) {
    const form = useForm({ who, kind: 'medicine', name: '', how: '', since: '', from: '' });
    const field = (key: 'name' | 'how' | 'since' | 'from') => ({ id: key, value: form.data[key], autoComplete: 'off', onChange: (e: ChangeEvent<HTMLInputElement>) => { form.setData(key, e.target.value); form.clearErrors(key); } });
    return (
        <form noValidate className="mb-4 grid gap-4 rounded-3xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post('/me/passport/records', { preserveScroll: true, onSuccess: onDone }); }}>
            <Field label="Name on the box" htmlFor="name" error={form.errors.name}><input {...field('name')} maxLength={80} placeholder="For example: Metformin 500 mg" /></Field>
            <Field label="How much, and when?" htmlFor="how" error={form.errors.how}><input {...field('how')} maxLength={120} placeholder="For example: 1 in the morning" /></Field>
            <div className="grid gap-4 sm:grid-cols-2"><Field label="Since" unit="you can leave this empty" htmlFor="since" error={form.errors.since}><input {...field('since')} type="date" /></Field><Field label="Who gave it?" htmlFor="from" error={form.errors.from}><input {...field('from')} maxLength={80} placeholder="Doctor, pharmacy, healer" /></Field></div>
            <div className="flex flex-wrap gap-2.5"><Button type="submit" icon={Check} className="max-sm:w-full" disabled={form.processing}>Save this medicine</Button><Button quiet className="max-sm:w-full" onClick={onDone}>Back</Button></div>
        </form>
    );
}

function AllergyForm({ who, onDone }: { who: string; onDone: () => void }) {
    const form = useForm({ who, kind: 'allergy', name: '', what: '' });
    return (
        <form noValidate className="mb-4 grid gap-4 rounded-3xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post('/me/passport/records', { preserveScroll: true, onSuccess: onDone }); }}>
            <Field label="What must you not get?" htmlFor="allergy" error={form.errors.name}><input id="allergy" autoComplete="off" maxLength={80} value={form.data.name} onChange={(e) => { form.setData('name', e.target.value); form.clearErrors(); }} placeholder="For example: penicillin, nuts" /></Field>
            <Field label="What happens then?" htmlFor="what" error={form.errors.what}><input id="what" autoComplete="off" maxLength={200} value={form.data.what} onChange={(e) => form.setData('what', e.target.value)} placeholder="For example: red skin, hard to breathe" /></Field>
            <div className="flex flex-wrap gap-2.5"><Button type="submit" icon={Check} className="max-sm:w-full" disabled={form.processing}>Save this allergy</Button><Button quiet className="max-sm:w-full" onClick={onDone}>Back</Button></div>
        </form>
    );
}

function PaperForm({ who, onDone }: { who: string; onDone: () => void }) {
    const pick = useRef<HTMLInputElement>(null);
    const [look, setLook] = useState('');
    const [said, setSaid] = useState('');
    const form = useForm<{ who: string; kind: PaperKind; title: string; day: string; picture: File | null }>({ who, kind: 'result', title: '', day: new Date().toLocaleDateString('en-CA'), picture: null });
    const take = async (e: ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        e.target.value = '';
        if (!file) return;
        form.clearErrors('picture'); setSaid(''); setLook('');
        if (file.type === 'application/pdf') { form.setData('picture', null); setSaid('We cannot take PDF files yet. Open it and take a picture of the page.'); return; }
        const small = await shrink(file);
        if (!small) { form.setData('picture', null); setSaid('This browser cannot open the photo. Take it again as JPG or PNG.'); return; }
        setLook(small.look);
        form.setData('picture', small.file);
    };
    const wrong = said || form.errors.picture;
    return (
        <Card area="control" title="Add a paper" note="A photo of a result, letter, prescription or card." className="mt-4 lg:max-w-4xl lg:p-7">
            <form noValidate className="grid gap-5" onSubmit={(e) => { e.preventDefault(); form.post('/me/passport/papers', { forceFormData: true, onSuccess: () => { onDone(); window.scrollTo(0, 0); } }); }}>
                <div className="flex flex-wrap items-center gap-4">
                    {look && <img src={look} alt="Your photo" className="max-h-56 max-w-full rounded-2xl border-[1.5px] border-line" />}
                    <input ref={pick} type="file" accept="image/*" className="hidden" aria-label="Photo of the paper" onChange={(e) => void take(e)} />
                    <Button quiet={!!look} icon={Camera} className="max-sm:w-full" onClick={() => pick.current?.click()}>{look ? 'Take another one' : 'Take or choose a photo'}</Button>
                </div>
                {wrong && <p role="alert" className="font-semibold text-bad">{wrong}</p>}
                <fieldset><legend className="mb-2 font-semibold">What is it?</legend><div className="flex flex-wrap gap-2">{(Object.keys(paperKinds) as PaperKind[]).map((k) => <button key={k} type="button" aria-pressed={form.data.kind === k} onClick={() => form.setData('kind', k)} className={chip(form.data.kind === k)}>{paperKinds[k]}</button>)}</div></fieldset>
                <div className="grid gap-4 sm:grid-cols-[1fr_14rem]"><Field label="Short name" htmlFor="title" error={form.errors.title}><input id="title" autoComplete="off" maxLength={80} value={form.data.title} onChange={(e) => { form.setData('title', e.target.value); form.clearErrors('title'); }} placeholder="For example: blood test" /></Field><Field label="Day on the paper" htmlFor="day" error={form.errors.day}><input id="day" type="date" value={form.data.day} onChange={(e) => form.setData('day', e.target.value)} /></Field></div>
                <p className="rounded-2xl bg-k-tint p-3.5">The photo is locked, and only you can open it. We take out the place where it was taken. Keep the real paper too.</p>
                <div className="flex flex-wrap gap-2.5"><Button type="submit" icon={Check} className="min-h-14 max-sm:w-full" disabled={form.processing || !form.data.picture}>{form.processing ? 'One moment' : 'Save this paper'}</Button><Button quiet className="min-h-14 max-sm:w-full" onClick={onDone}>Back</Button></div>
            </form>
        </Card>
    );
}

/** Two taps for what cannot be undone. */
function Remove({ path, who, name }: { path: string; who: string; name: string }) {
    const [sure, setSure] = useState(false);
    if (!sure) return <button type="button" aria-label={`Delete ${name}`} onClick={() => setSure(true)} className="grid size-11 shrink-0 place-items-center rounded-xl hover:bg-k-tint"><Trash2 size={20} aria-hidden /></button>;
    return <span className="flex flex-wrap items-center gap-2"><Button className="!min-h-11 !px-3.5 !text-base" onClick={() => router.delete(path, { data: { who }, preserveScroll: true })}>Yes, delete</Button><Button quiet icon={X} className="!min-h-11 !px-3" aria-label="Keep it" onClick={() => setSure(false)} /></span>;
}

function Medicine({ m, who }: { m: OwnMedicine; who: string }) {
    const more = [m.how, m.since && `since ${day(m.since)}`, m.from && `from ${m.from}`].filter(Boolean).join(', ');
    return (
        <li className={`flex flex-wrap items-center gap-2 rounded-2xl border-[1.5px] border-line p-3 ${m.ended ? 'bg-[#f1f4fa]' : ''}`}>
            <span className="min-w-40 flex-1"><b className="font-head text-lg break-words">{m.name}</b>{more && <span className="block break-words">{more}</span>}{m.ended && <span className="block text-mute">Stopped on {day(m.ended)}</span>}</span>
            <Button quiet className="!min-h-11 !px-3.5 !text-base" aria-label={m.ended ? `Take ${m.name} again` : `Stopped taking ${m.name}`} onClick={() => router.post(`/me/passport/records/${m.id}/stop`, { stopped: !m.ended, who }, { preserveScroll: true })}>{m.ended ? 'I take it again' : 'I stopped'}</Button>
            <Remove path={`/me/passport/records/${m.id}`} who={who} name={m.name} />
        </li>
    );
}

function Line({ e, who }: { e: Entry; who: string }) {
    const [area, icon] = looks[e.kind];
    const [open, setOpen] = useState(false);
    const all = e.values ? shownValues(e.values) : [];
    const values = open ? all : all.slice(0, 3);
    let more: ReactNode = null;
    if (e.kind === 'vitals' && e.values) more = <><dl className="mt-1.5 grid gap-x-6 gap-y-1 sm:grid-cols-2 xl:grid-cols-3">{values.map((v) => <div key={v.key} className="flex justify-between gap-3 border-b border-line pb-1"><dt className="text-mute">{v.title}</dt><dd className="font-semibold tabular-nums">{v.text}</dd></div>)}</dl>{all.length > 3 && <Button quiet className="mt-2 !min-h-11 !px-3.5 !text-base" aria-expanded={open} aria-label={`${open ? 'Fewer' : 'All'} values of ${when(e.at)}`} onClick={() => setOpen(!open)}>{open ? 'Show fewer' : `Show all ${all.length} values`}</Button>}</>;
    if (e.kind === 'treatment' && e.items.length) more = <p className="mt-1">Used: {e.items.map((i) => `${i.count} × ${i.name}${i.batch ? `, batch ${i.batch}` : ''}`).join('; ')}</p>;
    if (e.kind === 'visit' && e.text) more = <p className="mt-1">You told the doctor: {e.text}</p>;
    if (e.kind === 'medicine') more = <p className="mt-1">{[e.text, e.ended ? `Stopped on ${day(e.ended)}` : 'You take it now'].filter(Boolean).join('. ')}</p>;
    return (
        <li data-area={area} className="flex gap-3 rounded-2xl border-[1.5px] border-line p-3.5">
            <IconBox icon={icon} />
            <div className="min-w-0 flex-1">
                <p className="flex flex-wrap items-center gap-x-2.5 gap-y-1"><b className="font-head text-lg break-words">{e.kind === 'medicine' ? `Started: ${e.title}` : e.title}</b>{e.kind === 'paper' && <Pill area="control">{paperKinds[e.text as PaperKind]}</Pill>}{e.corrected && <Pill area="day">Corrected</Pill>}</p>
                <p className="text-mute">{when(e.at)}. {sourceOf(e)}</p>
                {more}
                {e.visit && <Button quiet className="mt-2 !min-h-11 !px-3.5 !text-base" aria-label={`Open the visit of ${when(e.at)}`} onClick={() => router.visit(`/me/visits/${e.visit!.link}/${e.visit!.id}`)}>Open the visit</Button>}
                {e.kind === 'paper' && <div className="mt-2 flex flex-wrap items-center gap-2"><a href={`/me/passport/papers/${e.id}`} target="_blank" rel="noreferrer" className="inline-flex min-h-11 items-center rounded-2xl border-[1.5px] border-line bg-white px-3.5 font-head font-bold">Open {e.title}</a><Remove path={`/me/passport/papers/${e.id}`} who={who} name={e.title} /></div>}
            </div>
        </li>
    );
}

export default function Passport(page: PassportPage) {
    const { person: p, medicines, allergies, entries, family } = page;
    const [form, setForm] = useState<'none' | 'medicine' | 'allergy' | 'paper'>('none');
    const [only, setOnly] = useState<EntryKind | ''>('');
    const [picked, setPicked] = useState('pressure');
    if (!p) return <MyShell at="passport" title="Health passport" under="First step"><section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">First tell us who you are</h2><p className="my-3 text-lg">Name and birth date. It takes less than a minute.</p><Button className="max-sm:w-full" onClick={() => router.visit('/me?add')}>Start</Button></section></MyShell>;
    const now = medicines.filter((m) => !m.ended);
    const sets = setsOf(entries);
    const drawable = Object.entries(trends).filter(([, t]) => trendOf(sets, t.keys).labels.length > 1);
    const shown = drawable.find(([k]) => k === picked) ?? drawable[0];
    const trend = shown && trendOf(sets, shown[1].keys);
    const names = shown ? (shown[1].keys.length > 1 ? ['Upper', 'Lower'] : [shown[1].title]) : [];
    const kinds = (Object.keys(entryKinds) as EntryKind[]).filter((k) => entries.some((e) => e.kind === k));
    const lines = entries.filter((e) => !only || e.kind === only);
    return (
        <MyShell at="passport" title="Health passport" under="Your story, in one place">
            {family.length > 1 && <div role="group" aria-label="Whose passport?" className="mb-4 flex flex-wrap gap-2">{family.map((f) => <button key={f.id} type="button" aria-pressed={f.id === p.id} onClick={() => router.get('/me/passport', { who: f.id })} className={chip(f.id === p.id)}>{f.name}</button>)}</div>}
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl break-words lg:text-4xl">{p.name}</h2><p className="mt-1.5 text-lg">{entries.length === 0 ? 'Nothing here yet. Start with your medicines.' : `${entries.length}${page.more ? ' newest' : ''} ${entries.length === 1 ? 'line' : 'lines'}${page.centres.length ? ` from you and ${page.centres.length} ${page.centres.length === 1 ? 'centre' : 'centres'}` : ', written by you'}.`}</p></div>
                <Button icon={Camera} className="min-h-14 max-sm:w-full" onClick={() => setForm('paper')}>Add a paper</Button>
            </section>
            {form === 'paper' && <PaperForm key={p.id} who={p.id} onDone={() => setForm('none')} />}
            <Tiles tiles={[
                { area: 'money', icon: PillIcon, value: String(now.length), label: 'Medicines', note: now.length ? 'Taken now' : 'None written down' },
                { area: 'store', icon: ShieldAlert, value: String(allergies.length), label: 'Allergies', note: allergies.length ? 'Tell every doctor' : 'None written down' },
                { area: 'centres', icon: Stethoscope, value: String(entries.filter((e) => e.kind === 'visit').length), label: 'Visits', note: `${page.centres.length} ${page.centres.length === 1 ? 'centre' : 'centres'}` },
                { area: 'control', icon: FileText, value: String(page.papers), label: 'Papers', note: `Up to ${page.room} fit` },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="store" title="Allergies" note="What you must not get" action={form !== 'allergy' ? <Button quiet icon={Plus} className="!min-h-11 !px-3.5" aria-label="Add an allergy" onClick={() => setForm('allergy')}>Add</Button> : undefined}>
                    {form === 'allergy' && <AllergyForm key={p.id} who={p.id} onDone={() => setForm('none')} />}
                    {allergies.length === 0 && form !== 'allergy' && <p>Nothing written down. That does not mean that there are none.</p>}
                    <ul className="grid gap-2.5">{allergies.map((a) => <li key={a.id} className="flex flex-wrap items-center gap-2 rounded-2xl bg-[#fde7ea] p-3"><span className="min-w-40 flex-1"><b className="font-head text-lg break-words">{a.name}</b>{a.what && <span className="block break-words">{a.what}</span>}</span><Remove path={`/me/passport/records/${a.id}`} who={p.id} name={a.name} /></li>)}</ul>
                </Card>
                <Card area="money" title="Medicines" note="From all doctors, in your words" action={form !== 'medicine' ? <Button quiet icon={Plus} className="!min-h-11 !px-3.5" aria-label="Add a medicine" onClick={() => setForm('medicine')}>Add</Button> : undefined}>
                    {form === 'medicine' && <MedicineForm key={p.id} who={p.id} onDone={() => setForm('none')} />}
                    {medicines.length === 0 && form !== 'medicine' && <p>Nothing written down. Look at the boxes at home and type them here.</p>}
                    <ul className="grid gap-2.5">{[...now, ...medicines.filter((m) => m.ended)].map((m) => <Medicine key={m.id} m={m} who={p.id} />)}</ul>
                    {medicines.length > 0 && <p className="mt-3 text-mute">We do not check if medicines fit together. Show this list to your doctor or pharmacist.</p>}
                </Card>
            </div>
            {shown && trend && (
                <div className="mt-4 grid min-w-0 gap-3">
                    <div role="group" aria-label="What to draw" className="flex flex-wrap gap-2">{drawable.map(([k, t]) => <button key={k} type="button" aria-pressed={k === shown[0]} onClick={() => setPicked(k)} className={chip(k === shown[0])}>{t.title}</button>)}</div>
                    <ChartCard title={shown[1].title} note={`${shown[1].unit}, from all your centres. Ask your doctor what it means for you.`} labels={trend.labels} format={numberText} series={trend.lines.map((values, i) => ({ name: names[i]!, values }))}>
                        <LineChart label={`${shown[1].title} over time`} labels={trend.labels} from={trendFrom(trend.lines)} format={numberText} series={trend.lines.map((values, i) => ({ name: names[i]!, values }))} />
                    </ChartCard>
                </div>
            )}
            <Card title="Your story" note="Newest first, with who wrote it" className="mt-4">
                {kinds.length > 1 && <div role="group" aria-label="Show" className="mb-4 flex flex-wrap gap-2"><button type="button" aria-pressed={!only} onClick={() => setOnly('')} className={chip(!only)}>All</button>{kinds.map((k) => <button key={k} type="button" aria-pressed={only === k} onClick={() => setOnly(k)} className={chip(only === k)}>{entryKinds[k]}</button>)}</div>}
                {lines.length === 0 && <p>Nothing yet.</p>}
                <div className="grid gap-5">{byMonth(lines).map((m) => <section key={m.month}><h3 className="mb-2.5 text-lg">{m.month}</h3><ul className="grid gap-2.5">{m.entries.map((e) => <Line key={e.id} e={e} who={p.id} />)}</ul></section>)}</div>
                {page.more && <p className="mt-3 text-mute">The newest 200 lines are shown. All of them are in your download under Privacy.</p>}
            </Card>
            <p className="mt-4 flex items-start gap-3 rounded-3xl bg-[#e8ecff] p-4"><Info aria-hidden className="mt-0.5 shrink-0" /><span>{missingWords(page)} No centre sees this page.</span></p>
            {!p.private && <Button quiet icon={KeyRound} className="mt-4 max-sm:w-full" onClick={() => router.visit('/me/visits?code')}>I have a code from my centre</Button>}
        </MyShell>
    );
}
