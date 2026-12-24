import type { Area } from '@bwm/design';
import { useForm } from '@inertiajs/react';
import { Baby, CalendarDays, FileText, HeartHandshake, House, Plus, ShieldCheck, UserPlus, UserRound, Users, type LucideIcon } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Flower } from '@/kit/Flower';
import { useMessage } from '@/kit/page';
import { Shell, Welcome, type MenuItem } from '@/kit/Shell';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Choice, Field, IconBox, Notice } from '@/kit/ui';

type Relation = 'self' | 'child' | 'parent' | 'partner' | 'other';
interface Person { id: string; name: string; age: number; relation: Relation }

const look: Record<Relation, { title: string; icon: LucideIcon; area: Area }> = {
    self: { title: 'Me', icon: UserRound, area: 'centres' },
    child: { title: 'My child', icon: Baby, area: 'support' },
    parent: { title: 'My parent', icon: HeartHandshake, area: 'store' },
    partner: { title: 'My partner', icon: Users, area: 'control' },
    other: { title: 'Someone else', icon: UserPlus, area: 'setup' },
};
const menu: MenuItem<'home' | 'add'>[] = [
    { key: 'home', label: 'Home', icon: House, area: 'day' },
    { key: 'add', label: 'Add', icon: UserPlus, area: 'support' },
];
const help = [
    { question: 'Why add my family?', answer: 'You can book and see records for each person, all with your own phone number.' },
    { question: 'Who can see this?', answer: 'Only you. A doctor sees a record after you say yes.' },
];

function Add({ first, onSaved }: { first: boolean; onSaved: () => void }) {
    const form = useForm({ relation: (first ? 'self' : 'child') as Relation, first_name: '', last_name: '', birth_date: '' });
    const save = (e: FormEvent) => { e.preventDefault(); form.post('/me/people', { onSuccess: (page) => { if ((page.props.message as { kind?: string } | null)?.kind === 'done') onSaved(); } }); };
    return (
        <Card className="lg:max-w-3xl lg:p-7">
            <form onSubmit={save} noValidate className="grid gap-5">
                <div>
                    <p className="mb-2 font-semibold">Who is it?</p>
                    <div className="grid gap-2.5 sm:grid-cols-2" role="group" aria-label="Who is it?">
                        {(Object.keys(look) as Relation[]).filter((r) => first || r !== 'self').map((r) => <Choice key={r} on={form.data.relation === r} onPick={() => form.setData('relation', r)} title={look[r].title} icon={look[r].icon} area={look[r].area} />)}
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

export default function Me({ people }: { people: Person[]; worksSomewhere: boolean }) {
    const [at, go] = useState<'home' | 'add'>(people.length ? 'home' : 'add');
    const me = people.find((p) => p.relation === 'self');
    const children = people.filter((p) => p.age < 18).length;
    return (
        <Shell menu={menu} at={at} go={go} person={me?.name ?? 'You'} help={help} under={at === 'home' ? 'Your care' : 'Takes less than a minute'} title={at === 'home' ? (me ? `Hello, ${me.name.split(' ')[0]}` : 'Hello') : me ? 'Add a person' : 'Tell us who you are'}>
            <Notice message={useMessage()} />
            {at === 'add' && <Add key={people.length} first={!me} onSaved={() => go('home')} />}
            {at === 'home' && (
                <>
                    <Welcome title="Your family, one number" text="Add the people you care for. Booking and records come to this page next." action={{ label: 'Add a person', icon: Plus, run: () => go('add') }}
                        flower={<Flower petals={(Object.keys(look) as Relation[]).map((r) => ({ icon: look[r].icon, area: look[r].area, label: look[r].title, done: people.some((p) => p.relation === r) }))} value={String(people.length)} caption={people.length === 1 ? 'person' : 'people'} />} />
                    <Tiles tiles={[
                        { area: 'centres', icon: Users, value: String(people.length), label: 'People', note: 'Under your number' },
                        { area: 'support', icon: Baby, value: String(children), label: 'Children', note: 'You decide for them' },
                        { area: 'store', icon: CalendarDays, value: '0', label: 'Visits', note: 'Booking opens in sprint 4' },
                        { area: 'control', icon: FileText, value: '0', label: 'Records', note: 'Open in sprint 5' },
                    ]} />
                    <ul className="mt-4 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        {people.map((p) => <li key={p.id} data-area={look[p.relation].area} className="flex items-center gap-4 rounded-3xl bg-k-tint p-4"><IconBox icon={look[p.relation].icon} /><span className="min-w-0"><b className="block truncate font-head text-xl">{p.name}</b><span>{look[p.relation].title}, {p.age} {p.age === 1 ? 'year' : 'years'}</span></span></li>)}
                    </ul>
                    <p className="mt-5 flex items-start gap-2 text-mute"><ShieldCheck size={20} aria-hidden className="mt-0.5 shrink-0" />Names and birth dates are stored locked.</p>
                </>
            )}
        </Shell>
    );
}
