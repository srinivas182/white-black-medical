import { levels, levelTitle, needs, waited, type CrewPage, type Level, type Need } from '@bwm/domain/ambulances';
import { router, useForm } from '@inertiajs/react';
import { Plus, Truck, UserPlus, UsersRound } from 'lucide-react';
import { useState } from 'react';
import { RoomShell, type RoomFrame } from '@/kit/ambulances';
import { Tick } from '@/kit/calls';
import { Chips, small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

type Row = CrewPage['teams'][number];
const looks = { free: ['money', 'Free'], busy: ['control', 'On a trip'], off: ['setup', 'Does not work now'] } as const;

function TeamForm({ t, onDone }: { t?: Row; onDone: () => void }) {
    const form = useForm<{ name: string; level: Level | ''; can: Need[] }>({ name: t?.name ?? '', level: t?.level ?? '', can: t?.can ?? [] });
    const d = form.data;
    const go = { onSuccess: (p: { props: Record<string, unknown> }) => { if (taken(p)) onDone(); } };
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); if (t) form.put(`/ambulance/teams/${t.id}`, go); else form.post('/ambulance/teams', go); }}>
            <Field label="Name of the team or car" htmlFor="tm-name" error={form.errors.name}><input id="tm-name" maxLength={60} autoComplete="off" value={d.name} onChange={(e) => { form.setData('name', e.target.value); form.clearErrors('name'); }} /></Field>
            <Chips label="What is the crew registered for?" options={levels.map((l) => [l.key, l.title])} value={d.level} onPick={(v) => { form.setData('level', v); form.clearErrors('level'); }} error={form.errors.level} />
            <fieldset><legend className="mb-1.5 font-semibold">What is in the car?</legend><div className="grid gap-2 sm:grid-cols-2">{(Object.keys(needs) as Need[]).map((n) => <Tick key={n} on={d.can.includes(n)} onFlip={() => form.setData('can', d.can.includes(n) ? d.can.filter((x) => x !== n) : [...d.can, n])}>{needs[n]}</Tick>)}</div></fieldset>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save</Button></div>
        </form>
    );
}

function PersonForm({ teams, onDone }: { teams: Row[]; onDone: () => void }) {
    const form = useForm<{ name: string; phone: string; role: 'crew' | 'room'; team: string }>({ name: '', phone: '', role: 'crew', team: '' });
    const text = (k: 'name' | 'phone', label: string, max: number) => <Field label={label} htmlFor={`pe-${k}`} error={form.errors[k]}><input id={`pe-${k}`} maxLength={max} autoComplete="off" value={form.data[k]} onChange={(e) => { form.setData(k, e.target.value); form.clearErrors(k); }} /></Field>;
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, team: d.role === 'crew' ? d.team || null : null }) as never); form.post('/ambulance/people', { onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <div className="grid gap-4 sm:grid-cols-2">{text('name', 'Name', 100)}{text('phone', 'Phone', 30)}</div>
            <Chips label="What does this person do?" options={[['crew', 'Drives in a team'], ['room', 'Works in the control room']]} value={form.data.role} onPick={(v) => { form.setData('role', v); form.clearErrors(); }} />
            {form.data.role === 'crew' && (teams.length === 0 ? <p>First write down a team.</p> : <Chips label="Which team?" options={teams.map((t) => [t.id, t.name])} value={form.data.team} onPick={(v) => { form.setData('team', v); form.clearErrors('team'); }} error={form.errors.team} />)}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Invite</Button></div>
        </form>
    );
}

/** Which teams work, what they can do, and who may sign in. */
export default function Teams({ page: p, frame }: RoomFrame & { page: CrewPage }) {
    const [does, setDoes] = useState('');
    const on = p.teams.filter((t) => t.state !== 'off');
    return (
        <RoomShell at="teams" title="Teams" frame={frame}>
            <Tiles tiles={[{ area: 'centres', icon: Truck, value: `${on.length} of ${p.teams.length}`, label: 'Teams work now' }, { area: 'money', icon: Truck, value: String(on.filter((t) => t.state === 'free').length), label: 'Free' }, { area: 'day', icon: Truck, value: String(on.filter((t) => t.spot === null).length), label: 'Place not shared' }, { area: 'support', icon: UsersRound, value: String(p.people.length), label: 'People' }]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="centres" title="Teams" note="A request finds only teams that can do what is ticked here">{does === 'new' ? <TeamForm onDone={() => setDoes('')} /> : <><Button icon={Plus} quiet={p.teams.length > 0} className="mb-4 max-sm:w-full" onClick={() => setDoes('new')}>New team</Button><ul className="grid gap-3">{p.teams.map((t) => <li key={t.id} className="grid gap-2.5 rounded-2xl border-2 border-line p-4">{does === t.id ? <TeamForm t={t} onDone={() => setDoes('')} /> : <>
                    <div className="flex flex-wrap items-start justify-between gap-2"><h3 className="min-w-0 text-xl break-words">{t.name}</h3><Pill area={looks[t.state][0]}>{looks[t.state][1]}</Pill></div><p className="break-words">{levelTitle(t.level)}{t.can.length > 0 && `. ${t.can.map((c) => needs[c]).join(', ')}`}</p>
                    <p className="text-mute break-words">{t.crew.length ? t.crew.join(', ') : 'Nobody drives in it yet'}{t.state !== 'off' && `. ${t.spot === null ? 'Place not shared' : `Place ${waited(t.spot)}`}`}</p>
                    <div className="flex flex-wrap gap-2.5">{t.state === 'off' && <Button className={small} aria-label={`Works now: ${t.name}`} onClick={() => router.post(`/ambulance/teams/${t.id}/on`, {}, { preserveScroll: true })}>Works now</Button>}{t.state === 'free' && <Button quiet className={small} aria-label={`Has finished: ${t.name}`} onClick={() => router.post(`/ambulance/teams/${t.id}/off`, {}, { preserveScroll: true })}>Has finished</Button>}<Button quiet className={small} aria-label={`Change: ${t.name}`} onClick={() => setDoes(t.id)}>Change</Button>{t.state === 'off' && <Button quiet className={small} aria-label={`Take off the list: ${t.name}`} onClick={() => router.post(`/ambulance/teams/${t.id}/gone`, {}, { preserveScroll: true })}>Take off the list</Button>}</div></>}</li>)}</ul></>}</Card>
                <Card area="support" title="People" note="A crew sees only the trips of its own team">{does === 'person' ? <PersonForm teams={p.teams} onDone={() => setDoes('')} /> : <><Button icon={UserPlus} quiet className="mb-4 max-sm:w-full" onClick={() => setDoes('person')}>Invite somebody</Button><ul className="grid gap-2">{p.people.map((x) => <li key={x.id} className="flex min-h-14 flex-wrap items-center gap-3 border-b border-line py-2 last:border-0"><span className="min-w-40 flex-1 break-words"><b>{x.name}</b><span className="block text-mute">{x.role === 'room' ? 'Control room' : x.team ?? 'No team'}{x.state === 'invited' ? ', invited' : x.state === 'old' ? ', the invitation has ended' : ''}</span></span>{x.id !== p.me && <Button quiet className={small} aria-label={`Stop access: ${x.name}`} onClick={() => router.post(`/ambulance/people/${x.id}/stop`, {}, { preserveScroll: true })}>Stop access</Button>}</li>)}</ul></>}</Card>
            </div>
        </RoomShell>
    );
}
