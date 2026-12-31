import { choiceSays, differs, firstTicks, isOurs, valueWords, type Choice, type OfferedSet, type Shelf } from '@bwm/domain/lessons';
import { kinds } from '@bwm/domain/library';
import { router, useForm } from '@inertiajs/react';
import { Copy, PackageOpen, Send, SlidersHorizontal } from 'lucide-react';
import { useState } from 'react';
import { BarList } from './charts';
import { kindIcons } from './library';
import { Chips, small, taken, wrong } from './special';
import { Button, Card, Field, IconBox, Pill } from './ui';

/** What went wrong, what we changed, and what was different after. Nothing else goes out. */
export function TellLesson({ m, onDone }: { m: Shelf; onDone: () => void }) {
    const form = useForm({ title: '', topic: '', about: '', did: '', after: '', known: '', weeks: '', ours: false as boolean, nobody: false as boolean });
    const e = form.errors as Record<string, string | undefined>;
    const set = (key: string, v: string | boolean) => { form.setData(key as 'title', v as string); form.clearErrors(key as 'title'); };
    const box = (key: 'about' | 'did' | 'after', label: string, most: number) => <Field label={label} htmlFor={`t-${key}`} error={e[key]}><textarea id={`t-${key}`} rows={3} maxLength={most} value={form.data[key]} onChange={(x) => set(key, x.target.value)} /></Field>;
    const tick = (key: 'ours' | 'nobody', words: string) => <div><label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data[key]} onChange={(x) => set(key, x.target.checked)} className="!size-6 !min-h-0 shrink-0" />{words}</label>{wrong(e[key])}</div>;
    return (
        <Card area="support" title="Tell a lesson" note="Also when it did not work. That helps others too" className="mt-4"><form noValidate className="grid gap-4" onSubmit={(x) => { x.preventDefault(); form.post('/centre/library/lesson', { preserveScroll: 'errors', onSuccess: (r) => { if (taken(r)) onDone(); } }); }}>
            <Chips label="What is it about?" options={Object.entries(m.topics).map(([k, t]): [string, string] => [k, t.title])} value={form.data.topic} onPick={(v) => set('topic', v)} error={e.topic} />
            {m.topics[form.data.topic]?.care && <p className="rounded-2xl bg-[#fff1cf] p-3.5">This is about care. A registered doctor reads it before others see it.</p>}
            <Field label="Name for others" htmlFor="t-title" error={e.title}><input id="t-title" maxLength={80} autoComplete="off" value={form.data.title} onChange={(x) => set('title', x.target.value)} /></Field>
            {box('about', 'What went wrong before?', 400)}{box('did', 'What did you change?', 600)}{box('after', 'What was different after?', 400)}
            <div className="grid items-start gap-4 sm:grid-cols-2"><Chips label="How do you know?" options={Object.entries(m.known)} value={form.data.known} onPick={(v) => set('known', v)} error={e.known} />
                <Field label="For how long have you tried it?" htmlFor="t-weeks" error={e.weeks}><select id="t-weeks" value={form.data.weeks} onChange={(x) => set('weeks', x.target.value)}><option value="">Choose</option>{m.weeks.map((w) => <option key={w} value={w}>{w} weeks</option>)}</select></Field></div>
            {tick('nobody', 'No patient, no colleague, no phone number and no price stands in it')}{tick('ours', 'We did this ourselves, and these are our own words')}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Send} disabled={form.processing}>Send it to the library</Button></div>
            <p className="text-mute">Our team knows that it comes from you, so we can ask. Other centres never do.</p></form></Card>
    );
}

/** All things of a set with one tap. Each one is a copy and not in use. */
export function StarterCard({ s }: { s: OfferedSet }) {
    const [on, setOn] = useState<string[]>(firstTicks(s));
    const [busy, setBusy] = useState(false);
    return (
        <Card area="store" title={`Starter set: ${s.title}`} note={s.about} className="mt-4"><div data-testid="set">
            <ul className="grid gap-2 sm:grid-cols-2">{s.items.map((i) => <li key={i.id}><label className="flex min-h-14 items-center gap-3 rounded-2xl border-[1.5px] border-line p-3"><input type="checkbox" disabled={!i.may} checked={on.includes(i.id)} onChange={(x) => setOn(x.target.checked ? [...on, i.id] : on.filter((o) => o !== i.id))} className="!size-6 !min-h-0 shrink-0" /><IconBox icon={kindIcons[i.kind]} area={kinds[i.kind].area} /><span className="min-w-0"><b className="break-words">{i.title}</b><span className="block text-mute">{!i.may ? 'Not for your role' : i.have ? 'You have a copy' : kinds[i.kind].one}</span></span></label></li>)}</ul>
            <div className="mt-3 flex flex-wrap items-center gap-3"><Button icon={on.length ? Copy : PackageOpen} disabled={!on.length || busy} onClick={() => router.post(`/centre/library/sets/${s.id}`, { items: on }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: () => setOn([]) })}>{on.length ? `Take ${on.length} ${on.length === 1 ? 'copy' : 'copies'}` : 'Nothing ticked'}</Button><p className="text-mute">Nothing is in use before you switch it on.</p></div></div></Card>
    );
}

/** One setting: what others chose, and what stands here. */
export function ChoiceCard({ c }: { c: Choice }) {
    const mine = (v: number) => [v === c.own && 'like you', v === c.first && 'as we set it'].filter(Boolean).join(', ') || undefined;
    return (
        <li data-testid="choice" className="grid content-start gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-start justify-between gap-2"><h3 className="min-w-0 flex-1 basis-44 text-lg break-words">{c.title}</h3>{differs(c) && <Pill area="day">You do it differently</Pill>}</div>
            <p><b>{choiceSays(c)}</b></p>
            {c.values.length > 0 && <BarList rows={c.values.map((v) => ({ name: valueWords(c, v.value), value: v.centres, note: mine(v.value) }))} format={(n) => `${n} centres`} />}
            {c.rest && <p className="text-mute">Others chose something else. They are too few to show.</p>}
            {isOurs(c) && <p className="text-mute">The program begins like this. Many may never have changed it.</p>}
            <Button quiet icon={SlidersHorizontal} className={`${small} justify-self-start`} aria-label={`Look at the setting: ${c.title}`} onClick={() => router.visit(c.path)}>Look at your setting</Button></li>
    );
}
