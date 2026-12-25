import { amountOf, type PullFile, type PullPerson } from '@bwm/domain/shelf';
import { router, useForm } from '@inertiajs/react';
import { Check, MessageSquareText, Phone, PhoneOff, Send, Trash2, UserCheck, UserRound, Users } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Back, when } from '@/kit/shelf';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

function Person({ p, pull, unit }: { p: PullPerson; pull: string; unit: string }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ note: '' });
    return (
        <li className="rounded-3xl border-[1.5px] border-line p-4">
            <div className="flex flex-wrap items-start justify-between gap-2.5"><button type="button" onClick={() => router.visit(`/centre/patients/${p.patient}`)} className="min-h-11 text-left font-head text-lg font-bold break-words underline underline-offset-4">{p.name}</button>{p.reached ? <Pill area="money" icon={Check}>Reached</Pill> : p.state === 'sent' ? <Pill area="centres" icon={MessageSquareText}>Message sent</Pill> : p.state === 'call' ? <Pill area="store" icon={PhoneOff}>No message</Pill> : <Pill area="day">Not told yet</Pill>}</div>
            <p className="text-mute break-words">{p.sure ? `${amountOf(p.amount, unit)}, last on ${day(p.day)}` : `Written by hand on ${day(p.day)}. Only the batch number fits: look in the file first`}</p>
            {p.reached ? <p className="mt-1 break-words">{p.reached.by}, {when(p.reached.at)}{p.reached.note && `. ${p.reached.note}`}</p> : <>
                {!open && <div className="mt-2.5 flex flex-wrap gap-2.5 max-sm:*:w-full">{p.phone && <a href={`tel:${p.phone}`} className="inline-flex min-h-12 items-center justify-center gap-2 rounded-2xl border-[1.5px] border-line px-5 font-head font-bold"><Phone size={20} aria-hidden />{p.phone}</a>}<Button quiet icon={UserCheck} aria-label={`I spoke with ${p.name}`} onClick={() => setOpen(true)}>I spoke with them</Button></div>}
                {open && <form noValidate className="mt-3 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/shelf/pulls/${pull}/people/${p.id}`, { preserveScroll: true }); }}><Field label="What did you agree?" unit="you can leave it empty" htmlFor={`note-${p.id}`} error={form.errors.note}><input id={`note-${p.id}`} maxLength={300} autoComplete="off" value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} placeholder="Brings it back today, feels well" /></Field><div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={Check} disabled={form.processing}>Write it down</Button><Button quiet onClick={() => setOpen(false)}>Back</Button></div></form>}
            </>}
        </li>
    );
}

export default function Pull({ pull: p, ...frame }: CentreFrame & { pull: PullFile }) {
    const n = p.numbers;
    const waiting = p.people?.filter((x) => x.state === 'found' && !x.reached).length ?? 0;
    return (
        <CentreShell at="shelf" title={`Pulled back, number ${p.number}`} frame={frame}>
            <Back />
            <section data-area="store" className="flex flex-wrap items-center gap-4 rounded-3xl bg-k-tint p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl break-words">Do not give {p.item}</h2><p className="mt-1 font-head text-xl font-bold break-words">{p.batch ? `Batch ${p.batch}` : 'All batches'}</p><p className="mt-1 text-lg break-words">{p.why}</p><p className="mt-1 text-mute">{p.vendor ? 'Called back by the vendor' : p.by}, {when(p.at)}</p></div>
                {waiting > 0 && <Button icon={Send} className="min-h-14 max-sm:w-full" onClick={() => router.post(`/centre/shelf/pulls/${p.id}/tell`, {}, { preserveScroll: true })}>{`Tell ${waiting} ${waiting === 1 ? 'patient' : 'patients'} now`}</Button>}
            </section>
            <Tiles tiles={[{ area: 'centres', icon: Users, value: String(n.found), label: 'Got it' }, { area: 'support', icon: MessageSquareText, value: String(n.told), label: 'Have a message', note: p.minutes === null ? undefined : p.minutes <= 1 ? 'Within a minute' : `After ${p.minutes} minutes` }, { area: 'money', icon: UserCheck, value: String(n.reached), label: 'Spoken with' }, { area: 'store', icon: Phone, value: String(n.left), label: 'Still to reach' }]} />
            {p.aside > 0 && <Card area="day" title={`${amountOf(p.aside, p.unit)} still in the building`} note="Put them in a marked box, apart from the rest. Then send them back or have them destroyed." className="mt-4"><Button quiet icon={Trash2} className="max-sm:w-full" onClick={() => router.visit(`/centre/shelf/items/${p.itemId}`)}>Take them off the shelf</Button></Card>}
            <Card title="Who got it" note="The message only says: please call us. It names no medicine." className="mt-4">
                {p.people === null ? <p>Names are only for the people who give care or medicine. Ask one of them to call.</p> : p.people.length === 0 ? <p className="flex items-center gap-3"><UserRound aria-hidden className="shrink-0" />Nobody in your files. Look also in your papers: what was not written down cannot be found.</p> : <ul className="grid items-start gap-3 lg:grid-cols-2">{p.people.map((x) => <Person key={x.id} p={x} pull={p.id} unit={p.unit} />)}</ul>}
            </Card>
        </CentreShell>
    );
}
