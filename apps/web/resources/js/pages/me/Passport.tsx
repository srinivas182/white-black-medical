import { missingWords, paperKinds, type OwnMedicine, type PaperKind, type PassportPage } from '@bwm/domain/passport';
import { router, useForm } from '@inertiajs/react';
import { Camera, Check, FileText, Info, KeyRound, ScrollText, Pill as PillIcon, Plus, Share2, ShieldAlert, Stethoscope } from 'lucide-react';
import { useRef, useState, type ChangeEvent } from 'react';
import { MyShell } from '@/kit/MyShell';
import { day } from '@/kit/money';
import { AskedBar } from '@/kit/asked';
import { chip, Remove, Story, Trends } from '@/kit/passport';
import { shrink } from '@/kit/photo';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field } from '@/kit/ui';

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

export default function Passport(page: PassportPage) {
    const { person: p, medicines, allergies, entries, family } = page;
    const [form, setForm] = useState<'none' | 'medicine' | 'allergy' | 'paper'>('none');
    if (!p) return <MyShell at="passport" title="Health passport" under="First step"><section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">First tell us who you are</h2><p className="my-3 text-lg">Name and birth date. It takes less than a minute.</p><Button className="max-sm:w-full" onClick={() => router.visit('/me?add')}>Start</Button></section></MyShell>;
    const now = medicines.filter((m) => !m.ended);
    return (
        <MyShell at="passport" title="Health passport" under="Your story, in one place">
            {family.length > 1 && <div role="group" aria-label="Whose passport?" className="mb-4 flex flex-wrap gap-2">{family.map((f) => <button key={f.id} type="button" aria-pressed={f.id === p.id} onClick={() => router.get('/me/passport', { who: f.id })} className={chip(f.id === p.id)}>{f.name}</button>)}</div>}
            {!!page.asked && <AskedBar n={page.asked} />}
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl break-words lg:text-4xl">{p.name}</h2><p className="mt-1.5 text-lg">{entries.length === 0 ? 'Nothing here yet. Start with your medicines.' : `${entries.length}${page.more ? ' newest' : ''} ${entries.length === 1 ? 'line' : 'lines'}${page.centres.length ? ` from you and ${page.centres.length} ${page.centres.length === 1 ? 'centre' : 'centres'}` : ', written by you'}.`}</p></div>
                <div className="flex flex-wrap gap-2.5 max-sm:w-full max-sm:*:w-full"><Button quiet icon={Share2} className="min-h-14" onClick={() => router.visit('/me/share')}>Share with a doctor</Button><Button icon={Camera} className="min-h-14" onClick={() => setForm('paper')}>Add a paper</Button></div>
            </section>
            <Button icon={ScrollText} area="money" className="mt-4 max-sm:w-full" onClick={() => router.visit('/me/scripts')}>My prescriptions</Button>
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
            <Trends entries={entries} note="Ask your doctor what it means for you." />
            <Story title="Your story" entries={entries} who={p.id} paperAt="/me/passport/papers" more={page.more ? 'The newest 200 lines are shown. All of them are in your download under Privacy.' : null} />
            <p className="mt-4 flex items-start gap-3 rounded-3xl bg-[#e8ecff] p-4"><Info aria-hidden className="mt-0.5 shrink-0" /><span>{missingWords(page)} A centre sees something of it only when you share it.</span></p>
            {!p.private && <Button quiet icon={KeyRound} className="mt-4 max-sm:w-full" onClick={() => router.visit('/me/visits?code')}>I have a code from my centre</Button>}
        </MyShell>
    );
}
