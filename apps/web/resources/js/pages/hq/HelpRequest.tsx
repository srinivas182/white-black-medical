import { waited, type HelpThread } from '@bwm/domain/help';
import { fixStates, type Fix } from '@bwm/domain/training';
import { router, useForm } from '@inertiajs/react';
import { Check, Eye, Hammer, Send } from 'lucide-react';
import { useState } from 'react';
import { FixFields, type FixAbout } from '@/kit/fixes';
import { HelpPill, Words } from '@/kit/help';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { hourWords, LookPill, type LookLine } from '@/kit/support';
import { Button, Card, Field } from '@/kit/ui';

interface Full extends HelpThread { name: string; phone: string; from: string; centreId: string | null; looks: LookLine[] }

function AskLook({ id, areas, hours }: { id: string; areas: Record<string, string>; hours: number[] }) {
    const form = useForm<{ areas: string[]; hours: number; why: string }>({ areas: [], hours: 1, why: '' });
    const turn = (key: string) => { form.setData('areas', form.data.areas.includes(key) ? form.data.areas.filter((a) => a !== key) : [...form.data.areas, key]); form.clearErrors('areas'); };
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/hq/help/${id}/look`); }}>
            <ul className="grid gap-2" aria-label="What you need to see">{Object.entries(areas).map(([key, title]) => { const on = form.data.areas.includes(key); return (
                <li key={key}><button type="button" role="checkbox" aria-checked={on} onClick={() => turn(key)} className={`flex min-h-12 w-full items-center gap-3 rounded-2xl border-2 px-3 py-2 text-left font-semibold ${on ? 'border-k bg-k-tint' : 'border-line'}`}><span className={`grid size-7 shrink-0 place-items-center rounded-lg border-2 ${on ? 'border-k bg-k text-white' : 'border-[#8b94a8]'}`}>{on && <Check size={18} aria-hidden />}</span>{title}</button></li>
            ); })}</ul>
            {form.errors.areas && <p role="alert" className="font-semibold text-bad">{form.errors.areas}</p>}
            <Field label="For how long" htmlFor="hours"><select id="hours" value={form.data.hours} onChange={(e) => form.setData('hours', Number(e.target.value))}>{hours.map((h) => <option key={h} value={h}>{hourWords(h)}</option>)}</select></Field>
            <Field label="Why? The centre reads this" htmlFor="why" error={form.errors.why}><textarea id="why" rows={2} maxLength={300} value={form.data.why} onChange={(e) => { form.setData('why', e.target.value); form.clearErrors('why'); }} /></Field>
            <Button type="submit" quiet icon={Eye} disabled={form.processing}>Ask the centre</Button>
        </form>
    );
}

/** One question, one line on the list. The same thing asked twice goes to the same line. */
function ToFix({ id, fixes }: { id: string; fixes: { id: string; title: string }[] }) {
    const [open, setOpen] = useState(false);
    const form = useForm<FixAbout & { fix: string; key: string }>({ fix: '', title: '', kind: '', harm: '', key: crypto.randomUUID() });
    if (!open) return <Button quiet icon={Hammer} className="w-full" onClick={() => setOpen(true)}>Put it on the list</Button>;
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/hq/help/${id}/fix`, { preserveScroll: true }); }}>
            {fixes.length > 0 && <Field label="Is it there already?" htmlFor="x-old" error={form.errors.fix}><select id="x-old" value={form.data.fix} onChange={(e) => { form.setData('fix', e.target.value); form.clearErrors(); }}><option value="">No, it is new</option>{fixes.map((f) => <option key={f.id} value={f.id}>{f.title}</option>)}</select></Field>}
            {form.data.fix === '' && <FixFields data={form.data} errors={form.errors} set={(about) => { form.setData((d) => ({ ...d, ...about })); form.clearErrors(); }} />}
            <p className="text-mute">The person gets a message now that it is on the list, and one when it is finished.</p>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setOpen(false)}>Back</Button><Button type="submit" className="flex-1" disabled={form.processing}>Put it there</Button></div>
        </form>
    );
}

export default function HelpRequest({ request: r, areas, hours, fix, fixes, ...frame }: HqFrame & { fix: Fix | null; fixes: { id: string; title: string }[]; request: Full; areas: Record<string, string>; hours: number[] }) {
    const form = useForm({ words: '', done: false });
    const send = (done: boolean) => { form.transform((d) => ({ ...d, done })); form.post(`/hq/help/${r.id}/answer`); };
    const busy = r.looks.some((l) => l.state === 'asked' || l.state === 'open');
    const rows: [string, string][] = [['From', r.from], ['Name', r.name], ['Phone', r.phone], ['About', r.topic], ['Asked', r.at], ...(r.page ? [['Was on the page', r.page] as [string, string]] : []), ...(r.waiting === null ? [] : [['Waits', waited(r.waiting)] as [string, string]])];
    return (
        <HqShell at="help" title={`Question ${r.number}`} frame={frame}>
            <div className="grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]">
                <Card title={r.topic} action={<HelpPill r={r} />}>
                    <Words thread={r} hq />
                    <form noValidate className="mt-5 grid gap-3" onSubmit={(e) => { e.preventDefault(); send(false); }}>
                        <Field label="Your answer" htmlFor="words" error={form.errors.words}><textarea id="words" rows={5} maxLength={4000} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field>
                        <p className="text-mute">Short and simple. No advice about health. The person gets a message that the answer is here, without your words.</p>
                        <div className="flex flex-wrap gap-2.5"><Button quiet disabled={form.processing} onClick={() => send(true)}>Send and finish</Button><Button type="submit" icon={Send} className="flex-1" disabled={form.processing}>Send the answer</Button></div>
                    </form>
                </Card>
                <div className="grid min-w-0 gap-4">
                    <Card title="Who asks"><dl className="grid gap-2">{rows.map(([k, v]) => <div key={k} className="flex flex-wrap justify-between gap-x-4"><dt className="text-mute">{k}</dt><dd className="font-semibold break-words">{v}</dd></div>)}</dl></Card>
                    <Card title="Something to repair?" note={fix ? undefined : 'Then everybody who asked hears when it is finished'}>{fix ? <div className="grid gap-2.5"><p><b>{fix.title}</b><span className="block text-mute">{fixStates[fix.state]}. {fix.asked} {fix.asked === 1 ? 'person' : 'people'} asked</span></p><Button quiet icon={Hammer} onClick={() => router.visit('/hq/fixes')}>Open the list</Button></div> : <ToFix id={r.id} fixes={fixes} />}</Card>
                    {r.centreId && (
                        <Card title="Look into the centre" note="Only after a yes of the centre, and only for reading">
                            <ul className="grid gap-3 not-empty:mb-4">{r.looks.map((l) => (
                                <li key={l.id} className="grid gap-2.5 rounded-2xl border-[1.5px] border-line p-3.5">
                                    <span className="flex flex-wrap items-center justify-between gap-2"><b>{l.who}, {hourWords(l.hours)}</b><LookPill state={l.state} /></span>
                                    {l.state === 'open' && l.mine ? <><span>Until {l.until}</span>{Object.entries(l.areas).map(([key, title]) => <Button key={key} quiet icon={Eye} onClick={() => router.visit(`/hq/help/looks/${l.id}/${key}`)}>{title}</Button>)}<Button onClick={() => router.post(`/hq/help/looks/${l.id}/leave`)}>I am finished</Button></> : <span className="text-mute">{Object.values(l.areas).join(', ')}</span>}
                                </li>
                            ))}</ul>
                            {!busy && <AskLook id={r.id} areas={areas} hours={hours} />}
                        </Card>
                    )}
                </div>
            </div>
        </HqShell>
    );
}
