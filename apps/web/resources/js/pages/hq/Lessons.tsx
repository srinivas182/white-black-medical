import { choiceSays, isOurs, topicSays, valueWords, type HqSet, type LessonsDesk } from '@bwm/domain/lessons';
import { kinds } from '@bwm/domain/library';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, Lightbulb, PackageOpen, Plus, Printer, Repeat, SlidersHorizontal } from 'lucide-react';
import { useState } from 'react';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import { chip } from '@/kit/passport';
import { small, taken, WordsForm, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

function NewSet({ p, packages, onDone }: { p: LessonsDesk; packages: Record<string, string>; onDone: () => void }) {
    const form = useForm({ title: '', about: '', country: p.country, packages: [] as string[], items: [] as string[] });
    const e = form.errors as Record<string, string | undefined>;
    const flip = (key: 'packages' | 'items', v: string) => { const was = form.data[key]; form.setData(key, was.includes(v) ? was.filter((x) => x !== v) : [...was, v]); form.clearErrors(key); };
    return (
        <Card area="store" title="New starter set" note="Only things that are on the shelf" className="mt-4"><form noValidate className="grid gap-4" onSubmit={(x) => { x.preventDefault(); form.post('/hq/lessons', { preserveScroll: 'errors', onSuccess: (r) => { if (taken(r)) onDone(); } }); }}>
            <Field label="Name of the set" htmlFor="s-title" error={e.title}><input id="s-title" maxLength={80} autoComplete="off" value={form.data.title} onChange={(x) => { form.setData('title', x.target.value); form.clearErrors('title'); }} /></Field>
            <Field label="For whom is it, and what is in it?" htmlFor="s-about" error={e.about}><textarea id="s-about" rows={2} maxLength={400} value={form.data.about} onChange={(x) => { form.setData('about', x.target.value); form.clearErrors('about'); }} /></Field>
            <div role="group" aria-label="For which centres"><p className="mb-1.5 font-semibold">For which centres?</p><div className="flex flex-wrap gap-2">{Object.entries(packages).map(([k, t]) => <button key={k} type="button" aria-pressed={form.data.packages.includes(k)} className={chip(form.data.packages.includes(k))} onClick={() => flip('packages', k)}>{t}</button>)}</div>{wrong(e.packages)}</div>
            <fieldset><legend className="mb-1.5 font-semibold">What is in it? {form.data.items.length} of at most {p.most}</legend><ul className="grid gap-2 sm:grid-cols-2">{p.items.map((i) => <li key={i.id}><label className="flex min-h-12 items-center gap-3 rounded-2xl border-[1.5px] border-line p-3"><input type="checkbox" checked={form.data.items.includes(i.id)} onChange={() => flip('items', i.id)} className="!size-6 !min-h-0 shrink-0" /><span className="min-w-0"><b className="break-words">{i.title}</b><span className="block text-mute">{kinds[i.kind].one}</span></span></label></li>)}</ul>{!p.items.length && <p>The shelf is empty. Centres have to lend something first.</p>}{wrong(e.items)}</fieldset>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Write the set</Button></div></form></Card>
    );
}

function OneSet({ s, packages }: { s: HqSet; packages: Record<string, string> }) {
    const [off, setOff] = useState(false);
    const gone = s.items.filter((i) => !i.there).length;
    return (
        <li data-testid="set" className="grid content-start gap-2 rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-center gap-2"><b className="min-w-0 flex-1 basis-40 font-head text-lg break-words">{s.title}</b><Pill area={s.state === 'out' ? 'money' : s.state === 'asks' ? 'day' : 'setup'}>{s.state === 'out' ? 'Centres see it' : s.state === 'asks' ? 'Waits for a second person' : 'Not offered'}</Pill></div>
            <p className="break-words">{s.about}</p><p className="text-mute">For {s.packages.map((k) => packages[k] ?? k).join(', ')}. By {s.by}, {day(s.on)}{s.yes && `, agreed by ${s.yes}`}</p>
            <ol className="grid list-decimal gap-1 pl-6">{s.items.map((i, n) => <li key={n} className="break-words">{i.title}{!i.there && <span className="text-mute"> (not on the shelf any more, so it is left out)</span>}</li>)}</ol>
            {s.state === 'out' && <p><b className="num">{s.taken}</b> {s.taken === 1 ? 'centre has' : 'centres have'} taken it{gone > 0 && `. ${gone} of ${s.items.length} things are gone: time for a new set`}</p>}{s.why && <p className="break-words">{s.why}</p>}
            {off ? <WordsForm path={`/hq/lessons/${s.id}/off`} label="Why?" button="Do not offer it" onDone={() => setOff(false)} /> : s.state !== 'off' && <div className="flex flex-wrap gap-2 print:hidden">{s.state === 'asks' && (s.mine ? <p className="basis-full">You have made it. Another person has to agree.</p> : <Button icon={Check} className={small} aria-label={`Agree: ${s.title}`} onClick={() => router.post(`/hq/lessons/${s.id}/agree`, {}, { preserveScroll: true })}>I have read all of it. Agree</Button>)}<Button quiet className={small} aria-label={`Do not offer: ${s.title}`} onClick={() => setOff(true)}>Do not offer it</Button></div>}</li>
    );
}

export default function Lessons({ page: p, packages, ...frame }: HqFrame & { page: LessonsDesk; packages: Record<string, string> }) {
    const [add, setAdd] = useState(false);
    const [pack, setPack] = useState(p.choices[0]?.package ?? '');
    const out = p.topics.reduce((n, t) => n + t.out, 0);
    const counted = p.topics.reduce((n, t) => n + t.counted, 0);
    const series = [{ name: 'Lessons told', values: p.months.told }, { name: 'Tries begun', values: p.months.tried }];
    const told = p.topics.filter((t) => t.out + t.waits > 0);
    const none = p.topics.filter((t) => t.out + t.waits === 0);
    const waits = p.sets.filter((s) => s.state === 'asks').length;
    return (
        <HqShell at="library" title="Lessons and starter sets" frame={frame}>
            <div className="mb-3 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/hq/library')}>Library</Button><Button quiet icon={Printer} onClick={() => window.print()}>Print or save as PDF</Button>{p.countries.length > 1 && <label className="flex items-center gap-2"><span className="font-semibold">Country</span><select value={p.country} onChange={(e) => router.visit(`/hq/lessons?country=${e.target.value}`)}>{p.countries.map((c) => <option key={c.code} value={c.code}>{c.title}</option>)}</select></label>}</div>
            <section className="hero flex flex-wrap items-center justify-between gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-0 flex-1 basis-72"><h2 className="text-3xl">{out ? `Centres have told ${out} ${out === 1 ? 'lesson' : 'lessons'}` : 'Nobody has told a lesson yet'}</h2><p className="mt-1 max-w-[62ch] text-lg">{day(p.today)}. Topics and settings, never centres. What centres say proves nothing about care.</p></div>{!add && <Button icon={Plus} className="print:hidden max-sm:w-full" onClick={() => setAdd(true)}>New starter set</Button>}</section>
            {add && <NewSet p={p} packages={packages} onDone={() => setAdd(false)} />}
            <Tiles tiles={[{ area: 'support', icon: Lightbulb, value: String(out), label: 'Lessons on the shelf', note: `${counted} with numbers` }, { area: 'centres', icon: Repeat, value: String(p.months.tried.reduce((a, b) => a + b, 0)), label: 'Tries begun', note: 'in 6 months' }, { area: 'store', icon: PackageOpen, value: String(p.sets.filter((s) => s.state === 'out').length), label: 'Starter sets', note: waits ? `${waits} wait for a second person` : undefined }, { area: 'money', icon: Check, value: String(p.sets.reduce((n, s) => n + s.taken, 0)), label: 'Sets taken' }]} />
            <Card area="store" title="Starter sets" className="mt-4">{p.sets.length ? <ul className="grid items-start gap-3 lg:grid-cols-2">{p.sets.map((s) => <OneSet key={`${s.id}${s.state}`} s={s} packages={packages} />)}</ul> : <p>None yet. A set needs at least two things from the shelf.</p>}</Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="support" title="By topic" note={`Answers show from ${p.least} centres on`}><List rows={told} id={(t) => t.key} caption="Lessons by topic" empty="Nothing yet." columns={[
                    { title: 'Topic', cell: (t) => <b className="break-words">{t.title}</b> }, { title: 'Lessons', right: true, cell: (t) => <span className="num">{t.out}{t.waits > 0 && <span className="block text-mute">{t.waits} to read</span>}</span> }, { title: 'What centres say', cell: (t) => topicSays(t, p.least) },
                ]} />{none.length > 0 && <p className="mt-3 text-mute">No lesson yet: {none.map((t) => t.title).join(', ')}.</p>}</Card>
                <ChartCard title="By month" note="Last 6 months" first="Month" labels={p.months.labels} series={series}><ColumnChart side labels={p.months.labels} series={series} label={`${p.months.told.reduce((a, b) => a + b, 0)} lessons were told in 6 months, ${p.months.tried.reduce((a, b) => a + b, 0)} tries were begun.`} /></ChartCard>
            </div>
            <Card area="centres" title="How centres set the program" note={p.counted ? `Counted ${day(p.counted)}. Never fewer than ${p.least} centres together` : 'Not counted yet'} className="mt-4">
                {p.choices.length ? <><div role="group" aria-label="Which package" className="mb-3 flex flex-wrap gap-2 print:hidden">{p.choices.map((c) => <button key={c.package} type="button" aria-pressed={pack === c.package} className={chip(pack === c.package)} onClick={() => setPack(c.package)}>{packages[c.package] ?? c.package}</button>)}</div>
                    <List rows={p.choices.find((c) => c.package === pack)?.rows ?? []} id={(c) => c.key} caption="Settings" empty="Nothing yet." columns={[
                        { title: 'Setting', cell: (c) => <b className="break-words">{c.title}</b> }, { title: 'Chosen', cell: (c) => <span>{choiceSays(c)}{isOurs(c) && <span className="block text-mute">As we set it at the start</span>}</span> }, { title: 'Centres', cell: (c) => <span className="text-mute">{c.values.map((v) => `${valueWords(c, v.value)}: ${v.centres}`).join(', ')}{c.rest && ', and a few others'}</span> },
                    ]} /></> : <p className="flex items-start gap-3"><SlidersHorizontal aria-hidden className="shrink-0" />Too few centres. It begins with five that have the same package and the same setting.</p>}</Card>
        </HqShell>
    );
}
