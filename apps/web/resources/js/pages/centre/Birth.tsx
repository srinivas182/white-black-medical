import { newKey } from '@bwm/domain/bill';
import { birthPlaces, birthSources, birthWays, checkLists, helpLines, isNow, lossWords, moments, signWords, type BabyFile, type BirthFile, type CheckItem, type Moment } from '@bwm/domain/people-care';
import { router, useForm } from '@inertiajs/react';
import { Baby, CalendarCheck, CalendarHeart, Check, FileText, HeartHandshake, Phone, Scale, Siren, Stethoscope } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, History, PatientHero, small, taken, WordsForm, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

const answers: [CheckItem, string][] = [['fine', 'Fine'], ['not', 'Not fine'], ['skip', 'Not looked at']];
const chip = (on: boolean) => `min-h-11 rounded-xl border-2 px-3 font-semibold ${on ? 'border-k bg-k text-white' : 'border-line'}`;

function Look({ f, today, first, onDone }: { f: BirthFile; today: string; first: { who: string; moment: Moment }; onDone: () => void }) {
    const living = f.babies.filter((b) => b.here);
    const form = useForm({ key: newKey(), who: first.who, moment: first.moment as string, day: today, items: {} as Record<string, CheckItem>, signs: [] as string[], words: '' });
    const errors = form.errors as Record<string, string>;
    const kind = form.data.who === 'mother' ? 'mother' as const : 'baby' as const;
    const list = checkLists[kind];
    const tick = (s: string) => form.setData('signs', form.data.signs.includes(s) ? form.data.signs.filter((x) => x !== s) : [...form.data.signs, s]);
    const signs = (title: string, rows: Record<string, string>, tone: string) => <fieldset className={`rounded-2xl p-3.5 ${tone}`}><legend className="float-left mb-2 w-full font-semibold">{title}</legend><div className="clear-both grid gap-1">{Object.entries(rows).map(([k, t]) => <label key={k} className="flex min-h-11 items-center gap-3"><input type="checkbox" className="size-6 shrink-0" checked={form.data.signs.includes(k)} onChange={() => tick(k)} />{t}</label>)}</div></fieldset>;
    return (
        <Card title="Look at mother or baby" note="You judge. The page only writes it down">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/births/${f.id}/checks`, { onSuccess: (p) => { if ((p.props.message as { kind?: string } | null)?.kind) onDone(); } }); }}>
                <Chips label="Who?" options={[['mother', f.mother.name], ...living.map((b): [string, string] => [b.id, b.name])]} value={form.data.who} onPick={(k) => { form.setData((d) => ({ ...d, who: k, items: {}, signs: [] })); form.clearErrors(); }} />
                <Chips label="Which look?" options={moments.map((m) => [m.key, m.title])} value={form.data.moment as Moment} onPick={(k) => form.setData('moment', k)} error={errors.moment} />
                <fieldset className="grid gap-3"><legend className="mb-1.5 font-semibold">What did you see?</legend>
                    {Object.entries(list.items).map(([k, t]) => <div key={k} role="group" aria-label={t} className="grid items-center gap-2 border-b border-line pb-3 sm:grid-cols-[1fr_auto]"><span>{t}</span><span className="flex flex-wrap gap-2">{answers.map(([a, w]) => <button key={a} type="button" aria-label={`${t}: ${w}`} aria-pressed={form.data.items[k] === a} className={chip(form.data.items[k] === a)} onClick={() => { form.setData('items', { ...form.data.items, [k]: a }); form.clearErrors(); }}>{w}</button>)}</span></div>)}
                    {wrong(errors.items)}
                </fieldset>
                {signs('Hospital at once, if you see one of these', list.now, 'bg-[#fde7ea]')}
                {signs('To a doctor today', list.soon, 'bg-[#fff1cf]')}
                <Field label="In your words" htmlFor="words" error={errors.words}><textarea id="words" rows={3} maxLength={2000} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field>
                <Field label="Day" htmlFor="day" error={errors.day}><input id="day" type="date" max={today} value={form.data.day} onChange={(e) => form.setData('day', e.target.value)} /></Field>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} className="flex-1" disabled={form.processing}>Write it down</Button></div>
                <p className="text-mute">Draft, in shorter words than the paper. A midwife or doctor has to compare it.</p>
                <a href={birthSources[0]!.link} target="_blank" rel="noopener noreferrer" className="inline-flex min-h-11 items-center text-mute underline">The paper: {birthSources[0]!.title}</a>
            </form>
        </Card>
    );
}

function Died({ f, b, today, onDone }: { f: BirthFile; b: BabyFile; today: string; onDone: () => void }) {
    const form = useForm({ baby: b.id, day: today, sure: false });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/births/${f.id}/died`, { onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label={`Which day did ${b.name} die?`} htmlFor="died-day" error={form.errors.day}><input id="died-day" type="date" min={f.day} max={today} value={form.data.day} onChange={(e) => form.setData('day', e.target.value)} /></Field>
            <div><label className="flex min-h-11 items-center gap-3"><input type="checkbox" className="size-6 shrink-0" checked={form.data.sure} onChange={(e) => { form.setData('sure', e.target.checked); form.clearErrors(); }} /><span>I looked at the name: {b.name}. All messages and lists for this baby stop</span></label>{wrong(form.errors.sure)}</div>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="flex-1" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

export default function Birth({ file: f, today, emergency, ...frame }: CentreFrame & { file: BirthFile; today: string; emergency: { title: string; number: string }[] }) {
    const [look, setLook] = useState<{ who: string; moment: Moment } | null>(null);
    const [open, setOpen] = useState<string | null>(null);
    const gone = f.babies.filter((b) => !b.here);
    const living = f.babies.filter((b) => b.here);
    const due = f.due.filter((d) => d.state === 'due');
    const late = f.due.filter((d) => d.state === 'missed');
    const done = f.due.filter((d) => d.state === 'done');
    const go = (d: { who: string; moment: Moment }) => { setLook({ who: d.who, moment: d.moment }); window.scrollTo({ top: 0 }); };
    const kindOf = (who: string) => (who === 'mother' ? 'mother' as const : 'baby' as const);
    const nameOf = (who: string) => (who === 'mother' ? f.mother.name : f.babies.find((b) => b.id === who)?.name ?? '');
    return (
        <CentreShell at="births" title="Mother and baby" frame={frame}>
            <PatientHero p={f.mother} text={gone.length ? `${gone.map((b) => b.name).join(' and ')} has died. She needs time and a person now.` : `${living.map((b) => b.name).join(' and ')}, born on ${day(f.day)} at ${f.time}.`} />
            {f.alert && (
                <section role="alert" className="mt-4 rounded-3xl bg-[#fde7ea] p-5">
                    <h2 className="flex items-center gap-2.5 text-2xl"><Siren aria-hidden />{f.alert.now ? `${f.alert.name}: hospital now` : `${f.alert.name}: a doctor has to look today`}</h2>
                    <p className="mt-1">{f.alert.signs.join('. ')}. Seen on {day(f.alert.day)}.</p>
                    <div className="mt-3 flex flex-wrap gap-2.5">{f.alert.now && emergency.map((n) => <a key={n.number} href={`tel:${n.number}`} className="inline-flex min-h-12 items-center gap-2 rounded-2xl bg-white px-4 font-bold underline"><Phone size={20} aria-hidden />{n.title} {n.number}</a>)}{f.may && open !== 'alert' && <Button icon={Check} onClick={() => setOpen('alert')}>Something is done</Button>}</div>
                    {open === 'alert' && <WordsForm path={`/centre/births/${f.id}/answered`} name="words" label="What was done, and who has mother or baby now?" button="Take it off the list" onDone={() => setOpen(null)} />}
                </section>
            )}
            {gone.length > 0 ? (
                <Card title="What can help the parents" note="Ask first. Every no is fine" className="mt-4">
                    <ul className="grid list-disc gap-2 pl-5">{lossWords.map((w) => <li key={w}>{w}</li>)}</ul>
                    <p className="mt-3">Somebody to talk to: {helpLines.slice(1, 2).map((l) => <a key={l.number} href={`tel:${l.number.replace(/\s/g, '')}`} className="inline-flex min-h-11 items-center font-semibold underline">{l.title}, {l.number}</a>)}</p>
                    <p className="mt-2 text-mute">Draft, in our words. A midwife has to read it. A pregnancy programme that is still open: end it, so no message about the baby goes out. Look at booked visits too.</p>
                    <a href={birthSources[1]!.link} target="_blank" rel="noopener noreferrer" className="inline-flex min-h-11 items-center text-mute underline">Read for it: {birthSources[1]!.title}</a>
                    <div className="mt-3"><Button quiet icon={CalendarHeart} className="max-sm:w-full" onClick={() => router.visit(f.programmes ? `/centre/programmes/new/${f.mother.id}` : `/centre/patients/${f.mother.id}`)}>{f.programmes ? 'Look at her programmes' : 'Look at her visits'}</Button></div>
                </Card>
            ) : (
                <Tiles tiles={[
                    { area: due.length ? 'day' : 'money', icon: Stethoscope, value: String(due.length), label: 'To look at now', note: due[0] && `${due[0].title}, until ${day(due[0].until)}` }, { area: 'centres', icon: CalendarCheck, value: `${done.length} of ${f.due.length}`, label: 'Looks done' },
                    { area: 'support', icon: Scale, value: living[0]?.weight ? `${living[0].weight.toLocaleString('en-ZA').replace(/\u00a0|,/g, ' ')} g` : 'None', label: living.length > 1 ? `Weight of ${living[0]!.name}` : 'Weight at birth' }, { area: 'store', icon: FileText, value: day(f.paper).split(' ').slice(0, 2).join(' '), label: 'Home Affairs', note: 'Birth notice until this day' },
                ]} />
            )}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]">
                <div className="grid gap-4">
                    {look ? <Look key={look.who + look.moment} f={f} today={today} first={look} onDone={() => setLook(null)} /> : (
                        <Card title="When to look" note="First day, day 3 to 6, week 6">
                            <ul className="grid gap-2.5">{f.due.map((d) => (
                                <li key={d.who + d.moment} className="flex flex-wrap items-center justify-between gap-2.5 rounded-2xl border-[1.5px] border-line p-3">
                                    <span className="min-w-0 break-words"><b>{d.name}</b>, {d.title.toLowerCase()}<span className="block text-mute">{day(d.from)} to {day(d.until)}</span></span>
                                    <span className="flex flex-wrap items-center gap-2"><Pill area={{ done: 'money', due: 'day', later: 'centres', missed: 'store' }[d.state] as 'money'}>{{ done: 'Seen', due: 'Now', later: 'Later', missed: 'Not seen' }[d.state]}</Pill>{f.may && (d.state === 'due' || d.state === 'missed') && <Button quiet={d.state === 'missed'} className={small} aria-label={`Look at ${d.name}, ${d.title}`} onClick={() => go(d)}>Look</Button>}</span>
                                </li>
                            ))}</ul>
                            {late.length > 0 && <p className="mt-3 text-mute">Not seen in time? Look now all the same, and write it down for that look.</p>}
                            {f.may && <Button quiet icon={Stethoscope} className="mt-3 max-sm:w-full" onClick={() => go({ who: 'mother', moment: 'first' })}>Another look in between</Button>}
                        </Card>
                    )}
                    <Card title="What was seen" note="Nobody can change a line">
                        {f.checks.length === 0 ? <p>Nothing yet.</p> : <ul className="grid gap-3">{f.checks.map((c) => {
                            const kind = kindOf(c.who);
                            const bad = Object.entries(c.items).filter(([, a]) => a === 'not').map(([k]) => checkLists[kind].items[k]);
                            const skipped = Object.entries(c.items).filter(([, a]) => a === 'skip').map(([k]) => checkLists[kind].items[k]);
                            return (
                                <li key={c.id} className={`rounded-2xl border-[1.5px] border-line p-3.5 break-words ${c.gone ? 'line-through opacity-60' : ''}`}>
                                    <div className="flex flex-wrap items-center gap-2"><b className="font-head text-lg">{nameOf(c.who)}, {moments.find((m) => m.key === c.moment)?.title.toLowerCase()}</b>{c.signs.length > 0 ? <Pill area={isNow(kind, c.signs) ? 'support' : 'day'}>Sign of danger</Pill> : bad.length > 0 ? <Pill area="store">Not all fine</Pill> : <Pill area="money">Fine</Pill>}</div>
                                    {c.signs.length > 0 && <p className="font-semibold">{c.signs.map((s) => signWords(kind, s)).join('. ')}</p>}
                                    {bad.length > 0 && <p>Not fine: {bad.join(', ')}</p>}{skipped.length > 0 && <p className="text-mute">Not looked at: {skipped.join(', ')}</p>}{c.words && <p className="whitespace-pre-line">{c.words}</p>}
                                    <p className="text-mute">{day(c.day)}, {c.by}{c.gone && `. Taken back: ${c.gone}`}</p>
                                    {f.may && !c.gone && (open === c.id ? <WordsForm path={`/centre/births/${f.id}/checks/${c.id}/back`} label="Why is it taken back?" button="Take it back" onDone={() => setOpen(null)} /> : <Button quiet className={`mt-2 ${small}`} aria-label={`Take back the look of ${day(c.day)} at ${nameOf(c.who)}`} onClick={() => setOpen(c.id)}>This is wrong</Button>)}
                                </li>
                            );
                        })}</ul>}
                    </Card>
                </div>
                <div className="grid gap-4">
                    {f.babies.map((b) => (
                        <Card key={b.id} title={b.name} note={b.here ? { female: 'A girl', male: 'A boy', other: 'Not clear yet' }[b.sex] : `Died on ${day(b.died!)}`}>
                            <dl className="grid grid-cols-2 gap-2.5">{([['Weight', b.weight && `${b.weight} g`], ['Length', b.length && `${b.length} cm`], ['Head', b.head && `${b.head} cm`], ['Apgar', b.apgar.some((x) => x !== null) && b.apgar.map((x) => x ?? '-').join(', ')]] as const).filter(([, v]) => v).map(([t, v]) => <div key={t}><dt className="text-mute">{t}</dt><dd className="num font-semibold">{v}</dd></div>)}</dl>
                            {b.words && <p className="mt-2 break-words">{b.words}</p>}
                            {b.here && b.patientId && <div className="mt-3 grid gap-2.5"><Button quiet icon={Baby} onClick={() => router.visit(`/centre/patients/${b.patientId}`)}>File of {b.name}</Button>{f.programmes && <Button quiet icon={CalendarHeart} onClick={() => router.visit(`/centre/programmes/new/${b.patientId}`)}>Vaccines of {b.name}</Button>}</div>}
                            {b.here && f.may && (open === b.id ? <Died f={f} b={b} today={today} onDone={() => setOpen(null)} /> : <button type="button" className="mt-3 min-h-11 text-mute underline underline-offset-4" onClick={() => setOpen(b.id)}>This baby has died</button>)}
                        </Card>
                    ))}
                    <Card title="The birth"><p>{birthWays[f.way]}, {birthPlaces[f.place]?.toLowerCase()}, week {f.weeks}{f.loss !== null && `, ${f.loss} ml blood lost`}.</p>{f.words && <p className="mt-2 break-words whitespace-pre-line">{f.words}</p>}{f.programmes && gone.length === 0 && <Button quiet icon={HeartHandshake} className="mt-3 w-full" onClick={() => router.visit(`/centre/programmes/new/${f.mother.id}`)}>Programmes of the mother</Button>}</Card>
                    <History lines={f.lines} />
                </div>
            </div>
        </CentreShell>
    );
}
