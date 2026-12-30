import { newKey } from '@bwm/domain/bill';
import { nextLine, noteFields, theatreMoments, theatreSides, wrongLines, yesWho, type NoteKey, type TheatreFile, type TheatreMoment, type TheatreSide, type YesWho } from '@bwm/domain/theatre';
import { useForm } from '@inertiajs/react';
import { Check, PenLine, Volume2, X } from 'lucide-react';
import { useState } from 'react';
import { Tick } from './calls';
import { Chips, small, taken, wrong } from './special';
import { Button, Field } from './ui';
import { SignPad } from './ways';

interface Props { f: TheatreFile; onDone: () => void }
const post = (f: TheatreFile, step: string) => `/centre/theatre/${f.id}/${step}`;
const box = 'grid gap-4 rounded-2xl bg-k-tint p-4';
const sideNames = Object.entries(theatreSides) as [TheatreSide, string][];
const End = ({ onDone, busy, words }: { onDone: () => void; busy: boolean; words: string }) => <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="min-h-14 flex-1" disabled={busy}>{words}</Button></div>;

/** The yes, after the talk. The words of the hospital stand above the signature. */
export function YesForm({ f, onDone }: Props) {
    const form = useForm({ version: f.version, key: newKey(), talked: false as boolean, who: '' as YesWho | '', name: '', relation: '', why: '', beside: '', lang: f.consents.some((c) => c.lang === 'en') ? 'en' : (f.consents[0]?.lang ?? 'en'), helper: '', way: (f.consents.length ? 'screen' : 'paper') as 'screen' | 'paper', form: '', lines: [] as [number, number][][], where: '' });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const set = (more: Partial<typeof d>) => { form.setData((x) => ({ ...x, ...more })); form.clearErrors(); };
    const words = f.consents.find((c) => c.lang === d.lang);
    const lines = Object.entries(errors).find(([k]) => k.startsWith('lines'))?.[1];
    return (
        <form noValidate className={box} onSubmit={(e) => { e.preventDefault(); form.transform((x) => ({ ...x, form: words?.id ?? null }) as never); form.post(post(f, 'yes'), { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <div><Tick on={d.talked} onFlip={() => set({ talked: !d.talked })}>I am a doctor and have talked with this person: what is done, what can go wrong, what else is possible, and what happens without it</Tick>{wrong(errors.talked)}</div>
            <Field label="In which language did you talk?" htmlFor="y-lang" error={errors.lang}><select id="y-lang" value={d.lang} onChange={(e) => set({ lang: e.target.value, lines: [] })}>{Object.entries(f.languages).map(([k, t]) => <option key={k} value={k}>{t}</option>)}</select></Field>
            <Field label="Who helped with the language?" unit="empty: nobody was needed" htmlFor="y-helper" error={errors.helper}><input id="y-helper" maxLength={120} autoComplete="off" value={d.helper} onChange={(e) => set({ helper: e.target.value })} /></Field>
            <Chips label="Who says yes?" about="Who says yes" options={Object.entries(yesWho) as [YesWho, string][]} value={d.who} onPick={(who) => set({ who })} error={errors.who} />
            {f.child && <p className="rounded-2xl bg-white p-3.5"><b>Younger than 18.</b> Who says yes, and who has to be there, your hospital has settled with a lawyer.</p>}
            {d.who !== '' && d.who !== 'patient' && <Field label="Name of this person" htmlFor="y-name" error={errors.name}><input id="y-name" maxLength={120} autoComplete="off" value={d.name} onChange={(e) => set({ name: e.target.value })} /></Field>}
            {d.who === 'other' && <><Field label="Why may this person decide?" unit="for example husband, or a paper" htmlFor="y-relation" error={errors.relation}><input id="y-relation" maxLength={120} autoComplete="off" value={d.relation} onChange={(e) => set({ relation: e.target.value })} /></Field><Field label="Why can the patient not say it?" htmlFor="y-why" error={errors.why}><input id="y-why" maxLength={200} autoComplete="off" value={d.why} onChange={(e) => set({ why: e.target.value })} /></Field></>}
            {d.who === 'patient' && f.child && <Field label="Which parent or guardian was there?" htmlFor="y-beside" error={errors.beside}><input id="y-beside" maxLength={120} autoComplete="off" value={d.beside} onChange={(e) => set({ beside: e.target.value })} /></Field>}
            <Chips label="How is it signed?" about="How is it signed" options={[['screen', 'Here on the screen'], ['paper', 'On our paper']]} value={d.way} onPick={(way) => set({ way })} error={errors.way} />
            {d.way === 'paper' ? <Field label="Where does the signed paper lie?" htmlFor="y-where" error={errors.where}><input id="y-where" maxLength={200} autoComplete="off" value={d.where} onChange={(e) => set({ where: e.target.value })} /></Field>
                : words ? <div className="grid gap-3"><div className="rounded-2xl border-2 border-line bg-white p-4 text-lg" lang={d.lang}><p className="font-head text-xl font-bold break-words">{f.what}</p><p className="font-bold">{theatreSides[f.side]}</p><p className="mt-2 break-words whitespace-pre-line">{words.words}</p></div><SignPad lines={d.lines} onChange={(l) => set({ lines: l })} />{wrong(lines)}</div>
                    : <p role="alert" className="rounded-2xl bg-white p-3.5 font-semibold">Your hospital has signed no words in this language. Use your paper, or write them first.</p>}
            <End onDone={onDone} busy={form.processing} words="Write down the yes" />
        </form>
    );
}

export function BackForm({ f, onDone }: Props) {
    const form = useForm({ by: f.patient?.name ?? '', words: '', key: newKey() });
    return (
        <form noValidate className={box} onSubmit={(e) => { e.preventDefault(); form.post(post(f, 'back'), { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <p>Anybody may take a yes back, at any time and without a reason.</p>
            <Field label="Who says it?" htmlFor="b-by" error={form.errors.by}><input id="b-by" maxLength={120} autoComplete="off" value={form.data.by} onChange={(e) => { form.setData('by', e.target.value); form.clearErrors(); }} /></Field>
            <Field label="In the words of this person" unit="can stay empty" htmlFor="b-words" error={form.errors.words}><input id="b-words" maxLength={300} autoComplete="off" value={form.data.words} onChange={(e) => form.setData('words', e.target.value)} /></Field>
            <End onDone={onDone} busy={form.processing} words="The yes does not count any more" />
        </form>
    );
}

export function WithoutForm({ f, onDone }: Props) {
    const form = useForm({ version: f.version, why: '', second: '', key: newKey() });
    return (
        <form noValidate className={box} onSubmit={(e) => { e.preventDefault(); form.post(post(f, 'without'), { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <p><b>Only when nobody can be asked and waiting is dangerous.</b> Never against a no.</p>
            <Field label="Why can nobody be asked, and why can it not wait?" htmlFor="w-why" error={form.errors.why}><textarea id="w-why" rows={2} maxLength={400} value={form.data.why} onChange={(e) => { form.setData('why', e.target.value); form.clearErrors(); }} /></Field>
            <Field label="Who agrees as a second person?" htmlFor="w-second" error={form.errors.second}><input id="w-second" maxLength={120} autoComplete="off" value={form.data.second} onChange={(e) => { form.setData('second', e.target.value); form.clearErrors(); }} /></Field>
            <End onDone={onDone} busy={form.processing} words="Write it down with both names" />
        </form>
    );
}

export function MarkForm({ f, onDone }: Props) {
    const form = useForm({ version: f.version, marks: true as boolean, side: '' as TheatreSide | '', words: '', awake: null as boolean | null, key: newKey() });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const set = (more: Partial<typeof d>) => { form.setData((x) => ({ ...x, ...more })); form.clearErrors(); };
    return (
        <form noValidate className={box} onSubmit={(e) => { e.preventDefault(); form.post(post(f, 'mark'), { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Chips label="Is it marked?" about="Is it marked" options={[['yes', 'I have marked it'], ['no', 'It is not marked']]} value={d.marks ? 'yes' : 'no'} onPick={(v) => set({ marks: v === 'yes' })} />
            {d.marks && <><Chips label="Which side did you mark?" about="Marked side" options={sideNames} value={d.side} onPick={(side) => set({ side })} error={errors.side} /><p>Look at the body, not at this page. The program compares it.</p></>}
            <Field label={d.marks ? 'Where is the mark?' : 'Why is it not marked?'} htmlFor="m-words" error={errors.words}><input id="m-words" maxLength={200} autoComplete="off" value={d.words} onChange={(e) => set({ words: e.target.value })} /></Field>
            {d.marks && <Chips label="Was the patient awake, and did this person show you the place?" about="Awake" options={[['yes', 'Yes'], ['no', 'No']]} value={d.awake === null ? '' : d.awake ? 'yes' : 'no'} onPick={(v) => set({ awake: v === 'yes' })} error={errors.awake} />}
            <End onDone={onDone} busy={form.processing} words="Write it down" />
        </form>
    );
}

/** One line at a time, in large letters, to be read aloud. There is no button that answers everything. */
export function CheckForm({ f, m, onDone }: Props & { m: TheatreMoment }) {
    const form = useForm({ version: f.version, form: f.form, answers: {} as Record<string, string>, words: {} as Record<string, string>, people: '', later: false as boolean, day: '', time: '', key: newKey() });
    const [at, setAt] = useState<string | null>(null);
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const line = (at === null ? null : m.lines.find((l) => l.key === at)) ?? nextLine(m.lines, d.answers);
    const say = (a: string) => { form.setData((x) => ({ ...x, answers: { ...x.answers, [line!.key]: a } })); setAt(null); };
    const answered = m.lines.filter((l) => d.answers[l.key]).length;
    const big = 'min-h-16 flex-1 basis-28 text-xl';
    return (
        <form noValidate className={box} onSubmit={(e) => { e.preventDefault(); form.transform((x) => ({ ...x, at: x.later && x.day && x.time ? `${x.day} ${x.time}` : null }) as never); form.post(post(f, `check/${m.key}`), { preserveScroll: true, onSuccess: (p) => { /* A "no" is written down too. */ if ((p.props.file as TheatreFile).steps.length > f.steps.length) onDone(); } }); }}>
            <div role="progressbar" aria-label="Lines answered" aria-valuenow={answered} aria-valuemin={0} aria-valuemax={m.lines.length} className="h-2.5 overflow-hidden rounded-full bg-white"><div className="h-full bg-k" style={{ width: `${(answered / m.lines.length) * 100}%` }} /></div>
            {line ? <section aria-live="polite" className="rounded-3xl bg-white p-5"><p className="flex items-center gap-2 text-mute"><Volume2 size={20} aria-hidden />Read aloud. Line {m.lines.indexOf(line) + 1} of {m.lines.length}</p><h4 className="mt-2 font-head text-2xl font-bold break-words lg:text-3xl">{line.words}</h4>
                <div className="mt-5 flex flex-wrap gap-2.5"><Button icon={Check} className={big} onClick={() => say('yes')}>Yes</Button><Button quiet icon={X} className={big} onClick={() => say('no')}>No</Button>{line.na && <Button quiet className={`${big} !text-base`} onClick={() => say('na')}>Does not apply</Button>}</div></section> : <>
                {wrongLines(m.lines, d.answers).map((l) => <Field key={l.key} label={`What is wrong? ${l.words}`} htmlFor={`c-${l.key}`}><input id={`c-${l.key}`} maxLength={200} autoComplete="off" value={d.words[l.key] ?? ''} onChange={(e) => form.setData((x) => ({ ...x, words: { ...x.words, [l.key]: e.target.value } }))} /></Field>)}
                <Field label="Who took part?" unit="names with a comma between them" htmlFor="c-people" error={errors.people}><input id="c-people" maxLength={300} autoComplete="off" value={d.people} onChange={(e) => { form.setData('people', e.target.value); form.clearErrors(); }} /></Field>
                <Tick on={d.later} onFlip={() => form.setData('later', !d.later)}>It was done before, and I type it in now</Tick>
                {d.later && <div className="grid gap-3 sm:grid-cols-2"><Field label="Day" htmlFor="c-day" error={errors.at}><input id="c-day" type="date" value={d.day} onChange={(e) => form.setData('day', e.target.value)} /></Field><Field label="Time" htmlFor="c-time"><input id="c-time" type="time" value={d.time} onChange={(e) => form.setData('time', e.target.value)} /></Field></div>}
            </>}
            {answered > 0 && <ul className="grid gap-1.5" aria-label="Answered">{m.lines.filter((l) => d.answers[l.key]).map((l) => <li key={l.key} className="flex items-center gap-2 rounded-xl bg-white px-3 py-1.5"><span className="min-w-0 flex-1 break-words">{l.words}</span><Button quiet className={small} aria-label={`${d.answers[l.key] === 'yes' ? 'Yes' : d.answers[l.key] === 'no' ? 'No' : 'Does not apply'}, change: ${l.words}`} onClick={() => setAt(l.key)}>{d.answers[l.key] === 'yes' ? 'Yes' : d.answers[l.key] === 'no' ? 'No' : 'Does not apply'}</Button></li>)}</ul>}
            {line ? <Button quiet className="justify-self-start" onClick={onDone}>Back</Button> : <End onDone={onDone} busy={form.processing} words={`Finish: ${theatreMoments[m.key].title.toLowerCase()}`} />}
        </form>
    );
}

export function NoteForm({ f, onDone }: Props) {
    const n = f.note;
    const form = useForm({ side: '' as TheatreSide | '' /* never filled in, also not from a draft */, differs: n?.differs ?? '', fields: Object.fromEntries(Object.keys(noteFields).map((k) => [k, n?.fields[k as NoteKey] ?? ''])) as Record<NoteKey, string>, key: newKey() });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const mine = f.surgeon.id === f.me;
    const other = d.side !== '' && d.side !== f.side;
    const send = (sign: boolean) => { form.transform((x) => ({ ...x, sign, side: x.side || null }) as never); form.post(post(f, 'note'), { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); };
    return (
        <form noValidate className={box} onSubmit={(e) => { e.preventDefault(); send(mine); }}>
            <Chips label="Which side was operated?" about="Operated side" options={sideNames} value={d.side} onPick={(side) => { form.setData('side', side); form.clearErrors(); }} error={errors.side} />
            {other && <div role="alert" className="rounded-2xl border-2 border-bad bg-white p-4"><p className="font-bold text-bad">Planned was: {theatreSides[f.side]}.</p><p className="mb-2">If this is right, say it to the team and to the patient, and write an incident.</p><Field label="What happened?" htmlFor="n-differs"><input id="n-differs" maxLength={300} autoComplete="off" value={d.differs} onChange={(e) => form.setData('differs', e.target.value)} /></Field></div>}
            {(Object.entries(noteFields) as [NoteKey, (typeof noteFields)[NoteKey]][]).map(([k, x]) => <Field key={k} label={x.title} unit={[x.help, !x.must && 'can stay empty'].filter(Boolean).join(', ') || undefined} htmlFor={`n-${k}`} error={errors[`fields.${k}`]}><textarea id={`n-${k}`} rows={k === 'done' || k === 'found' || k === 'after' ? 3 : 2} maxLength={4000} value={d.fields[k]} onChange={(e) => { form.setData('fields', { ...d.fields, [k]: e.target.value }); form.clearErrors(); }} /></Field>)}
            {f.things && f.things.length > 0 && <div className="rounded-2xl bg-white p-3.5"><p><b>Written down as staying in the body:</b> {f.things.join('; ')}</p><Button quiet className={`${small} mt-2`} onClick={() => form.setData('fields', { ...d.fields, left: f.things!.join('; ') })}>Take it over into the note</Button></div>}
            {!mine && <p className="rounded-2xl bg-white p-3.5">You can save it. {f.surgeon.name} reads and signs it.</p>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button>{mine ? <><Button quiet disabled={form.processing} onClick={() => send(false)}>Save, sign later</Button><Button type="submit" icon={PenLine} className="min-h-14 flex-1" disabled={form.processing}>Sign the note</Button></> : <Button type="submit" className="min-h-14 flex-1" disabled={form.processing}>Save the note</Button>}</div>
        </form>
    );
}

export function PlanForm({ f, onDone }: Props) {
    const form = useForm({ what: f.what, side: f.side, surgeon: f.surgeon.id, day: f.at?.slice(0, 10) ?? '', time: f.at?.slice(11) ?? '', key: newKey() });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const set = (more: Partial<typeof d>) => { form.setData((x) => ({ ...x, ...more })); form.clearErrors(); };
    return (
        <form noValidate className="mt-4 grid gap-4 rounded-2xl bg-white p-4" onSubmit={(e) => { e.preventDefault(); form.transform((x) => ({ ...x, at: x.day && x.time ? `${x.day} ${x.time}` : null }) as never); form.post(`/centre/theatre/${f.id}`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="Which operation?" htmlFor="p-what" error={errors.what}><input id="p-what" maxLength={200} autoComplete="off" value={d.what} onChange={(e) => set({ what: e.target.value })} /></Field>
            <Chips label="Which side?" about="Side" options={sideNames} value={d.side} onPick={(side) => set({ side })} error={errors.side} />
            {(d.what !== f.what || d.side !== f.side) && <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>The yes and the mark will not count any more.</b> A doctor talks with the patient again.</p>}
            <Field label="Who operates?" htmlFor="p-surgeon" error={errors.surgeon}><select id="p-surgeon" value={d.surgeon} onChange={(e) => set({ surgeon: e.target.value })}>{f.surgeons.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</select></Field>
            <div className="grid gap-3 sm:grid-cols-2"><Field label="Day" htmlFor="p-day" error={errors.at}><input id="p-day" type="date" value={d.day} onChange={(e) => set({ day: e.target.value })} /></Field><Field label="Time" htmlFor="p-time"><input id="p-time" type="time" value={d.time} onChange={(e) => set({ time: e.target.value })} /></Field></div>
            <End onDone={onDone} busy={form.processing} words="Change it" />
        </form>
    );
}
