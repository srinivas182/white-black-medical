import { newKey } from '@bwm/domain/bill';
import { talkKinds, talkShows, yesBy, yesHow, type TalkForm, type TalkKind, type TalkShows, type YesBy, type YesHow } from '@bwm/domain/talk';
import { shownValues } from '@bwm/domain/vitals';
import { router, useForm } from '@inertiajs/react';
import { EyeOff, Send, Stethoscope, Users } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { noOutside, OutsideFields } from '@/kit/outside';
import type { CentreFrame } from '@/kit/page';
import { Button, Card, Choice, Field } from '@/kit/ui';
import { SignPad } from '@/kit/ways';

const icons = { team: Users, named: Stethoscope, nameless: EyeOff } as const;

export default function TalkNew({ form: page, ...frame }: CentreFrame & { form: TalkForm }) {
    const p = page.patient;
    const form = useForm({ key: newKey(), kind: '' as TalkKind | '', question: '', urgent: false as boolean, sure: false as boolean, shows: Object.keys(page.has) as TalkShows[], person: '', ...noOutside, yesBy: '' as YesBy | '', yesName: '', yesHow: '' as YesHow | '', lines: [] as [number, number][][] });
    const { data: t, errors } = form;
    const set = <K extends keyof typeof t>(k: K, v: (typeof t)[K]) => { form.setData((d) => ({ ...d, [k]: v })); form.clearErrors(k); };
    const far = t.kind === 'named' || t.kind === 'nameless';
    const says = (k: YesBy) => { form.setData((d) => ({ ...d, yesBy: k, yesName: k === 'patient' ? p.name : d.yesBy === 'patient' ? '' : d.yesName })); form.clearErrors('yesBy', 'yesName'); };
    const has = Object.entries(page.has) as [TalkShows, unknown][];
    const send = () => { form.transform((d) => ({ ...d, lines: JSON.stringify(d.lines), ...(d.kind === 'team' ? { name: '', field: '', number: '', phone: '', known: '' } : { person: '' }), ...(d.kind === 'named' ? {} : { yesBy: '', yesName: '', yesHow: '' }) })); form.post(`/centre/patients/${p.id}/ask`, { onError: () => window.setTimeout(() => document.querySelector('[role=alert]')?.scrollIntoView({ block: 'center' }), 50) }); };
    return (
        <CentreShell at="talks" title="Ask another doctor" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">About {p.name}</h2><p className="mt-1 text-lg">You see the patient and decide. The other doctor helps you to think.</p></section>
            <p className="mt-4 rounded-3xl bg-[#fde7ea] p-4"><b>Not for an emergency.</b> If somebody is in danger now, call.</p>
            {p.unchecked ? <p className="mt-4 rounded-3xl bg-[#fff1cf] p-4"><b>First check who this is.</b> <Button className="mt-2" onClick={() => router.visit(`/centre/patients/${p.id}`)}>Check now</Button></p> : (
                <form noValidate className="mt-4 grid gap-4 lg:max-w-5xl" onSubmit={(e) => { e.preventDefault(); send(); }}>
                    <Card title="Whom do you ask?"><div className="grid gap-2.5 md:grid-cols-3">{(Object.keys(talkKinds) as TalkKind[]).map((k) => <Choice key={k} on={t.kind === k} icon={icons[k]} area={talkKinds[k].area} title={talkKinds[k].title} note={talkKinds[k].note} onPick={() => set('kind', k)} />)}</div>{errors.kind && <p role="alert" className="mt-1.5 font-semibold text-bad">{errors.kind}</p>}</Card>
                    {t.kind !== '' && <>
                        <Card title="Your question" note={t.kind === 'nameless' ? 'No name, no dates, no place, no job. "Three weeks ago" says enough.' : 'What you found, what you think, and what you want to know'}>
                            <Field label="Question" htmlFor="question" error={errors.question}><textarea id="question" rows={5} maxLength={2000} value={t.question} onChange={(e) => set('question', e.target.value)} /></Field>
                            {t.kind === 'nameless' && errors.sure && <label className="mt-3 flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={t.sure} onChange={(e) => form.setData('sure', e.target.checked)} className="!size-6 !min-h-0 shrink-0" />I read it again. Nobody can know from it who this is</label>}
                            <label className="mt-3 flex min-h-12 items-center gap-3 font-normal"><input type="checkbox" checked={t.urgent} onChange={(e) => set('urgent', e.target.checked)} className="!size-6 !min-h-0 shrink-0" /><span><b>I need it today.</b> A message goes out now, and to you when the answer is there</span></label>
                        </Card>
                        {t.kind === 'team' && <Card title="Which colleague?">{page.team.length === 0 ? <p>There is nobody else here who reads notes. Ask a doctor elsewhere.</p> : <div className="grid gap-2.5 sm:grid-cols-2">{page.team.map((m) => <Choice key={m.id} on={t.person === m.id} title={m.name} note={m.role} onPick={() => set('person', m.id)} />)}</div>}{errors.person && <p role="alert" className="mt-1.5 font-semibold text-bad">{errors.person}</p>}</Card>}
                        {far && <Card title="Which doctor?"><OutsideFields t={t} errors={errors} onChange={(k, v) => { form.setData((d) => ({ ...d, [k]: v })); form.clearErrors(k); }} /></Card>}
                        {far && <Card title="What may the doctor see?" note={t.kind === 'named' ? 'Name, age and sex always. Tick what else is needed, nothing more.' : 'Age and sex always, never the name. Values without a date.'}>
                            {has.length === 0 ? <p>Nothing else is written down here. Put it into your question.</p> : <div className="grid gap-2.5">{has.map(([k, v]) => <label key={k} className="flex min-h-14 cursor-pointer items-start gap-3 rounded-2xl border-[1.5px] border-line p-3"><input type="checkbox" checked={t.shows.includes(k)} onChange={(e) => set('shows', e.target.checked ? [...t.shows, k] : t.shows.filter((x) => x !== k))} className="mt-0.5 !size-6 !min-h-0 shrink-0" /><span className="min-w-0"><b className="block">{talkShows[k]}</b><span className="block break-words text-mute">{typeof v === 'string' ? v : shownValues((v as NonNullable<TalkForm['has']['vitals']>).values).map((x) => `${x.title} ${x.text}`).join(', ')}</span></span></label>)}</div>}
                        </Card>}
                        {t.kind === 'named' && <Card area="store" title="The yes of the patient" note="Say who you ask and what is shown. No is fine: ask without the name then.">
                            <div className="grid gap-4">
                                <fieldset><legend className="mb-1.5 font-semibold">Who says yes?</legend><div className="grid gap-2.5 sm:grid-cols-3">{(Object.keys(yesBy) as YesBy[]).filter((k) => k !== 'patient' || p.maySign).map((k) => <Choice key={k} on={t.yesBy === k} title={yesBy[k]} onPick={() => says(k)} />)}</div>{errors.yesBy && <p role="alert" className="mt-1 font-semibold text-bad">{errors.yesBy}</p>}</fieldset>
                                <div className="sm:max-w-md"><Field label="Name of who says yes" htmlFor="yes-name" error={errors.yesName}><input id="yes-name" autoComplete="off" maxLength={120} value={t.yesName} onChange={(e) => set('yesName', e.target.value)} /></Field></div>
                                <fieldset><legend className="mb-1.5 font-semibold">How?</legend><div className="grid gap-2.5 sm:grid-cols-2">{(Object.keys(yesHow) as YesHow[]).map((k) => <Choice key={k} on={t.yesHow === k} title={yesHow[k]} note={k === 'signed' ? 'The best proof' : 'For example by phone'} onPick={() => set('yesHow', k)} />)}</div>{errors.yesHow && <p role="alert" className="mt-1 font-semibold text-bad">{errors.yesHow}</p>}</fieldset>
                                {t.yesHow === 'signed' && <div><p className="mb-2 rounded-2xl bg-k-tint p-3.5"><b>Read this out:</b> I agree that {t.name || 'this doctor'} reads about me, to help my doctor. I can take this back at any time.</p><SignPad lines={t.lines} onChange={(l) => set('lines', l)} />{errors.lines && <p role="alert" className="mt-1 font-semibold text-bad">{errors.lines}</p>}</div>}
                            </div>
                        </Card>}
                        <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button quiet className="min-h-14" onClick={() => router.visit(`/centre/patients/${p.id}/story`)}>Back</Button><Button type="submit" icon={Send} className="min-h-14 text-lg" disabled={form.processing}>Send the question</Button></div>
                    </>}
                </form>
            )}
        </CentreShell>
    );
}
