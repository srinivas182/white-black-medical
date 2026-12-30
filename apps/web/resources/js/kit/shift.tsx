import { newKey } from '@bwm/domain/bill';
import { clockWords, everyList, everyWords, laterBy, scoreSign, whenOf, type Care, type NurseTask, type Score, type ShiftPerson } from '@bwm/domain/ward-nurse';
import { toHandOver, whyLater } from '@bwm/domain/ward-ease';
import { dues } from '@bwm/domain/ward-round';
import { router, useForm } from '@inertiajs/react';
import { Activity, Check, Clock4, HeartPulse, Repeat2 } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { day } from './money';
import { Chips, small, taken, wrong } from './special';
import { Button, Field, Pill } from './ui';

/** The sum, where it goes, and what the hospital wants. Never only a colour. */
export function ScorePill({ score }: { score: Score }) {
    const s = scoreSign(score);
    return <Pill area={s.area} icon={Activity}>{s.words}</Pill>;
}

const quick: [string, string][] = [['30', 'In 30 minutes'], ['60', 'In 1 hour'], ['120', 'In 2 hours'], ['', 'Another time']];

/** Not possible now: why, and when it is done instead. A task never just disappears. */
function Later({ path, now, onDone }: { path: string; now: string; onDone: () => void }) {
    const form = useForm({ key: newKey(), words: '', at: laterBy(now, 30) });
    const [pick, setPick] = useState('30');
    return (
        <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`${path}/later`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Chips label="Why not now?" options={whyLater.map((w) => [w, w] as [string, string])} value={whyLater.includes(form.data.words) ? form.data.words : ''} onPick={(w) => { form.setData('words', w); form.clearErrors('words'); }} />
            <Field label="In your own words" unit="if it is something else" htmlFor="later-words" error={form.errors.words}><input id="later-words" maxLength={200} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            <Chips label="When then?" options={quick} value={pick} onPick={(v) => { setPick(v); if (v) form.setData('at', laterBy(now, Number(v))); form.clearErrors('at'); }} error={pick ? form.errors.at : undefined} />
            {!pick && <Field label="Day and time" htmlFor="later-at" error={form.errors.at}><input id="later-at" type="datetime-local" value={form.data.at} onChange={(e) => { form.setData('at', e.target.value); form.clearErrors('at'); }} /></Field>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Move it</Button></div>
        </form>
    );
}

/** One thing to do, with its hour in front. */
export function TaskCard({ t, stay, name, place, score, now, today, alone, children }: { children?: ReactNode;  t: NurseTask; stay: string; name: string; place?: string | null; score?: Score | null; /** The local time of the hospital. */ now: string; today: string; /** On the page of this person. */ alone?: boolean }) {
    const [moves, setMoves] = useState(false);
    const [busy, setBusy] = useState(false);
    const when = whenOf(t);
    const path = `/centre/stays/${stay}/tasks/${t.id}`;
    const hour = t.at === null ? dues[t.due] : `${t.at.slice(0, 10) === today ? '' : `${day(t.at.slice(0, 10))}, `}${t.at.slice(11)}`;
    return (
        <li className={`grid gap-3 rounded-2xl border-2 p-3.5 ${when === 'late' ? 'border-bad bg-[#fff5f6]' : 'border-line'}`}>
            <div className="flex flex-wrap items-start gap-3">
                <span className="w-24 shrink-0"><b className={`block font-head leading-tight ${t.at === null ? 'text-base' : 'text-2xl tabular-nums'}`}>{hour}</b>{t.left !== null && <span className={when === 'late' ? 'font-semibold text-bad' : 'text-mute'}>{clockWords(t)}</span>}</span>
                <span className="min-w-40 flex-1 break-words"><b className="font-head text-lg">{t.words}</b>{!alone && <span className="block">{name}{place && `, ${place}`}</span>}<span className="block text-mute">{t.every !== null && <><Repeat2 size={16} aria-hidden className="mr-1 inline" />{everyWords[String(t.every)]}, </>}planned by {t.by}</span>{t.moved && <span className="block text-mute">Moved by {t.moved.by}: {t.moved.words}</span>}</span>
                {!alone && score?.high && !score.called && <ScorePill score={score} />}
            </div>
            {moves ? <Later path={path} now={now} onDone={() => setMoves(false)} /> : <div className="flex flex-wrap gap-2.5">
                {t.kind === 'measure' ? (alone ? null : <Button icon={HeartPulse} className="min-h-12 max-sm:flex-1" aria-label={`Measure ${name}`} onClick={() => router.visit(`/centre/stays/${stay}/chart?measure=1`)}>Measure</Button>)
                    : <Button icon={Check} className="min-h-12 max-sm:flex-1" disabled={busy} aria-label={`Done: ${t.words}, ${name}`} onClick={() => { setBusy(true); router.post(`${path}/done`, { to: alone ? 'chart' : 'shift' }, { preserveScroll: true, onFinish: () => setBusy(false) }); }}>Done</Button>}
                <Button quiet icon={Clock4} className={small} aria-label={`Not now: ${t.words}, ${name}`} onClick={() => setMoves(true)}>Not now</Button>
            </div>}
            {children}
        </li>
    );
}

/** What is to do, at which hour, and how often. */
export function PlanForm({ stay, now, onDone }: { stay: string; now: string; onDone: () => void }) {
    const form = useForm<{ key: string; kind: 'task' | 'measure'; words: string; hour: 'yes' | 'no'; at: string; every: string }>({ key: newKey(), kind: 'measure', words: '', hour: 'yes', at: laterBy(now, 60), every: '' });
    const d = form.data;
    const set = (more: Partial<typeof d>) => { form.setData((x) => ({ ...x, ...more })); form.clearErrors(); };
    const hour = d.kind === 'measure' || d.hour === 'yes';
    return (
        <form noValidate className="grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.transform((x) => ({ key: x.key, kind: x.kind, words: x.kind === 'measure' ? null : x.words, at: hour ? x.at : null, every: hour && x.every ? Number(x.every) : null }) as never); form.post(`/centre/stays/${stay}/plan`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Chips label="What is it?" options={[['measure', 'Measure'], ['task', 'Another task']] as ['task' | 'measure', string][]} value={d.kind} onPick={(kind) => set({ kind })} error={form.errors.kind} />
            {d.kind === 'task' && <><Field label="What is to do?" unit="no medicines, they need a prescription" htmlFor="plan-words" error={form.errors.words}><input id="plan-words" maxLength={200} autoComplete="off" value={d.words} onChange={(e) => set({ words: e.target.value })} /></Field>
                <Chips label="With an hour?" options={[['yes', 'At an hour'], ['no', 'Some time today']] as ['yes' | 'no', string][]} value={d.hour} onPick={(v) => set({ hour: v, every: v === 'no' ? '' : d.every })} /></>}
            {hour && <><Field label="First time" htmlFor="plan-at" error={form.errors.at}><input id="plan-at" type="datetime-local" value={d.at} onChange={(e) => set({ at: e.target.value })} /></Field>
                <Chips label={d.kind === 'measure' ? 'How often?' : 'Does it come back?'} options={d.kind === 'measure' ? everyList : [['', 'Only once'], ...everyList]} value={d.every} onPick={(every) => set({ every })} error={form.errors.every} /></>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Plan it</Button></div>
        </form>
    );
}

/** Who looks after this person. A hand over ends only when the other one takes it. */
export function CareBox({ c, stay, name, me, team }: { c: Care; stay: string; name: string; me: string; team: { id: string; name: string }[] }) {
    const [does, setDoes] = useState<'' | 'give' | 'leave'>('');
    const form = useForm({ key: newKey(), to: '', words: '' });
    const post = (kind: 'take' | 'give' | 'leave') => { form.transform((d) => ({ key: d.key, to: kind === 'give' ? d.to || null : null, words: kind === 'take' ? null : d.words || null }) as never); form.post(`/centre/stays/${stay}/care/${kind}`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) { setDoes(''); form.setData({ key: newKey(), to: '', words: '' }); } } }); };
    const mine = c.nurse?.id === me;
    const forMe = c.offered?.id === me;
    return (
        <div className="grid gap-3">
            <p className="text-lg">{c.nurse ? <><b>{mine ? 'You look' : `${c.nurse.name} looks`}</b> after {name}.</> : <b>Nobody looks after {name} now.</b>}{c.offered && ` ${mine ? 'You offered' : `${c.offered.by} offered`} it to ${forMe ? 'you' : c.offered.name}.`}</p>
            {c.told && <p className="rounded-2xl bg-[#fff1cf] p-3.5 break-words"><b>{c.told.by} says:</b> {c.told.words} <span className="text-mute">({c.told.at.slice(11)})</span></p>}
            {does ? <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); post(does); }}>
                {does === 'give' && <Chips label="To whom?" options={team.map((t) => [t.id, t.name] as [string, string])} value={form.data.to} onPick={(to) => { form.setData('to', to); form.clearErrors('to'); }} error={form.errors.to} />}
                <Field label={does === 'give' ? 'What does your colleague have to know?' : 'Why does nobody take it?'} htmlFor="care-words" error={form.errors.words}><textarea id="care-words" rows={2} maxLength={500} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setDoes('')}>Back</Button><Button type="submit" disabled={form.processing}>{does === 'give' ? 'Offer it' : 'I stop'}</Button></div>
            </form> : <div className="flex flex-wrap gap-2.5">
                {!mine && <Button quiet={!forMe && c.nurse !== null} icon={Check} className="min-h-12" aria-label={`I look after ${name}`} disabled={form.processing} onClick={() => post('take')}>{forMe ? 'I take over' : 'I look after this person'}</Button>}
                {mine && team.length > 0 && <Button quiet className={small} onClick={() => setDoes('give')}>Hand over</Button>}
                {mine && <Button quiet className={small} onClick={() => setDoes('leave')}>I stop, nobody takes it</Button>}
            </div>}
            {wrong((form.errors as Record<string, string | undefined>).key)}
        </div>
    );
}

/** Offered to me by a colleague. I read the words of each one, then I take each one: one tap for all would mean that nobody read. */
export function Offered({ people }: { people: ShiftPerson[] }) {
    const [busy, setBusy] = useState('');
    return (
        <ul className="grid gap-3 lg:grid-cols-2">{people.map((p) => <li key={p.id} className="grid content-start gap-2.5 rounded-2xl border-2 border-k p-3.5">
            <div><h3 className="text-xl break-words">{p.name}</h3><p>{p.place ?? 'No bed'}</p></div>
            <p className="rounded-2xl bg-[#fff1cf] p-3.5 break-words"><b>{p.offered!.by} says:</b> {p.offered!.words}</p>
            {p.score && <p><ScorePill score={p.score} /></p>}
            <Button icon={Check} className="min-h-14" disabled={busy !== ''} aria-label={`I take over: ${p.name}`} onClick={() => { setBusy(p.id); router.post(`/centre/stays/${p.id}/care/take`, { key: newKey() }, { preserveScroll: true, onFinish: () => setBusy('') }); }}>I take over</Button>
        </li>)}</ul>
    );
}

/** The end of a shift: one colleague, and own words for each person. Nobody is ticked before. */
export function HandOverAll({ people, me, team, onDone }: { people: ShiftPerson[]; me: string; team: { id: string; name: string }[]; onDone: () => void }) {
    const mine = toHandOver(people, me);
    const form = useForm<{ to: string; words: Record<string, string>; keys: Record<string, string>; off: string[] }>({ to: '', words: {}, keys: Object.fromEntries(mine.map((p) => [p.id, newKey()])), off: [] });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const goes = mine.filter((p) => !d.off.includes(p.id));
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.transform((x) => ({ to: x.to, people: goes.map((p) => ({ stay: p.id, words: x.words[p.id] ?? '', key: x.keys[p.id] })) }) as never); form.post('/centre/beds/shift/hand-over', { preserveScroll: true, onSuccess: (r) => { if (taken(r)) onDone(); } }); }}>
            <Chips label="To whom?" options={team.map((t) => [t.id, t.name] as [string, string])} value={d.to} onPick={(to) => { form.setData('to', to); form.clearErrors('to'); }} error={errors.to} />
            <ul className="grid gap-3 lg:grid-cols-2">{mine.map((p) => { const stays = d.off.includes(p.id); return (
                <li key={p.id} className="grid content-start gap-2.5 rounded-2xl border-[1.5px] border-line p-3.5">
                    <div className="flex flex-wrap items-start justify-between gap-2"><div className="min-w-0"><h3 className="text-xl break-words">{p.name}</h3><p>{p.place ?? 'No bed'}</p></div>{p.score && <ScorePill score={p.score} />}</div>
                    {stays ? <p>Stays with you.</p> : <Field label="What does your colleague have to know?" htmlFor={`over-${p.id}`} error={errors[`people.${goes.indexOf(p)}.words`]}><textarea id={`over-${p.id}`} aria-label={`What does your colleague have to know? ${p.name}`} rows={2} maxLength={500} value={d.words[p.id] ?? ''} onChange={(e) => { form.setData('words', { ...d.words, [p.id]: e.target.value }); form.clearErrors(); }} /></Field>}
                    <Button quiet className={`${small} justify-self-start`} aria-label={`${stays ? 'Hand over too' : 'Stays with me'}: ${p.name}`} onClick={() => { form.setData('off', stays ? d.off.filter((x) => x !== p.id) : [...d.off, p.id]); form.clearErrors(); }}>{stays ? 'Hand over too' : 'Stays with me'}</Button>
                </li>); })}</ul>
            {wrong(errors.people)}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing || goes.length === 0}>{goes.length === 1 ? 'Offer one person' : `Offer ${goes.length} people`}</Button></div>
        </form>
    );
}
