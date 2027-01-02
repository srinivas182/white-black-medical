import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, MessageCircle, PackageCheck, PhoneCall, UserCheck } from 'lucide-react';
import { useState } from 'react';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { kindNames, sources, stageOf, stages, type LeadRow } from '@/kit/leads';
import { day, money } from '@/kit/money';
import { small, taken, WordsForm } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

interface One extends LeadRow { words: string | null; agent: { id: string; name: string } | null; why: string | null; request: string | null; today: string; notes: { id: number; by: string; words: string; at: string }[]; packages: { key: string; title: string; per: string; cents: number; price: string }[] }

function Order({ l, onDone }: { l: One; onDone: () => void }) {
    const form = useForm({ package: l.packages.some((p) => p.key === l.kind) ? l.kind : '', centre_name: l.place, town: l.town, practice_number: '' });
    const p = l.packages.find((x) => x.key === form.data.package);
    const box = (k: 'centre_name' | 'town' | 'practice_number') => ({ id: `o-${k}`, value: form.data[k], onChange: (e: { target: { value: string } }) => { form.setData(k, e.target.value); form.clearErrors(k); } });
    return (
        <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/hq/leads/${l.id}/order`, { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            <Field label="Package" htmlFor="o-package" error={form.errors.package}><select id="o-package" value={form.data.package} onChange={(e) => { form.setData('package', e.target.value); form.clearErrors('package'); }}><option value="">Choose</option>{l.packages.map((x) => <option key={x.key} value={x.key}>{x.title}, {x.price} per {x.per}</option>)}</select></Field>
            {p && l.units && <p className="rounded-2xl bg-white p-3">{l.units} times {p.price} per {p.per} is <b>{money(p.cents * l.units)} a month</b>.</p>}
            <Field label="Name of the centre" htmlFor="o-centre_name" error={form.errors.centre_name}><input {...box('centre_name')} maxLength={120} /></Field><Field label="Town" htmlFor="o-town" error={form.errors.town}><input {...box('town')} maxLength={80} /></Field>
            <Field label="Practice number" unit="if they know it" htmlFor="o-practice_number" error={form.errors.practice_number}><input {...box('practice_number')} inputMode="numeric" maxLength={20} /></Field>
            <p>{l.name} gets a message, and the request goes through the same checks as any other.</p>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Make the order</Button></div>
        </form>
    );
}

export default function Lead({ lead: l, mayOpen, ...frame }: HqFrame & { lead: One; mayOpen: boolean }) {
    const [open, setOpen] = useState<'' | 'order' | 'lost'>('');
    const note = useForm({ words: '', next: '' });
    const at = stages.findIndex((s) => s.key === l.stage);
    const closed = l.stage === 'won' || l.stage === 'lost';
    const go = (path: string, data = {}) => router.post(`/hq/leads/${l.id}/${path}`, data, { preserveScroll: true });
    return (
        <HqShell at="leads" title={l.place || l.name} frame={{ ...frame, mayOpen }}>
            <Button quiet icon={ArrowLeft} className={small} onClick={() => router.visit('/hq/leads')}>Leads</Button>
            <section className="hero mt-3 rounded-3xl p-5 lg:p-7"><div className="flex flex-wrap items-center gap-2"><h2 className="text-3xl">{l.name}</h2><Pill area={stageOf(l.stage).area}>{stageOf(l.stage).title}</Pill></div>
                <p className="mt-1 text-lg">{kindNames[l.kind]}{l.units ? `, ${l.units}` : ''}{l.town && `, ${l.town}`}. {sources[l.source]}{l.agent && `: ${l.agent.name}`}, on {day(l.on)}.</p>
                {l.meet && <p className="mt-1 text-lg font-semibold">Talk on {day(l.meet.day)} at {l.meet.time}</p>}{l.words && <p className="mt-2 rounded-2xl bg-white p-3.5 break-words">{l.words}</p>}{l.why && <p className="mt-2">Why it did not work: {l.why}</p>}
                <div className="mt-3 flex flex-wrap gap-2.5"><a href={`tel:${l.phone}`} className="inline-flex min-h-12 items-center gap-2 rounded-2xl bg-k px-5 font-head text-lg font-bold text-white max-sm:w-full max-sm:justify-center"><PhoneCall size={20} aria-hidden />Call {l.phone}</a><a href={`https://wa.me/${l.phone.replace(/\D/g, '')}`} target="_blank" rel="noopener" className="inline-flex min-h-12 items-center gap-2 rounded-2xl border-[1.5px] border-line bg-white px-4 font-head text-lg font-bold max-sm:w-full max-sm:justify-center"><MessageCircle size={20} aria-hidden />WhatsApp</a>{!closed && l.owner !== frame.me.name && <Button quiet icon={UserCheck} onClick={() => go('mine')} className="max-sm:w-full">I look after it</Button>}</div>
                <p className="mt-2 text-mute">{l.owner ? `${l.owner} looks after it.` : 'Nobody looks after it yet.'}</p></section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <div className="grid gap-4">
                    <Card area="centres" title="Where it stands" note={stageOf(l.stage).next}>
                        <ol className="grid gap-2">{stages.slice(0, 6).map((s, i) => <li key={s.key} className="flex items-center gap-2.5"><span aria-hidden className={`grid size-8 shrink-0 place-items-center rounded-full font-bold ${i < at || l.stage === 'won' ? 'bg-good text-white' : i === at ? 'bg-k text-white' : 'bg-[#f1f4fa] text-mute'}`}>{i < at || l.stage === 'won' ? <Check size={18} /> : i + 1}</span><span className={`flex-1 ${i === at ? 'font-bold' : ''}`}>{s.title}</span>
                            {!closed && l.stage !== 'order' && i > 0 && i < 4 && i !== at && <Button quiet className={small} aria-label={`Move to ${s.title}`} onClick={() => go('move', { stage: s.key })}>{i < at ? 'Back to here' : 'Now here'}</Button>}</li>)}</ol>
                        {l.stage === 'lost' && <Button quiet className="mt-3" onClick={() => go('move', { stage: 'talk' })}>Open it again</Button>}
                        {l.request && frame.maySeeRequests && <Button quiet className="mt-3" onClick={() => router.visit('/hq/requests')}>See the request</Button>}
                        {!closed && open === '' && <div className="mt-4 flex flex-wrap gap-2.5">{l.stage !== 'order' && <Button icon={PackageCheck} onClick={() => setOpen('order')}>They said yes: make the order</Button>}<Button quiet onClick={() => setOpen('lost')}>Not now</Button></div>}
                        {open === 'order' && <div className="mt-4"><Order l={l} onDone={() => setOpen('')} /></div>}
                        {open === 'lost' && <div className="mt-4"><WordsForm path={`/hq/leads/${l.id}/move`} label="Why did it not work?" button="Close it" more={{ stage: 'lost' }} onDone={() => setOpen('')} /></div>}
                    </Card>
                </div>
                <Card area="day" title="What was said" note="Nothing about patients here">
                    <form noValidate className="mb-4 grid gap-3" onSubmit={(e) => { e.preventDefault(); note.post(`/hq/leads/${l.id}/note`, { preserveScroll: true, onSuccess: (x) => { if (taken(x)) note.reset(); } }); }}>
                        <Field label="What did you talk about?" htmlFor="n-words" error={note.errors.words}><textarea id="n-words" rows={3} maxLength={1000} value={note.data.words} onChange={(e) => { note.setData('words', e.target.value); note.clearErrors('words'); }} /></Field>
                        <Field label="Next step on" unit="if there is one" htmlFor="n-next" error={note.errors.next}><input id="n-next" type="date" min={l.today} value={note.data.next} onChange={(e) => { note.setData('next', e.target.value); note.clearErrors('next'); }} /></Field>
                        <div><Button type="submit" icon={Check} disabled={note.processing}>Write it down</Button></div>
                    </form>
                    {l.next && <p className="mb-3 font-semibold">Next step on {day(l.next)}</p>}
                    {l.notes.length === 0 ? <p>Nothing is written yet.</p> : <ul className="grid gap-3">{l.notes.map((n) => <li key={n.id} className="border-l-4 border-k pl-3"><p className="break-words whitespace-pre-line">{n.words}</p><p className="text-mute">{n.by}, {n.at}</p></li>)}</ul>}
                </Card>
            </div>
        </HqShell>
    );
}
