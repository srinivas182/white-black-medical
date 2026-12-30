import { careNeeds, careWords, mostPromises, promiseWho, waitWords, type CareFile, type CarePromise } from '@bwm/domain/hospital-care';
import { departments, startStates } from '@bwm/domain/start-days';
import { ago } from '@bwm/domain/watch';
import { router, useForm } from '@inertiajs/react';
import { BedDouble, Check, MessageCircleQuestion, Moon, PhoneCall, Plus, ScrollText, X } from 'lucide-react';
import { useState } from 'react';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { day } from '@/kit/money';
import { Chips, small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

const at = (t: string): string => `${day(t.slice(0, 10))}, ${t.slice(11)}`;

function Care({ f }: { f: CareFile }) {
    const [ask, setAsk] = useState(false);
    const form = useForm({ who: f.careId ?? '' });
    const over = () => router.post(`/hq/hospitals/${f.row.id}/care`, { who: null }, { preserveScroll: true, onFinish: () => setAsk(false) });
    return (
        <Card title="Who of us cares for it" note="One person, so that nobody thinks another one calls">
            <form noValidate className="flex flex-wrap items-end gap-3" onSubmit={(e) => { e.preventDefault(); if (form.data.who === '') { form.setError('who', 'Choose a person.'); return; } form.post(`/hq/hospitals/${f.row.id}/care`, { preserveScroll: true }); }}>
                <div className="min-w-0 flex-1 basis-48"><Field label="Person" htmlFor="c-who" error={form.errors.who}><select id="c-who" value={form.data.who} onChange={(e) => { form.setData('who', e.target.value); form.clearErrors(); }}><option value="">Choose</option>{f.people.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select></Field></div>
                <Button type="submit" quiet disabled={form.processing || form.data.who === (f.careId ?? '')}>Save</Button>
            </form>
            {f.careId !== null && (ask
                ? <div role="group" aria-label="Are the first weeks over?" className="mt-3 rounded-2xl bg-k-tint p-3.5"><p>It goes off the list. Questions still come to Help, and everything stays readable.</p><div className="mt-2.5 flex flex-wrap gap-2.5"><Button quiet onClick={() => setAsk(false)}>Back</Button><Button onClick={over}>Yes, they are over</Button></div></div>
                : <Button quiet className={`${small} mt-3`} onClick={() => setAsk(true)}>The first weeks are over</Button>)}
        </Card>
    );
}

function Talk({ f, onDone }: { f: CareFile; onDone: () => void }) {
    const form = useForm<{ words: string; next: string; promises: { words: string; who: CarePromise['who']; due: string }[]; key: string }>({ words: '', next: '', promises: [], key: crypto.randomUUID() });
    const errors = form.errors as Record<string, string | undefined>;
    const set = (i: number, part: Partial<{ words: string; who: CarePromise['who']; due: string }>) => { form.setData('promises', form.data.promises.map((p, n) => (n === i ? { ...p, ...part } : p))); form.clearErrors(); };
    return (
        <Card title="Write a talk down" note="Without a patient, and without a name of the staff" className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/hq/hospitals/${f.row.id}/talks`, { preserveScroll: true, onSuccess: (page) => { if (taken(page)) onDone(); } }); }}>
                <Field label="What did you talk about?" htmlFor="w-words" error={errors.words}><textarea id="w-words" rows={3} maxLength={careWords} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
                {form.data.promises.map((p, i) => (
                    <fieldset key={i} className="grid gap-3 rounded-2xl bg-k-tint p-3.5"><legend className="sr-only">Agreed {i + 1}</legend>
                        <Field label={`Agreed ${i + 1}`} htmlFor={`w-p${i}`} error={errors[`promises.${i}.words`]}><input id={`w-p${i}`} maxLength={200} value={p.words} onChange={(e) => set(i, { words: e.target.value })} /></Field>
                        <div className="grid gap-3 sm:grid-cols-2"><Chips label="Who does it" options={Object.entries(promiseWho) as [CarePromise['who'], string][]} value={p.who} onPick={(who) => set(i, { who })} /><Field label="Until" htmlFor={`w-d${i}`} error={errors[`promises.${i}.due`]}><input id={`w-d${i}`} type="date" min={f.today} value={p.due} onChange={(e) => set(i, { due: e.target.value })} /></Field></div>
                        <Button quiet icon={X} className={`${small} justify-self-start`} aria-label={`Take out agreed ${i + 1}`} onClick={() => form.setData('promises', form.data.promises.filter((_, n) => n !== i))}>Take out</Button>
                    </fieldset>
                ))}
                {form.data.promises.length < mostPromises && <Button quiet icon={Plus} className="justify-self-start" onClick={() => form.setData('promises', [...form.data.promises, { words: '', who: 'we', due: '' }])}>Something was agreed</Button>}
                <Field label="Next talk (you can leave it empty)" htmlFor="w-next" error={errors.next}><input id="w-next" type="date" min={f.today} value={form.data.next} onChange={(e) => { form.setData('next', e.target.value); form.clearErrors('next'); }} /></Field>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="flex-1 sm:flex-none" disabled={form.processing}>Write it down</Button></div>
            </form>
        </Card>
    );
}

function Agreed({ p, today }: { p: CarePromise; today: string }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ words: '' });
    const late = p.done === null && p.due < today;
    return (
        <li className={`rounded-2xl border-[1.5px] p-3.5 ${late ? 'border-warn bg-[#fffaf0]' : 'border-line'}`}>
            <div className="flex flex-wrap items-start gap-2"><b className="min-w-0 flex-1 break-words">{p.words}</b>{p.done ? <Pill area="money" icon={Check}>Done</Pill> : <Pill area={late ? 'day' : 'setup'}>{late ? 'Late' : 'Open'}</Pill>}</div>
            <p className="text-mute">{promiseWho[p.who]}, until {day(p.due)}</p>
            {p.done && <p>{p.done.by}, {at(p.done.at)}{p.done.words && `: ${p.done.words}`}</p>}
            {p.done === null && (open
                ? <form noValidate className="mt-2.5 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/hq/hospitals/promises/${p.id}`, { preserveScroll: true }); }}><Field label="What was done? (you can leave it empty)" htmlFor={`p-${p.id}`} error={form.errors.words}><input id={`p-${p.id}`} maxLength={200} value={form.data.words} onChange={(e) => form.setData('words', e.target.value)} /></Field><div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setOpen(false)}>Back</Button><Button type="submit" disabled={form.processing}>It is done</Button></div></form>
                : <Button quiet icon={Check} className={`${small} mt-2.5`} aria-label={`Done: ${p.words}`} onClick={() => setOpen(true)}>Done</Button>)}
        </li>
    );
}

export default function HospitalFile({ file: f, ...frame }: HqFrame & { file: CareFile }) {
    const [talk, setTalk] = useState(false);
    const [all, setAll] = useState(false);
    const r = f.row;
    const needs = careNeeds(r, f.today);
    const series = [{ name: 'Questions', values: f.asked }, { name: 'Calls for help', values: f.called }];
    const talks = all ? f.talks : f.talks.slice(0, 4);
    return (
        <HqShell at="care" title={r.name} frame={frame}>
            <Button quiet className={`${small} mb-3`} onClick={() => router.visit('/hq/hospitals')}>All hospitals</Button>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{needs[0] ?? 'Nothing waits for us'}</h2><p className="mt-1 text-lg">{needs.length > 1 ? `${needs.slice(1).join('. ')}.` : r.next && r.next >= f.today ? `Next talk ${day(r.next)}` : 'Agree on a day for the next talk.'}</p></div>
                {!talk && <Button icon={PhoneCall} className="min-h-14 max-sm:w-full" onClick={() => setTalk(true)}>Write a talk down</Button>}
            </section>
            {talk && <Talk f={f} onDone={() => setTalk(false)} />}
            <Tiles tiles={[
                { area: 'money', icon: BedDouble, value: r.wards ? `${r.wards.live} of ${r.wards.of}` : 'Not counted', label: 'Wards live', note: r.wards?.next ? `Next on ${day(r.wards.next)}` : undefined }, { area: 'support', icon: MessageCircleQuestion, value: String(r.open), label: 'Questions wait', note: r.open ? waitWords(r).replace(/^\d+, /, 'The oldest ') : undefined },
                { area: 'store', icon: Moon, value: String(r.calls), label: 'Calls for help', note: 'Last 28 days' }, { area: 'day', icon: ScrollText, value: String(r.ours), label: 'We still owe', note: `${r.theirs} the hospital does` },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                <div className="grid min-w-0 gap-4">
                    <Card title="What was agreed" note="Open ones first, the oldest day on top">{f.promises.length ? <ul className="grid gap-3">{f.promises.map((p) => <Agreed key={p.id} p={p} today={f.today} />)}</ul> : <p>Nothing yet. It comes from a talk.</p>}</Card>
                    <ChartCard title="Questions and calls" note="Of this hospital, each week. Many questions at the start are good" first="Week from" labels={f.weeks} series={series}>{series.some((x) => x.values.some((n) => n > 0)) ? <ColumnChart label="Questions and calls" labels={f.weeks} series={series} /> : <p>No question and no call in these weeks. Quiet is not always fine: ask them.</p>}</ChartCard>
                    <Card title="Talks" note="Written by us">{talks.length ? <ul className="grid gap-3">{talks.map((t) => <li key={t.id} className="rounded-2xl border-[1.5px] border-line p-3.5"><p className="break-words">{t.words}</p><p className="text-mute">{t.by}, {at(t.at)}{t.next && `. Next talk ${day(t.next)}`}</p></li>)}</ul> : <p>Nobody has written a talk down.</p>}{!all && f.talks.length > 4 && <Button quiet className="mt-3 w-full" onClick={() => setAll(true)}>Show {f.talks.length - 4} more</Button>}</Card>
                </div>
                <div className="grid min-w-0 gap-4">
                    <Care key={f.careId ?? ''} f={f} />
                    <Card title="Questions that wait">{f.open.length ? <ul className="grid gap-2.5">{f.open.map((q) => <li key={q.id} className="flex flex-wrap items-center justify-between gap-2 rounded-2xl border-[1.5px] border-line p-3"><span className="min-w-0"><b>{q.topic}</b>{q.urgent && <Pill area="store">Urgent</Pill>}<span className="block text-mute">Number {q.number}</span></span><Button quiet className={small} aria-label={`Open question ${q.number}`} onClick={() => router.visit(`/hq/help/${q.id}`)}>Open</Button></li>)}</ul> : <p>None.</p>}</Card>
                    <Card title="Calls for help" note="The hospital tapped Help now">{f.calls.length ? <ul className="grid gap-2">{f.calls.map((c) => <li key={c.id} className="flex flex-wrap justify-between gap-2"><span>{at(c.at)}</span><b>{c.taken === null ? 'Nobody has it yet' : c.taken < 1 ? 'Taken at once' : `Taken after ${ago(c.taken)}`}{!c.over && ', not over'}</b></li>)}</ul> : <p>None in the last weeks.</p>}</Card>
                    {f.starts.length > 0 && <Card title="Theatre and emergency" note="How far they are. We see no words of the hospital"><ul className="grid gap-2.5">{f.starts.map((s) => <li key={s.key} className="flex flex-wrap items-center justify-between gap-2"><span><b>{departments[s.key].title}</b>{s.goes && <span className="block text-mute">{day(s.goes)}</span>}{s.open > 0 && <span className="block text-mute">{s.open} {s.open === 1 ? 'point' : 'points'} open{s.serious > 0 && `, ${s.serious} serious`}</span>}</span><Pill area={s.serious ? 'store' : startStates[s.state].area}>{startStates[s.state].words}</Pill></li>)}</ul></Card>}
                    <Card title="New functions here" note="Still being given out. This hospital is among the first">{f.young.length ? <ul className="grid list-disc gap-1.5 pl-5">{f.young.map((y) => <li key={y}>{y}</li>)}</ul> : <p>None. Everything here runs everywhere.</p>}</Card>
                </div>
            </div>
        </HqShell>
    );
}
