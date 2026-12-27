import { inspectRules, subjects, subjectsFor, type NewInspection, type Subject } from '@bwm/domain/inspect';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { chip } from '@/kit/passport';
import type { CentreFrame } from '@/kit/page';
import { Chips, wrong } from '@/kit/special';
import { Button, Card, Field } from '@/kit/ui';

/** First the card and the letter, then who, then what. */
export default function InspectionNew({ page: p, ...frame }: CentreFrame & { page: NewInspection }) {
    const form = useForm({ office: '', officeName: '', law: '', why: '', name: '', card: '', letter: '', letterOn: '', called: false, seen: false, subjects: [] as Subject[], recordsFrom: p.recordsFrom, recordsUntil: p.today, from: p.today, until: p.today });
    const d = form.data;
    const e = form.errors as Record<string, string | undefined>;
    const box = 'mt-0.5 !size-6 !min-h-0 shrink-0';
    const field = (k: 'officeName' | 'law' | 'why' | 'name' | 'card' | 'letter' | 'letterOn' | 'recordsFrom' | 'recordsUntil' | 'from' | 'until') => ({ id: `i-${k}`, value: d[k], onChange: (ev: { target: { value: string } }) => { form.setData(k, ev.target.value); form.clearErrors(k); } });
    const office = p.offices.find((o) => o.key === d.office);
    return (
        <CentreShell at="safety" title="An inspector comes" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/inspections')}>All inspections</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">Look at the card first</h2><p className="mt-1 text-lg">A real inspector shows a card or certificate with a name and an office, and mostly a letter. Not sure? Call the office with a number that you find yourself.</p></section>
            <form noValidate className="mt-4 grid items-start gap-4 lg:grid-cols-2" onSubmit={(ev) => { ev.preventDefault(); form.transform((x) => ({ ...x, letterOn: x.letterOn || null } as never)); form.post('/centre/inspections'); }}>
                <Card area="control" title="Who"><div className="grid gap-4">
                    <Chips label="Which office?" options={[...p.offices.map((o): [string, string] => [o.key, o.title]), ['other', 'Another office']]} value={d.office} onPick={(k) => { form.setData((x) => ({ ...x, office: k, subjects: subjectsFor(p.offices.find((o) => o.key === k)) })); form.clearErrors(); }} error={e.office} />
                    {office && <p className="rounded-2xl bg-k-tint p-3.5">Law: <b>{office.law}</b>. Look if the letter says the same.</p>}
                    {d.office === 'other' && <><Field label="Name of the office" htmlFor="i-officeName" error={e.officeName}><input {...field('officeName')} maxLength={120} autoComplete="off" /></Field><Field label="Which law does the letter name?" htmlFor="i-law" error={e.law}><input {...field('law')} maxLength={160} autoComplete="off" /></Field></>}
                    <div className="grid gap-3 sm:grid-cols-2"><Field label="Name on the card" htmlFor="i-name" error={e.name}><input {...field('name')} maxLength={80} autoComplete="off" /></Field><Field label="Number of the card" htmlFor="i-card" error={e.card}><input {...field('card')} maxLength={60} autoComplete="off" /></Field>
                        <Field label="Number of the letter" unit="if there is one" htmlFor="i-letter" error={e.letter}><input {...field('letter')} maxLength={60} autoComplete="off" /></Field><Field label="Day of the letter" htmlFor="i-letterOn" error={e.letterOn}><input {...field('letterOn')} type="date" max={p.today} /></Field></div>
                    <Field label="Why does the inspector come?" htmlFor="i-why" error={e.why}><input {...field('why')} maxLength={300} autoComplete="off" /></Field>
                    <div><label className="flex min-h-11 items-start gap-3"><input type="checkbox" className={box} checked={d.seen} onChange={(ev) => { form.setData('seen', ev.target.checked); form.clearErrors('seen'); }} /><span>I have seen the card, and name and photo fit to this person</span></label>{wrong(e.seen)}</div>
                    <label className="flex min-h-11 items-start gap-3"><input type="checkbox" className={box} checked={d.called} onChange={(ev) => form.setData('called', ev.target.checked)} /><span>I have called the office, and they know this person</span></label>
                </div></Card>
                <Card title="What" note="Only what the letter is about. You can add more later"><div className="grid gap-4">
                    <fieldset><legend className="mb-1.5 font-semibold">Which lists?</legend><div className="flex flex-wrap gap-2">{(Object.keys(subjects) as Subject[]).map((k) => <button key={k} type="button" aria-pressed={d.subjects.includes(k)} className={chip(d.subjects.includes(k))} onClick={() => form.setData('subjects', d.subjects.includes(k) ? d.subjects.filter((x) => x !== k) : [...d.subjects, k])}>{subjects[k].title}</button>)}</div>{d.office && d.office !== 'other' && <p className="mt-2 text-mute">We have ticked what can fit this office. Compare it with the letter.</p>}{wrong(e.subjects)}</fieldset>
                    <p className="rounded-2xl bg-[#fff1cf] p-3.5">No list has the name of a patient. Files are chosen later, one by one, with a reason.</p>
                    <div className="grid gap-3 sm:grid-cols-2"><Field label="Records from" htmlFor="i-recordsFrom" error={e.recordsFrom}><input {...field('recordsFrom')} type="date" /></Field><Field label="Records until" htmlFor="i-recordsUntil" error={e.recordsUntil}><input {...field('recordsUntil')} type="date" /></Field>
                        <Field label="First day of the visit" htmlFor="i-from" error={e.from}><input {...field('from')} type="date" /></Field><Field label="Last day" unit={`at most ${inspectRules.mostDays} days`} htmlFor="i-until" error={e.until}><input {...field('until')} type="date" min={d.from} /></Field></div>
                    <Button type="submit" className="min-h-14 max-sm:w-full" disabled={form.processing}>Write it down</Button>
                </div></Card>
            </form>
        </CentreShell>
    );
}
