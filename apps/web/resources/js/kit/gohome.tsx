import { homeKinds, homeLanguages, homeLetters, homeMostLines, longSentences, type HomeKind, type HomeLine, type HomeText, type HomeWords } from '@bwm/domain/going-home';
import { router, useForm } from '@inertiajs/react';
import { Home, Phone, Plus, Siren, X, type LucideIcon } from 'lucide-react';
import { CalendarDays, ClipboardCheck, Info } from 'lucide-react';
import { useState } from 'react';
import { Tick } from './calls';
import { day } from './money';
import { Chips, small, taken, wrong } from './special';
import { Button, Card, Field, IconBox, Pill } from './ui';

export const kindLook: Record<HomeKind, { icon: LucideIcon; area: 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' }> = { now: { icon: Siren, area: 'store' }, call: { icon: Phone, area: 'day' }, home: { icon: Home, area: 'money' }, next: { icon: CalendarDays, area: 'centres' }, contact: { icon: Phone, area: 'centres' }, why: { icon: Info, area: 'support' }, done: { icon: ClipboardCheck, area: 'control' } };
/** The signs stand first, everywhere. */
export const kindOrder: HomeKind[] = ['now', 'call', 'home', 'next', 'contact', 'why', 'done'];
const hints: Record<HomeKind, string> = { why: 'In one or two sentences', done: 'What the hospital did', home: 'One thing in each line: moving, washing, eating, work, the wound', now: 'One sign in each line. The number of the ambulance stands beside it', call: 'One sign in each line. Your phone number stands beside it', next: 'Visits and tests, with the day', contact: 'Who answers, and at which hours' };
/** A key that a form can hold: a dot would be a step into a list. */
export const flat = (key: string) => key.replaceAll('.', '_');

export interface Draft { key: string; kind: HomeKind; words: string; day: string; time: string; phone: string }
export const toDraft = (l: HomeLine): Draft => ({ key: l.key, kind: l.kind, words: l.words, day: l.day ?? '', time: l.time ?? '', phone: l.phone ?? '' });
export const toSend = (lines: Draft[]) => lines.map((l) => ({ key: l.key || null, kind: l.kind, words: l.words, ...(l.kind === 'next' && { day: l.day, time: l.time || null }), ...(l.kind === 'contact' && { phone: l.phone }) }));

/** One part after the other, line by line. Long sentences get a hint, nothing is held back. */
export function LinesEditor({ lines, kinds, errors, today, onChange }: { lines: Draft[]; kinds: HomeKind[]; errors: Record<string, string | undefined>; today?: string; onChange: (l: Draft[]) => void }) {
    const change = (i: number, more: Partial<Draft>) => onChange(lines.map((l, j) => (j === i ? { ...l, ...more } : l)));
    return (
        <>{kinds.map((k) => { const K = kindLook[k]; const mine = lines.map((l, i) => [l, i] as const).filter(([l]) => l.kind === k); return (
            <section key={k} data-area={K.area} className="grid gap-3 rounded-2xl bg-k-tint p-3.5"><div className="flex items-center gap-3"><IconBox icon={K.icon} /><div className="min-w-0"><h3 className="text-xl">{homeKinds[k]}</h3><p>{hints[k]}</p></div></div>
                {mine.map(([l, i], n) => { const long = longSentences(l.words); const about = `${homeKinds[k]}, line ${n + 1}`; return (
                    <div key={i} role="group" aria-label={about} className="grid gap-2.5 rounded-2xl bg-white p-3">
                        <Field label={`Line ${n + 1}`} htmlFor={`l-${i}`} error={errors[`lines.${i}.words`]}><textarea id={`l-${i}`} rows={2} maxLength={homeLetters} value={l.words} onChange={(e) => change(i, { words: e.target.value })} /></Field>
                        {long.map((s, j) => <p key={j} className="text-mute">A long sentence, {s.count} words. Two short ones are easier to understand.</p>)}
                        {k === 'next' && <div className="grid gap-3 sm:grid-cols-2"><Field label="Day" htmlFor={`d-${i}`} error={errors[`lines.${i}.day`]}><input id={`d-${i}`} type="date" min={today} value={l.day} onChange={(e) => change(i, { day: e.target.value })} /></Field><Field label="Time" unit="can stay empty" htmlFor={`t-${i}`} error={errors[`lines.${i}.time`]}><input id={`t-${i}`} type="time" value={l.time} onChange={(e) => change(i, { time: e.target.value })} /></Field></div>}
                        {k === 'contact' && <Field label="Phone number" htmlFor={`n-${i}`} error={errors[`lines.${i}.phone`]}><input id={`n-${i}`} type="tel" maxLength={20} autoComplete="off" className="num" value={l.phone} onChange={(e) => change(i, { phone: e.target.value })} /></Field>}
                        <Button quiet icon={X} className={`${small} justify-self-start`} aria-label={`Take away: ${about}`} onClick={() => onChange(lines.filter((_, j) => j !== i))}>Take away</Button>
                    </div>); })}
                {wrong(errors[k])}
                {lines.length < homeMostLines && <Button quiet icon={Plus} className={`${small} justify-self-start`} aria-label={`One more line: ${homeKinds[k]}`} onClick={() => onChange([...lines, { key: '', kind: k, words: '', day: '', time: '', phone: '' }])}>One more line</Button>}
            </section>); })}{wrong(errors.lines)}</>
    );
}

export const when = (l: HomeLine) => `${day(l.day!)}${l.time ? `, ${l.time}` : ''}`;

/** The page as the patient reads it, for staff. */
export function PageLines({ lines, text, lang = 'en' }: { lines: HomeLine[]; text: HomeText; lang?: string }) {
    return <div className="grid gap-4" lang={lang}>{kindOrder.map((k) => { const mine = lines.filter((l) => l.kind === k); const K = kindLook[k]; return mine.length > 0 && <section key={k} data-area={K.area}><h3 className="flex items-center gap-2 text-lg"><K.icon size={20} aria-hidden className="shrink-0 text-k" />{text[`title.${k}`]}</h3><ul className="mt-1 grid gap-1 pl-7">{mine.map((l) => <li key={l.key} className="break-words">{l.day && <b>{when(l)}: </b>}{text[l.key]}{l.phone && <b className="num"> {l.phone}</b>}</li>)}</ul></section>; })}</div>;
}

/** The English of a page, with its headings. */
export const english = (lines: HomeLine[]): HomeText => Object.fromEntries((Object.keys(homeKinds) as HomeKind[]).flatMap((k) => { const mine = lines.filter((l) => l.kind === k); return mine.length === 0 ? [] : [[`title.${k}`, homeKinds[k]], ...mine.map((l) => [l.key, l.words])]; }));

/** All lines that still need words. The English stands above each field. */
export function Translate({ title, path, text, missing, onDone }: { title: string; path: string; text: HomeText; /** Only these, for each language. Without it all. */ missing?: Record<string, string[]>; onDone: () => void }) {
    const form = useForm<{ lang: string; words: Record<string, string> }>({ lang: '', words: {} });
    const errors = form.errors as Record<string, string | undefined>;
    const keys = Object.keys(text).filter((k) => !missing || (missing[form.data.lang] ?? []).includes(k));
    return (
        <Card area="support" title={title} note="The English stands above each field" className="mb-4"><form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(path, { onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>Written by somebody who speaks it, compared by somebody else who speaks it.</b> Do not take words from a machine without that. A wrong sign can cost a life.</p>
            <Chips label="Language" options={Object.entries(homeLanguages).filter(([k]) => k !== 'en')} value={form.data.lang} onPick={(v) => { form.setData('lang', v); form.clearErrors(); }} error={errors.lang} />
            {form.data.lang && missing && keys.length === 0 && <p>Every line of this page can be read in this language already.</p>}
            {form.data.lang && keys.map((k) => <div key={k} className="grid gap-1"><p id={`en-${flat(k)}`} className="rounded-xl bg-[#f3f5fa] p-2.5 break-words">{text[k]}</p><Field label="In this language" htmlFor={`w-${flat(k)}`} error={errors[`words.${flat(k)}`]}><textarea id={`w-${flat(k)}`} aria-describedby={`en-${flat(k)}`} rows={2} maxLength={800} value={form.data.words[flat(k)] ?? ''} onChange={(e) => { form.setData('words', { ...form.data.words, [flat(k)]: e.target.value }); form.clearErrors(); }} /></Field></div>)}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save it for the comparison</Button></div>
        </form></Card>
    );
}

function Compare({ w, text, me, may, of }: { w: HomeWords; text: HomeText; me: string; may: boolean; of: string }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ speaks: false as boolean, read: false as boolean });
    return (
        <li className="rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-center gap-2"><b className="min-w-28 flex-1 font-head text-lg">{w.title}</b><Pill area={w.checked ? 'money' : 'day'}>{w.checked ? 'Compared' : 'Not compared yet'}</Pill><Button quiet className={small} aria-expanded={open} aria-label={`${open ? 'Close' : 'Read'}: ${of}, ${w.title}`} onClick={() => setOpen(!open)}>{open ? 'Close' : 'Read'}</Button></div>
            <p className="text-mute">Written by {w.by}.{w.checked && ` Compared by ${w.checked.by}, ${day(w.checked.at.slice(0, 10))}.`}</p>
            {open && <><ul className="mt-3 grid gap-2.5">{Object.keys(w.body).map((k) => <li key={k} className="grid gap-2 border-b border-line pb-2.5 last:border-0 sm:grid-cols-2"><p className="break-words text-mute">{text[k]}</p><p lang={w.lang} className="font-semibold break-words">{w.body[k]}</p></li>)}</ul>
                {!w.checked && (w.byId === me ? <p className="mt-3 rounded-2xl bg-[#e8ecff] p-3.5">You wrote it. Somebody else who speaks it has to compare it.</p> : <form noValidate className="mt-3 grid gap-2.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/going-home/words/${w.id}/check`, { preserveScroll: true }); }}><Tick on={form.data.speaks} onFlip={() => { form.setData('speaks', !form.data.speaks); form.clearErrors(); }}>I speak {w.title} well</Tick>{wrong(form.errors.speaks)}<Tick on={form.data.read} onFlip={() => { form.setData('read', !form.data.read); form.clearErrors(); }}>I have compared every line, and both say the same</Tick>{wrong(form.errors.read)}<Button type="submit" disabled={form.processing}>It says the same</Button></form>)}
                {may && <Button quiet icon={X} className={`${small} mt-3`} aria-label={`Take away ${w.title} of ${of}`} onClick={() => router.post(`/centre/going-home/words/${w.id}/off`, {}, { preserveScroll: true })}>Take away</Button>}</>}
        </li>
    );
}

export const Languages = ({ words, ...rest }: { words: HomeWords[]; text: HomeText; me: string; may: boolean; of: string }) => words.length > 0 && <ul className="mt-4 grid gap-2.5" aria-label={`Languages of ${rest.of}`}>{words.map((w) => <Compare key={w.id} w={w} {...rest} />)}</ul>;
