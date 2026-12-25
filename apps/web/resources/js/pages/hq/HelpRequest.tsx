import { waited, type HelpThread } from '@bwm/domain/help';
import { router, useForm } from '@inertiajs/react';
import { Check, Eye, Send } from 'lucide-react';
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

export default function HelpRequest({ request: r, areas, hours, ...frame }: HqFrame & { request: Full; areas: Record<string, string>; hours: number[] }) {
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
