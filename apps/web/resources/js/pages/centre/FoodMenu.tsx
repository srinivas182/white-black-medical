import type { FoodMenu as Menu } from '@bwm/domain/hospital-day';
import { daysInWords } from '@bwm/domain/family-news';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Plus } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken, wrong } from '@/kit/special';
import { chip } from '@/kit/passport';
import { Button, Card, Field } from '@/kit/ui';

const names = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
const flip = <T,>(all: T[], one: T): T[] => (all.includes(one) ? all.filter((x) => x !== one) : [...all, one]);

function Many<K extends string | number>({ label, unit, options, value, onChange, error }: { label: string; unit?: string; options: [K, string][]; value: K[]; onChange: (v: K[]) => void; error?: string }) {
    return <fieldset><legend className="mb-1.5 font-semibold">{label} {unit && <span className="font-normal text-mute">({unit})</span>}</legend><div className="flex flex-wrap gap-2">{options.map(([k, t]) => <button key={k} type="button" aria-pressed={value.includes(k)} className={chip(value.includes(k))} onClick={() => onChange(flip(value, k))}>{t}</button>)}</div>{wrong(error)}</fieldset>;
}

function Meal({ m, onDone }: { m?: Menu['meals'][number]; onDone: () => void }) {
    const form = useForm({ id: m?.id ?? null, name: m?.name ?? '', at: m?.at ?? '', until: m?.until ?? '', before: m?.before ?? false, active: true });
    const send = (active: boolean) => { form.transform((d) => ({ ...d, active })); form.post('/centre/beds/menu/meals', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); };
    return (
        <form noValidate className="grid gap-3.5 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); send(true); }}>
            <Field label="Name of the meal" htmlFor="meal-name" error={form.errors.name}><input id="meal-name" maxLength={80} autoComplete="off" value={form.data.name} onChange={(e) => { form.setData('name', e.target.value); form.clearErrors('name'); }} /></Field>
            <div className="grid gap-3.5 sm:grid-cols-2"><Field label="When does it come?" htmlFor="meal-at" error={form.errors.at}><input id="meal-at" type="time" value={form.data.at} onChange={(e) => { form.setData('at', e.target.value); form.clearErrors(); }} /></Field><Field label="Until when can patients choose?" htmlFor="meal-until" error={form.errors.until}><input id="meal-until" type="time" value={form.data.until} onChange={(e) => { form.setData('until', e.target.value); form.clearErrors(); }} /></Field></div>
            <Chips label="On which day ends the choice?" options={[['same', 'On the same day'], ['before', 'On the day before']]} value={form.data.before ? 'before' : 'same'} onPick={(v) => { form.setData('before', v === 'before'); form.clearErrors(); }} />
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save the meal</Button>{m && <Button quiet disabled={form.processing} onClick={() => send(false)}>Take it away</Button>}</div>
        </form>
    );
}

function Dish({ c, d, onDone }: { c: Menu; d?: Menu['dishes'][number]; onDone: () => void }) {
    const form = useForm<{ id: string | null; name: string; words: string; meals: string[]; kinds: string[]; days: number[]; active: boolean }>({ id: d?.id ?? null, name: d?.name ?? '', words: d?.words ?? '', meals: d?.meals ?? [], kinds: d?.kinds ?? [], days: d?.days ?? [], active: true });
    const send = (active: boolean) => { form.transform((x) => ({ ...x, active })); form.post('/centre/beds/menu/dishes', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); };
    return (
        <form noValidate className="grid gap-3.5 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); send(true); }}>
            <Field label="Name of the dish" htmlFor="dish-name" error={form.errors.name}><input id="dish-name" maxLength={80} autoComplete="off" value={form.data.name} onChange={(e) => { form.setData('name', e.target.value); form.clearErrors('name'); }} /></Field>
            <Field label="What is in it?" unit="everything, also nuts, milk, eggs, fish, wheat. Patients read it" htmlFor="dish-words" error={form.errors.words}><textarea id="dish-words" rows={2} maxLength={300} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            <Many label="At which meals?" options={c.meals.map((m) => [m.id, m.name])} value={form.data.meals} onChange={(v) => { form.setData('meals', v); form.clearErrors('meals'); }} error={form.errors.meals} />
            {c.kinds.length > 0 && <Many label="Right for which kinds of food?" unit="somebody who knows food decides" options={c.kinds.map((k) => [k.id, k.name])} value={form.data.kinds} onChange={(v) => form.setData('kinds', v)} />}
            <Many label="On which days?" unit="none: each day" options={names.map((n, i) => [i + 1, n])} value={form.data.days} onChange={(v) => form.setData('days', [...v].sort())} />
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save the dish</Button>{d && <Button quiet disabled={form.processing} onClick={() => send(false)}>Take it away</Button>}</div>
        </form>
    );
}

function Kind({ k, onDone }: { k?: Menu['kinds'][number]; onDone: () => void }) {
    const form = useForm({ id: k?.id ?? null, name: k?.name ?? '', active: true });
    const send = (active: boolean) => { form.transform((d) => ({ ...d, active })); form.post('/centre/beds/menu/kinds', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); };
    return <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); send(true); }}><Field label="Name of the kind of food" unit="for example: without meat" htmlFor="kind-name" error={form.errors.name}><input id="kind-name" maxLength={80} autoComplete="off" value={form.data.name} onChange={(e) => { form.setData('name', e.target.value); form.clearErrors('name'); }} /></Field><div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save the kind</Button>{k && <Button quiet disabled={form.processing} onClick={() => send(false)}>Take it away</Button>}</div></form>;
}

/** The hospital writes its own meals, dishes and kinds of food. */
export default function FoodMenu({ card: c, ...frame }: CentreFrame & { card: Menu }) {
    const [does, setDoes] = useState('');
    const back = () => setDoes('');
    const change = (id: string, name: string) => <Button quiet className={small} aria-label={`Change ${name}`} onClick={() => setDoes(id)}>Change</Button>;
    const row = 'flex flex-wrap items-center gap-3 border-b border-line pb-2.5 last:border-0 last:pb-0';
    return (
        <CentreShell at="beds" title="Menu" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/beds/kitchen')}>Meals</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{c.dishes.length === 0 ? 'No dishes yet' : `${c.dishes.length} ${c.dishes.length === 1 ? 'dish' : 'dishes'} at ${c.meals.length} ${c.meals.length === 1 ? 'meal' : 'meals'}`}</h2><p className="mt-1 text-lg">Your hospital writes all of it. First the meals, then the kinds of food, then the dishes. Patients read what is in each dish.</p></section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <div className="grid gap-4">
                    <Card area="day" title="Meals" action={does !== 'meal' ? <Button quiet icon={Plus} className={small} onClick={() => setDoes('meal')}>New meal</Button> : undefined}>{does === 'meal' && <div className="mb-3"><Meal onDone={back} /></div>}{c.meals.length === 0 ? <p>For example breakfast, lunch and supper, with your own times.</p> : <ul className="grid gap-2.5">{c.meals.map((m) => <li key={m.id} className={row}>{does === m.id ? <div className="w-full"><Meal m={m} onDone={back} /></div> : <><span className="min-w-40 flex-1"><b className="font-head text-lg break-words">{m.name}</b>, {m.at}<span className="block text-mute">Choice until {m.until}{m.before ? ' on the day before' : ''}</span></span>{change(m.id, m.name)}</>}</li>)}</ul>}</Card>
                    <Card area="support" title="Kinds of food" note="The ward says who gets which kind" action={does !== 'kind' ? <Button quiet icon={Plus} className={small} onClick={() => setDoes('kind')}>New kind</Button> : undefined}>{does === 'kind' && <div className="mb-3"><Kind onDone={back} /></div>}{c.kinds.length === 0 ? <p>None yet. We give no list, because it is a decision about health.</p> : <ul className="grid gap-2.5">{c.kinds.map((k) => <li key={k.id} className={row}>{does === k.id ? <div className="w-full"><Kind k={k} onDone={back} /></div> : <><span className="min-w-32 flex-1 break-words">{k.name}</span>{change(k.id, k.name)}</>}</li>)}</ul>}</Card>
                </div>
                <Card area="money" title="Dishes" action={does !== 'dish' && c.meals.length > 0 ? <Button quiet icon={Plus} className={small} onClick={() => setDoes('dish')}>New dish</Button> : undefined}>{does === 'dish' && <div className="mb-3"><Dish c={c} onDone={back} /></div>}{c.dishes.length === 0 ? <p>{c.meals.length ? 'Write the first dish, and everything that is in it.' : 'First write a meal.'}</p> : <ul className="grid gap-2.5">{c.dishes.map((d) => <li key={d.id} className={row}>{does === d.id ? <div className="w-full"><Dish c={c} d={d} onDone={back} /></div> : <><span className="min-w-40 flex-1"><b className="font-head text-lg break-words">{d.name}</b><span className="block break-words">In it: {d.words}</span><span className="block text-mute break-words">{[d.meals.map((id) => c.meals.find((m) => m.id === id)?.name).filter(Boolean).join(', '), d.days.length ? daysInWords(d.days) : 'Each day', d.kinds.map((id) => c.kinds.find((k) => k.id === id)?.name).filter(Boolean).join(', ')].filter(Boolean).join('. ')}</span></span>{change(d.id, d.name)}</>}</li>)}</ul>}</Card>
            </div>
        </CentreShell>
    );
}
