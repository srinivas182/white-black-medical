import { newKey } from '@bwm/domain/bill';
import { finds, isTooth, jobs, otherNumbers, planArea, planWords, surfaces, toothRules, toothWords, type DentalItem, type DentalPlan, type MouthFile, type Surface } from '@bwm/domain/specialists';
import { router, useForm } from '@inertiajs/react';
import { CalendarPlus, Check, ClipboardList, Pencil, Plus, Printer, Smartphone, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { chip } from '@/kit/passport';
import { Chips, History, PatientHero, small, taken, WordsForm, wrong } from '@/kit/special';
import { Mouth } from '@/kit/teeth';
import { Button, Card, Choice, Field, Pill } from '@/kit/ui';

interface ItemSaid { step: string; tooth: string; job: string; surfaces: Surface[]; words: string; service: string }
interface PlanSaid { plan: string | null; title: string; other: string; risks: string; items: ItemSaid[] }
const emptyItem = (tooth = ''): ItemSaid => ({ step: '1', tooth, job: '', surfaces: [], words: '', service: '' });
const sides = (s: Surface[]) => s.map((x) => surfaces[x]).join(', ');

function Sides({ value, onChange, about }: { value: Surface[]; onChange: (s: Surface[]) => void; about: string }) {
    return <fieldset><legend className="mb-1.5 font-semibold">Which sides? <span className="font-normal text-mute">(if you want)</span></legend><div className="flex flex-wrap gap-2">{(Object.keys(surfaces) as Surface[]).map((s) => <button key={s} type="button" aria-label={`${about}: ${surfaces[s]}`} aria-pressed={value.includes(s)} className={chip(value.includes(s))} onClick={() => onChange(value.includes(s) ? value.filter((x) => x !== s) : [...value, s])}>{surfaces[s]}</button>)}</div></fieldset>;
}

function ToothPanel({ tooth, file, onPlan }: { tooth: number; file: MouthFile; onPlan: () => void }) {
    const form = useForm({ tooth, what: '', surfaces: [] as Surface[], words: '', key: newKey() });
    const [back, setBack] = useState<string | null>(null);
    const at = `/centre/teeth/patients/${file.patient.id}/marks`;
    const other = otherNumbers(tooth);
    const now = file.teeth[tooth] ?? [];
    const find = finds.find((f) => f.key === form.data.what);
    return (
        <section aria-label={`Tooth ${tooth}`} className="mt-4 rounded-2xl border-2 border-k p-4">
            <h3 className="text-xl">Tooth {tooth}</h3><p>{toothWords(tooth)}</p><p className="text-mute">Elsewhere written {other.letters}, or {other.american} in America.</p>
            {now.length > 0 && <ul className="mt-3 grid gap-2">{now.map((n) => { const line = file.marks.find((m) => m.id === n.mark); return <li key={n.mark} className="rounded-xl bg-k-tint p-3"><div className="flex flex-wrap items-center justify-between gap-2"><span className="min-w-0 break-words"><b>{n.title}</b>{n.surfaces.length > 0 && `: ${sides(n.surfaces)}`}{n.words && `. ${n.words}`}<span className="block text-mute">{line && `${day(line.day)}, ${line.by}`}</span></span>{file.may && line && !line.fromPlan && back !== n.mark && <Button quiet className={small} aria-label={`Take back ${n.title}`} onClick={() => setBack(n.mark)}>Take back</Button>}</div>{back === n.mark && <WordsForm path={`${at}/${n.mark}/back`} label="What was wrong?" button="Take it back" onDone={() => setBack(null)} />}</li>; })}</ul>}
            {file.may && <form noValidate className="mt-4 grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(at, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) form.setData({ tooth, what: '', surfaces: [], words: '', key: newKey() }); } }); }}>
                <Chips label="What do you see?" options={finds.map((f) => [f.key, f.title])} value={form.data.what} onPick={(k) => { form.setData((d) => ({ ...d, what: k, surfaces: [] })); form.clearErrors(); }} error={form.errors.what} />
                {find?.surfaces && <Sides about="See" value={form.data.surfaces} onChange={(s) => form.setData('surfaces', s)} />}
                {find && <Field label={find.words ? 'Where does it stand?' : 'A few words'} unit={find.words ? undefined : 'if you want'} htmlFor="mark-words" error={form.errors.words}><input id="mark-words" maxLength={200} autoComplete="off" value={form.data.words} onChange={(e) => form.setData('words', e.target.value)} /></Field>}
                <div className="flex flex-wrap gap-2.5"><Button type="submit" icon={Check} disabled={form.processing}>Write it down</Button><Button quiet icon={ClipboardList} onClick={onPlan}>Put in a plan</Button></div>
            </form>}
        </section>
    );
}

function PlanForm({ file, first, onDone }: { file: MouthFile; first: PlanSaid; onDone: () => void }) {
    const form = useForm({ ...first, key: newKey() });
    const errors = form.errors as Record<string, string | undefined>;
    const set = (i: number, part: Partial<ItemSaid>) => { form.setData('items', form.data.items.map((x, n) => (n === i ? { ...x, ...part } : x))); form.clearErrors(); };
    const price = (id: string) => file.services.find((s) => s.id === id)?.price ?? null;
    const total = form.data.items.reduce((n, i) => n + (price(i.service) ?? 0), 0);
    const open = form.data.items.filter((i) => price(i.service) === null).length;
    return (
        <Card className="mt-4" title={first.plan ? 'Change the plan' : 'New plan'} note="The patient sees it only when you show it">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, items: d.items.map((i) => ({ ...i, tooth: i.tooth === '' ? null : Number(i.tooth), service: i.service || null })) } as never)); form.post(`/centre/teeth/patients/${file.patient.id}/plans`, { onSuccess: (p) => { if (taken(p)) { onDone(); window.scrollTo(0, 0); } } }); }}>
                <Field label="Name of the plan" htmlFor="plan-title" error={errors.title}><input id="plan-title" maxLength={80} autoComplete="off" value={form.data.title} onChange={(e) => { form.setData('title', e.target.value); form.clearErrors(); }} /></Field>
                <ol className="grid gap-3">{form.data.items.map((i, n) => {
                    const job = jobs.find((j) => j.key === i.job);
                    const typed = Number(i.tooth);
                    return (
                        <li key={n} className="grid gap-3 rounded-2xl bg-k-tint p-3.5">
                            <div className="flex items-center justify-between gap-2"><h3 className="text-lg">Thing {n + 1}</h3>{form.data.items.length > 1 && <Button quiet icon={Trash2} className="!min-h-11 !px-3" aria-label={`Take out thing ${n + 1}`} onClick={() => form.setData('items', form.data.items.filter((_, x) => x !== n))} />}</div>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <Field label="What to do" htmlFor={`job-${n}`} error={errors[`items.${n}.job`]}><select id={`job-${n}`} value={i.job} onChange={(e) => set(n, { job: e.target.value, surfaces: [] })}><option value="">Choose</option>{jobs.map((j) => <option key={j.key} value={j.key}>{j.title}</option>)}</select></Field>
                                <Field label="Tooth" unit={job?.mouth ? 'if one' : undefined} htmlFor={`tooth-${n}`}><input id={`tooth-${n}`} inputMode="numeric" maxLength={2} autoComplete="off" value={i.tooth} onChange={(e) => set(n, { tooth: e.target.value.replace(/\D/g, '') })} />{i.tooth && <span className="mt-1 block text-mute">{isTooth(typed) ? toothWords(typed) : 'There is no tooth with this number'}</span>}</Field>
                                <Field label="Service with its price" htmlFor={`service-${n}`}><select id={`service-${n}`} value={i.service} onChange={(e) => set(n, { service: e.target.value })}><option value="">Choose</option>{file.services.map((s) => <option key={s.id} value={s.id}>{s.name}, {s.price === null ? 'no price yet' : money(s.price)}</option>)}</select></Field>
                                <Field label="At which visit" htmlFor={`step-${n}`} error={errors[`items.${n}.step`]}><select id={`step-${n}`} value={i.step} onChange={(e) => set(n, { step: e.target.value })}>{Array.from({ length: toothRules.mostSteps }, (_, x) => <option key={x} value={x + 1}>Visit {x + 1}</option>)}</select></Field>
                            </div>
                            {job?.surfaces && <Sides about={`Thing ${n + 1}`} value={i.surfaces} onChange={(s) => set(n, { surfaces: s })} />}
                            <Field label="Words for the patient" unit={job?.words ? undefined : 'if you want'} htmlFor={`words-${n}`}><input id={`words-${n}`} maxLength={200} autoComplete="off" value={i.words} onChange={(e) => set(n, { words: e.target.value })} /></Field>
                        </li>
                    );
                })}</ol>
                {wrong(errors.items)}
                {form.data.items.length < toothRules.mostItems && <Button quiet icon={Plus} className="justify-self-start max-sm:w-full" onClick={() => form.setData('items', [...form.data.items, { ...emptyItem(), step: form.data.items.at(-1)?.step ?? '1' }])}>Add another thing</Button>}
                <Field label="What else is possible, also doing nothing?" htmlFor="plan-other" error={errors.other}><textarea id="plan-other" rows={3} maxLength={600} value={form.data.other} onChange={(e) => { form.setData('other', e.target.value); form.clearErrors(); }} /></Field>
                <Field label="What can go wrong?" htmlFor="plan-risks" error={errors.risks}><textarea id="plan-risks" rows={3} maxLength={600} value={form.data.risks} onChange={(e) => { form.setData('risks', e.target.value); form.clearErrors(); }} /></Field>
                <p className="text-lg">Together: <b className="num">{money(total)}</b>{open > 0 && <span className="text-mute">. {open} without a price</span>}</p>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Save the plan</Button></div>
            </form>
        </Card>
    );
}

function DoneForm({ at, i, onDone }: { at: string; i: DentalItem; onDone: () => void }) {
    const form = useForm({ tooth: '', looked: false, words: '', key: newKey() });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`${at}/done`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            {i.twice && <p className="rounded-2xl bg-[#fff1cf] p-3"><b>This cannot be undone.</b> Count the teeth again, look at the picture, and ask the patient which tooth it is.</p>}
            {i.tooth !== null && <Field label="Type the number of the tooth you treated" htmlFor="again" error={form.errors.tooth}><input id="again" inputMode="numeric" maxLength={2} autoComplete="off" className="max-w-28" value={form.data.tooth} onChange={(e) => { form.setData('tooth', e.target.value.replace(/\D/g, '')); form.clearErrors(); }} /></Field>}
            <label className="flex min-h-11 items-center gap-3"><input type="checkbox" className="size-6 shrink-0" checked={form.data.looked} onChange={(e) => { form.setData('looked', e.target.checked); form.clearErrors(); }} /><span>I looked at the plan and at the {i.tooth === null ? 'patient' : 'tooth'} again</span></label>{wrong(form.errors.looked)}
            <Field label="A few words" unit="if you want" htmlFor="done-words"><input id="done-words" maxLength={500} autoComplete="off" value={form.data.words} onChange={(e) => form.setData('words', e.target.value)} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>It is done</Button></div>
        </form>
    );
}

function AnswerForm({ plan: p, patient, onDone }: { plan: DentalPlan; patient: MouthFile['patient']; onDone: () => void }) {
    const young = patient.age < 12;
    const form = useForm({ yes: true, total: p.total, by: young ? 'parent' : 'patient', who: young ? '' : patient.name, because: '' });
    return (
        <form noValidate className="mt-3 grid gap-4 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/teeth/plans/${p.id}/answer`, { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            <p>Go through each thing, what else is possible, what can go wrong, and the price of <b>{money(p.total)}</b>. Then ask.</p>
            <div role="group" aria-label="The answer" className="grid gap-2.5 sm:grid-cols-2"><Choice on={form.data.yes} onPick={() => form.setData('yes', true)} title="Yes, to all of it" /><Choice on={!form.data.yes} onPick={() => form.setData('yes', false)} title="No" /></div>
            {form.data.yes && <Chips label="Who said yes?" options={[['patient', 'The patient'], ['parent', 'A parent or guardian'], ['carer', 'Somebody who may decide']]} value={form.data.by} onPick={(k) => form.setData('by', k)} error={form.errors.by} />}
            <Field label="Name of who answered" htmlFor="who" error={form.errors.who}><input id="who" maxLength={80} autoComplete="off" value={form.data.who} onChange={(e) => { form.setData('who', e.target.value); form.clearErrors(); }} /></Field>
            {form.data.yes && !young && form.data.by !== 'patient' && <Field label="Why does the patient not say it?" htmlFor="because"><input id="because" maxLength={200} autoComplete="off" value={form.data.because} onChange={(e) => form.setData('because', e.target.value)} /></Field>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Write down the answer</Button></div>
        </form>
    );
}

function PlanCard({ p, file, onChange }: { p: DentalPlan; file: MouthFile; onChange: () => void }) {
    const [open, setOpen] = useState<string | null>(null);
    const at = `/centre/teeth/plans/${p.id}`;
    const close = () => setOpen(null);
    const steps = [...new Set(p.items.map((i) => i.step))];
    const left = p.items.filter((i) => i.state === 'open').length;
    const line = (i: DentalItem) => (
        <li key={i.id} className="rounded-2xl border-[1.5px] border-line p-3">
            <div className="flex flex-wrap items-start justify-between gap-2"><span className="min-w-0 break-words"><b className={`font-head text-lg ${i.state === 'dropped' ? 'line-through' : ''}`}>{i.title}{i.tooth !== null && `, tooth ${i.tooth}`}</b>{i.tooth !== null && <span className="block text-mute">{toothWords(i.tooth)}{i.surfaces.length > 0 && `. ${sides(i.surfaces)}`}</span>}{i.words && <span className="block">{i.words}</span>}{i.state !== 'open' && <span className="block text-mute">{i.state === 'done' ? `Done on ${day(i.done!)} by ${i.by}` : `Left out. ${i.why}`}</span>}</span><span className="num text-lg">{i.price === null ? 'No price' : money(i.price)}</span></div>
            {i.priceNow !== null && <p className="mt-1 text-mute">The price list says {money(i.priceNow)} today. The patient said yes to {money(i.price!)}. Tell the desk.</p>}
            {file.may && p.state === 'yes' && open !== `done ${i.id}` && open !== `drop ${i.id}` && open !== `back ${i.id}` && <div className="mt-2.5 flex flex-wrap gap-2">{i.state === 'open' && <><Button icon={Check} className={small} aria-label={`Done: ${i.title}${i.tooth ? `, tooth ${i.tooth}` : ''}`} onClick={() => setOpen(`done ${i.id}`)}>Done</Button><Button quiet className={small} aria-label={`Leave out: ${i.title}${i.tooth ? `, tooth ${i.tooth}` : ''}`} onClick={() => setOpen(`drop ${i.id}`)}>Leave out</Button></>}{i.state === 'done' && <Button quiet className={small} aria-label={`Take back: ${i.title}${i.tooth ? `, tooth ${i.tooth}` : ''}`} onClick={() => setOpen(`back ${i.id}`)}>Take back</Button>}</div>}
            {open === `done ${i.id}` && <DoneForm at={`${at}/items/${i.id}`} i={i} onDone={close} />}
            {open === `drop ${i.id}` && <WordsForm path={`${at}/items/${i.id}/drop`} label="Why is it not needed?" button="Leave it out" onDone={close} />}
            {open === `back ${i.id}` && <WordsForm path={`${at}/items/${i.id}/back`} label="What was wrong?" button="Take it back" onDone={close} />}
        </li>
    );
    return (
        <Card title={p.title} note={`Made on ${day(p.made)} by ${p.by}`} action={<Pill area={planArea[p.state]}>{p.state === 'yes' && left === 0 ? 'All done' : planWords[p.state]}</Pill>}>
            <p className="mb-3 text-lg">Together <b className="num">{money(p.total)}</b>{p.missingPrices > 0 && `. ${p.missingPrices} without a price`}{p.state === 'offered' && p.until && `. The price holds until ${day(p.until)}`}</p>
            {p.answer && <p className="mb-3 break-words">{p.state === 'no' ? 'No' : 'Yes'} on {day(p.answer.day)}, {p.answer.way === 'app' ? 'in the app' : `at the desk, by ${p.answer.who}`}{p.answer.because && `. ${p.answer.because}`}.</p>}
            {steps.map((s) => <div key={s} className="mb-3"><h3 className="mb-1.5 text-lg">Visit {s}</h3><ul className="grid gap-2">{p.items.filter((i) => i.step === s).map(line)}</ul></div>)}
            <dl className="mb-3 grid gap-2 sm:grid-cols-2"><div><dt className="text-mute">What else is possible</dt><dd className="break-words whitespace-pre-line">{p.other}</dd></div><div><dt className="text-mute">What can go wrong</dt><dd className="break-words whitespace-pre-line">{p.risks}</dd></div></dl>
            {open === 'answer' ? <AnswerForm plan={p} patient={file.patient} onDone={close} /> : open === 'end' ? <WordsForm path={`${at}/end`} label="Why do you close it?" button="Close the plan" onDone={close} /> : <div className="flex flex-wrap gap-2.5 max-sm:*:w-full">
                {file.may && p.state === 'draft' && <><Button icon={Check} onClick={() => router.post(`${at}/offer`, { total: p.total }, { preserveScroll: true })}>Show it at the desk</Button>{file.patient.inApp && <Button quiet icon={Smartphone} onClick={() => router.post(`${at}/offer`, { total: p.total, in_app: true }, { preserveScroll: true })}>Send it to the app</Button>}<Button quiet icon={Pencil} onClick={onChange}>Change</Button></>}
                {file.may && p.state === 'offered' && <Button icon={Check} onClick={() => setOpen('answer')}>Write down the answer</Button>}
                {file.may && ['offered', 'over', 'no'].includes(p.state) && <Button quiet icon={Pencil} onClick={() => router.post(`${at}/withdraw`, {}, { preserveScroll: true })}>Take back to change</Button>}
                {p.state === 'yes' && left > 0 && <Button quiet icon={CalendarPlus} onClick={() => router.visit(`/centre/patients/${file.patient.id}/visit`)}>Book a visit</Button>}
                {p.state !== 'draft' && <Button quiet icon={Printer} onClick={() => router.visit(`${at}/paper`)}>Paper</Button>}
                {file.may && p.state !== 'ended' && <Button quiet onClick={() => setOpen('end')}>Close the plan</Button>}
            </div>}
        </Card>
    );
}

export default function Teeth({ file: f, ...frame }: CentreFrame & { file: MouthFile }) {
    const [tooth, setTooth] = useState<number | null>(null);
    const [plan, setPlan] = useState<PlanSaid | null>(null);
    const [old, setOld] = useState(false);
    const active = f.plans.filter((p) => p.state !== 'ended');
    const past = f.plans.filter((p) => p.state === 'ended');
    const planned = new Set(active.filter((p) => p.state !== 'no').flatMap((p) => p.items.filter((i) => i.state === 'open' && i.tooth !== null).map((i) => i.tooth!)));
    const problems = Object.values(f.teeth).filter((t) => t.some((n) => n.look === 'problem')).length;
    const start = (n?: number) => setPlan({ plan: null, title: '', other: '', risks: '', items: [emptyItem(n ? String(n) : '')] });
    const change = (p: DentalPlan) => { setPlan({ plan: p.id, title: p.title, other: p.other, risks: p.risks, items: p.items.map((i) => ({ step: String(i.step), tooth: i.tooth === null ? '' : String(i.tooth), job: i.job, surfaces: i.surfaces, words: i.words, service: i.serviceId ?? '' })) }); window.scrollTo(0, 0); };
    return (
        <CentreShell at="teeth" title="Teeth" frame={frame}>
            <PatientHero p={f.patient} text={problems ? `${problems} ${problems === 1 ? 'tooth needs' : 'teeth need'} something.` : 'No problem is written down.'}>{f.may && !plan && <Button icon={ClipboardList} className="min-h-14 max-sm:w-full" onClick={() => start()}>New plan</Button>}</PatientHero>
            {plan ? <PlanForm key={plan.plan ?? 'new'} file={f} first={plan} onDone={() => setPlan(null)} /> : <>
                <Card className="mt-4" title="Chart" note="Tap a tooth"><Mouth teeth={f.teeth} planned={planned} age={f.patient.age} at={tooth} onPick={(n) => setTooth(tooth === n ? null : n)} />{tooth !== null && <ToothPanel key={tooth} tooth={tooth} file={f} onPlan={() => { start(tooth); window.scrollTo(0, 0); }} />}</Card>
                <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                    <div className="grid min-w-0 gap-4">{active.map((p) => <PlanCard key={p.id} p={p} file={f} onChange={() => change(p)} />)}{active.length === 0 && <Card title="Plans"><p>No plan is open.</p></Card>}
                        {past.length > 0 && <Button quiet aria-expanded={old} className="justify-self-start" onClick={() => setOld(!old)}>{old ? 'Hide' : 'Show'} closed plans ({past.length})</Button>}{old && past.map((p) => <PlanCard key={p.id} p={p} file={f} onChange={() => undefined} />)}</div>
                    <div className="grid min-w-0 gap-4">
                        <Card title="All lines of the chart" note="The newest first">{f.marks.length ? <ul className="grid gap-2">{f.marks.slice(0, 40).map((m) => <li key={m.id} className="border-b border-line pb-2 break-words last:border-0"><span className={m.gone ? 'text-mute line-through' : ''}><b>{m.tooth}</b> {m.title}{m.surfaces.length > 0 && ` (${m.surfaces.join(' ')})`}{m.words && `. ${m.words}`}</span><span className="block text-mute">{day(m.day)}, {m.by}{m.gone && `. Taken back by ${m.gone.by}: ${m.gone.why}`}</span></li>)}</ul> : <p>Nothing yet.</p>}</Card>
                        <History lines={f.lines} />
                    </div>
                </div>
            </>}
        </CentreShell>
    );
}
