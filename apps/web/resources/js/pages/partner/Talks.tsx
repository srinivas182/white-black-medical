import { talkStates, type Talk, type TalksPage, type TalkState } from '@bwm/domain/partners';
import { router, useForm } from '@inertiajs/react';
import { CalendarClock, Check, DoorOpen, Handshake, MonitorPlay, Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import { BarList } from '@/kit/charts';
import { Few } from '@/kit/few';
import { day } from '@/kit/money';
import { PartnerShell, type PartnerFrame } from '@/kit/partners';
import { Chips, small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

function Move({ t, today, onDone }: { t: Talk; today: string; onDone: () => void }) {
    const form = useForm({ state: t.state as string, note: t.note, next: t.next !== null && t.next >= today ? t.next : '' });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.put(`/partner/talks/${t.id}`, { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            <Chips label="How far are you?" options={Object.entries(talkStates).map(([k, s]) => [k, s.title] as [string, string])} value={form.data.state} onPick={(v) => form.setData('state', v)} error={form.errors.state} />
            <Field label="Remark" unit="no name of a patient" htmlFor={`note-${t.id}`} error={form.errors.note}><input id={`note-${t.id}`} maxLength={200} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} /></Field>
            {form.data.state !== 'no' && <Field label="Talk again on" unit="if you want" htmlFor={`next-${t.id}`} error={form.errors.next}><input id={`next-${t.id}`} type="date" min={today} className="sm:!w-56" value={form.data.next} onChange={(e) => form.setData('next', e.target.value)} /></Field>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Save</Button>
                <Button quiet onClick={() => router.delete(`/partner/talks/${t.id}`, { preserveScroll: true })}>Take it off the list</Button></div>
        </form>
    );
}

export default function Talks({ page: p, ...frame }: PartnerFrame & { page: TalksPage }) {
    const [adding, setAdding] = useState(false);
    const [open, setOpen] = useState('');
    const states = Object.keys(talkStates) as TalkState[];
    return (
        <PartnerShell at="talks" title="Talks" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{p.due > 0 ? `${p.due} ${p.due === 1 ? 'practice waits' : 'practices wait'} for you` : 'Nobody waits for you today'}</h2><p className="mt-1 text-lg">This list is yours. Our team sees how many, not which.</p></div>
                {!adding && !frame.partner.ended && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => setAdding(true)}>Add a practice</Button>}</section>
            {adding && <Few path="/partner/talks" button="Put it on the list" onDone={() => setAdding(false)} words="Only the practice. No person and no phone number, so there is nothing to protect." boxes={[{ key: 'name', label: 'Name of the practice', most: 120 }, { key: 'town', label: 'Town or suburb', most: 80 }]} />}
            <Tiles tiles={[{ area: 'day', icon: CalendarClock, value: String(p.due), label: 'Talk again now' }, { area: 'centres', icon: Handshake, value: String(p.counts.talk), label: 'We talk' }, { area: 'control', icon: MonitorPlay, value: String(p.counts.shown), label: 'Have seen it' }, { area: 'money', icon: DoorOpen, value: String(p.counts.asked), label: 'Ask to join' }]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                <Card area="store" title="Practices" note="The next day comes first">{p.talks.length === 0 ? <p>Nothing on the list yet.</p> : <ul className="grid gap-3">{p.talks.map((t) => (
                    <li key={t.id} data-testid="talk" className="rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-start justify-between gap-2"><span className="min-w-0 flex-1 basis-44"><b className="font-head text-lg break-words">{t.name}</b><span className="block text-mute break-words">{t.town}</span></span><Pill area={talkStates[t.state].area}>{talkStates[t.state].title}</Pill></div>
                        {t.note && <p className="mt-1.5 break-words">{t.note}</p>}
                        <div className="mt-2 flex flex-wrap items-center justify-between gap-2"><span className={t.next !== null && t.next <= p.today ? 'font-semibold' : 'text-mute'}>{t.next === null ? `${t.by}, ${day(t.on)}` : `Talk again on ${day(t.next)}`}</span>{!frame.partner.ended && open !== t.id && <Button quiet icon={Pencil} className={small} aria-label={`Change: ${t.name}`} onClick={() => setOpen(t.id)}>Change</Button>}</div>
                        {open === t.id && <Move t={t} today={p.today} onDone={() => setOpen('')} />}</li>))}</ul>}</Card>
                <Card area="control" title="How far they are"><BarList rows={states.map((s) => ({ name: talkStates[s].title, value: p.counts[s] }))} /></Card>
            </div>
        </PartnerShell>
    );
}
