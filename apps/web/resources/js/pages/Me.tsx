import type { Area } from '@bwm/design';
import { router, useForm } from '@inertiajs/react';
import { Baby, CalendarHeart, HandHeart, CalendarCheck, CalendarDays, CalendarPlus, ClipboardList, FileText, HeartHandshake, Pencil, Plus, ShieldCheck, UserPlus, UserRound, Users, type LucideIcon } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Flower } from '@/kit/Flower';
import { AskedBar } from '@/kit/asked';
import { myHelp, myHelpAt, myMenu, myPaths, shortDay, type MyKey, type MyVisit } from '@/kit/MyShell';
import { useMessage } from '@/kit/page';
import { Shell, Welcome } from '@/kit/Shell';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Choice, Field, IconBox, Notice } from '@/kit/ui';

type Relation = 'self' | 'child' | 'parent' | 'partner' | 'other';
interface Person { id: string; name: string; first_name: string; last_name: string; birth_date: string; age: number; relation: Relation }

const look: Record<Relation, { title: string; icon: LucideIcon; area: Area }> = {
    self: { title: 'Me', icon: UserRound, area: 'centres' },
    child: { title: 'My child', icon: Baby, area: 'support' },
    parent: { title: 'My parent', icon: HeartHandshake, area: 'store' },
    partner: { title: 'My partner', icon: Users, area: 'control' },
    other: { title: 'Someone else', icon: UserPlus, area: 'setup' },
};
function PersonForm({ person, first, onSaved }: { person?: Person; first: boolean; onSaved: () => void }) {
    const form = useForm({ relation: person?.relation ?? ((first ? 'self' : 'child') as Relation), first_name: person?.first_name ?? '', last_name: person?.last_name ?? '', birth_date: person?.birth_date ?? '' });
    const save = (e: FormEvent) => { e.preventDefault(); form.submit(person ? 'put' : 'post', person ? `/me/people/${person.id}` : '/me/people', { onSuccess: (page) => { if ((page.props.message as { kind?: string } | null)?.kind === 'done') onSaved(); } }); };
    return (
        <Card className="lg:max-w-3xl lg:p-7">
            <form onSubmit={save} noValidate className="grid gap-5">
                <div>
                    <p className="mb-2 font-semibold">Who is it?</p>
                    <div className="grid gap-2.5 sm:grid-cols-2" role="group" aria-label="Who is it?">
                        {(Object.keys(look) as Relation[]).filter((r) => first || r !== 'self' || person?.relation === 'self').map((r) => <Choice key={r} on={form.data.relation === r} onPick={() => form.setData('relation', r)} title={look[r].title} icon={look[r].icon} area={look[r].area} />)}
                    </div>
                </div>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="First name" htmlFor="first_name" error={form.errors.first_name}><input id="first_name" value={form.data.first_name} onChange={(e) => form.setData('first_name', e.target.value)} /></Field>
                    <Field label="Last name" htmlFor="last_name" error={form.errors.last_name}><input id="last_name" value={form.data.last_name} onChange={(e) => form.setData('last_name', e.target.value)} /></Field>
                    <Field label="Birth date" htmlFor="birth_date" error={form.errors.birth_date}><input id="birth_date" type="date" value={form.data.birth_date} onChange={(e) => form.setData('birth_date', e.target.value)} /></Field>
                </div>
                <Button type="submit" className="sm:justify-self-start" disabled={form.processing}>Save this person</Button>
            </form>
        </Card>
    );
}

export default function Me({ people, visits, records, asked }: { people: Person[]; visits: MyVisit[]; records: number; asked: number }) {
    const [at, setAt] = useState<'home' | 'add'>(people.length && !new URLSearchParams(window.location.search).has('add') ? 'home' : 'add');
    const [person, setPerson] = useState<Person | undefined>();
    const go = (key: MyKey) => { setPerson(undefined); if (key === 'home' || key === 'add') setAt(key); else router.visit(myPaths[key]); };
    const next = visits[0];
    const correct = (p: Person) => { setPerson(p); setAt('add'); window.scrollTo(0, 0); };
    const me = people.find((p) => p.relation === 'self');
    const children = people.filter((p) => p.age < 18).length;
    return (
        <Shell menu={myMenu} at={at} go={go} person={me?.name ?? 'You'} help={myHelp} askAt={myHelpAt} under={at === 'home' ? 'Your care' : 'Takes less than a minute'} title={at === 'home' ? (me ? `Hello, ${me.name.split(' ')[0]}` : 'Hello') : person ? `Correct ${person.first_name}` : me ? 'Add a person' : 'Tell us who you are'}>
            <Notice message={useMessage()} />
            {at === 'add' && <PersonForm key={person?.id ?? people.length} person={person} first={!me} onSaved={() => go('home')} />}
            {at === 'home' && (
                <>
                    {asked > 0 && <AskedBar n={asked} />}
                    <Welcome title={next ? `${next.who}: ${shortDay(next.day)}, ${next.time}` : 'Need a doctor?'} text={next ? `${next.staff} at ${next.centre}.` : 'Choose a free time for you or your family. No phone call.'} action={next ? { label: 'Open this visit', icon: CalendarCheck, run: () => router.visit(`/me/visits/${next.link}/${next.id}`) } : { label: 'Book a visit', icon: CalendarPlus, run: () => router.visit('/me/book') }}
                        flower={<Flower petals={(Object.keys(look) as Relation[]).map((r) => ({ icon: look[r].icon, area: look[r].area, label: look[r].title, done: people.some((p) => p.relation === r) }))} value={String(people.length)} caption={people.length === 1 ? 'person' : 'people'} />} />
                    <Tiles tiles={[
                        { area: 'centres', icon: Users, value: String(people.length), label: 'People', note: 'Under your number' },
                        { area: 'support', icon: Baby, value: String(children), label: 'Children', note: 'You decide for them' },
                        { area: 'store', icon: CalendarDays, value: String(visits.length), label: 'Visits', note: visits.length ? 'Coming up' : 'None booked' },
                        { area: 'control', icon: FileText, value: String(records), label: 'In your passport', note: records ? 'Written or added by you' : 'Add medicines and papers' },
                    ]} />
                    <ul className="mt-4 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        {people.map((p) => <li key={p.id} data-area={look[p.relation].area}><button type="button" aria-label={`Correct ${p.name}`} onClick={() => correct(p)} className="flex w-full items-center gap-4 rounded-3xl bg-k-tint p-4 text-left"><IconBox icon={look[p.relation].icon} /><span className="min-w-0 flex-1"><b className="block truncate font-head text-xl">{p.name}</b><span>{look[p.relation].title}, {p.age} {p.age === 1 ? 'year' : 'years'}</span></span><Pencil size={20} aria-hidden className="shrink-0 text-k" /></button></li>)}
                    </ul>
                    <div className="mt-4 flex flex-wrap gap-2.5">{next && <Button quiet icon={CalendarPlus} className="max-sm:w-full" onClick={() => router.visit('/me/book')}>Book another visit</Button>}<Button quiet icon={CalendarHeart} className="max-sm:w-full" onClick={() => router.visit('/me/care')}>What comes next</Button><Button quiet icon={ClipboardList} className="max-sm:w-full" onClick={() => router.visit('/me/treatment')}>My treatment</Button><Button quiet icon={HandHeart} className="max-sm:w-full" onClick={() => router.visit('/me/home')}>Help at home</Button><Button quiet icon={Plus} className="max-sm:w-full" onClick={() => go('add')}>Add a person</Button></div>
                    <p className="mt-5 flex items-start gap-2 text-mute"><ShieldCheck size={20} aria-hidden className="mt-0.5 shrink-0" />Names and birth dates are stored locked.</p>
                </>
            )}
        </Shell>
    );
}
