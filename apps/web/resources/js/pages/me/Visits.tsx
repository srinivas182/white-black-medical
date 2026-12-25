import { visitStates } from '@bwm/domain/visit';
import { router, useForm, usePage } from '@inertiajs/react';
import { Building2, CalendarCheck, CalendarDays, CalendarPlus, ClipboardList, KeyRound, Package, Users } from 'lucide-react';
import { useState } from 'react';
import { BarList } from '@/kit/charts';
import { Flower } from '@/kit/Flower';
import { MyShell, shortDay, type MyVisit } from '@/kit/MyShell';
import { Welcome } from '@/kit/Shell';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, IconBox } from '@/kit/ui';
import { visitLooks, VisitPill } from '@/kit/VisitList';

interface Named { id: string; name: string }

function Lines({ visits, empty }: { visits: MyVisit[]; empty: string }) {
    if (visits.length === 0) return <p>{empty}</p>;
    return (
        <ul className="grid gap-2.5 lg:grid-cols-2">
            {visits.map((v) => (
                <li key={v.id} data-area={visitLooks[v.state][0]}>
                    <button type="button" onClick={() => router.visit(`/me/visits/${v.link}/${v.id}`)} aria-label={`Open the visit of ${v.who} on ${shortDay(v.day)}`} className="flex w-full items-start gap-3.5 rounded-2xl border-[1.5px] border-line p-3 text-left hover:border-k-light">
                        <span className="min-w-20 rounded-xl bg-k-tint px-2.5 py-2 text-center text-k-ink"><span className="num block text-xl">{v.time}</span><span className="block text-[0.95rem]">{shortDay(v.day)}</span></span>
                        <span className="min-w-0 flex-1"><span className="flex flex-wrap items-center gap-x-3 gap-y-1"><b className="font-head text-lg">{v.who}</b><VisitPill state={v.state} /></span><span className="block text-mute">{v.service}, {v.staff}</span><span className="block text-mute">{v.centre}</span></span>
                    </button>
                </li>
            ))}
        </ul>
    );
}

function Connect({ family, onBack }: { family: Named[]; onBack: () => void }) {
    const form = useForm({ who: family.length === 1 ? family[0]!.id : '', code: '' });
    return (
        <Card title="I have a code" note="From the desk of your centre, after they looked at the ID. It works for 15 minutes." className="mt-4 lg:max-w-3xl">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/me/connect', { onSuccess: (p) => { if ((p.props.message as { kind?: string } | null)?.kind === 'done') onBack(); } }); }}>
                <Field label="Whose file is it?" htmlFor="who" error={form.errors.who}><select id="who" value={form.data.who} onChange={(e) => form.setData('who', e.target.value)}><option value="">Choose</option>{family.map((f) => <option key={f.id} value={f.id}>{f.name}</option>)}</select></Field>
                <Field label="Code" htmlFor="code" error={form.errors.code}><input id="code" inputMode="numeric" autoComplete="off" value={form.data.code} onChange={(e) => form.setData('code', e.target.value)} placeholder="1234 5678" className="!text-2xl" /></Field>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onBack}>Back</Button><Button type="submit" className="flex-1 sm:flex-none" disabled={form.processing}>Connect the file</Button></div>
            </form>
        </Card>
    );
}

export default function Visits({ next, before, links, family, ahead }: { next: MyVisit[]; before: MyVisit[]; links: { id: string; centre: string; person: string; checked: boolean }[]; family: Named[]; /** Visits paid ahead, or to buy. */ ahead: boolean }) {
    const [typing, setTyping] = useState(usePage().url.includes('?code'));
    const first = next[0];
    const centres = new Set(links.map((l) => l.centre));
    const all = [...next, ...before].filter((v) => v.state !== 'cancelled');
    const people = [...new Set(all.map((v) => v.who))].map((name) => ({ name, value: all.filter((v) => v.who === name).length }));
    const book = { label: 'Book a visit', icon: CalendarPlus, run: () => router.visit('/me/book') };
    return (
        <MyShell at="visits" title="Visits" under="You and your family">
            <Welcome title={first ? `${shortDay(first.day)}, ${first.time}` : 'Need a doctor?'} text={first ? `${first.who} sees ${first.staff} at ${first.centre}.` : 'Choose a free time for you or your family. No phone call.'} action={book}
                flower={<Flower petals={(['booked', 'arrived', 'inside', 'done', 'missed'] as const).map((s) => ({ icon: visitLooks[s][1], area: visitLooks[s][0], label: visitStates[s], done: all.some((v) => v.state === s) }))} value={String(next.length)} caption={next.length === 1 ? 'visit ahead' : 'visits ahead'} />} />
            <Tiles tiles={[
                { area: 'centres', icon: CalendarCheck, value: String(next.length), label: 'Coming up', note: first ? `Next: ${shortDay(first.day)}` : 'None booked' },
                { area: 'money', icon: ClipboardList, value: String(before.filter((v) => v.state === 'done').length), label: 'Done' },
                { area: 'support', icon: Users, value: String(people.length), label: 'People', note: 'With a visit' },
                { area: 'store', icon: Building2, value: String(centres.size), label: 'Centres', note: 'Where you have been' },
            ]} />
            {ahead && <button type="button" data-area="money" onClick={() => router.visit('/me/packages')} className="mt-4 flex w-full items-center gap-4 rounded-3xl bg-k-tint p-4 text-left"><IconBox icon={Package} /><span className="min-w-0 flex-1"><b className="block font-head text-xl">Visits paid ahead</b>What you have left, and what you can buy</span></button>}
            {typing ? <Connect family={family} onBack={() => setTyping(false)} /> : null}
            <Card title="Coming up" className="mt-4"><Lines visits={next} empty="Nothing booked." /></Card>
            {before.length > 0 && <Card title="Before" className="mt-4"><Lines visits={before} empty="" /></Card>}
            {people.length > 0 && <Card title="Visits per person" note="Without cancelled ones" className="mt-4 lg:max-w-3xl"><BarList rows={people} /></Card>}
            {!typing && family.length > 0 && <Button quiet icon={KeyRound} className="mt-4 max-sm:w-full" onClick={() => { setTyping(true); window.scrollTo(0, 0); }}>I have a code from my centre</Button>}
            <p className="mt-5 flex items-start gap-2 text-mute"><CalendarDays size={20} aria-hidden className="mt-0.5 shrink-0" />You see what you booked here. A visit that the desk booked shows after you type a code from the desk.</p>
        </MyShell>
    );
}
