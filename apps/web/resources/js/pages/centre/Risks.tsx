import { againWords, level, levelSays, type RiskLevel, type RiskRow, type RisksPage, type ScaleWords } from '@bwm/domain/checks';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, CalendarClock, Check, ClipboardList, Eye, Pencil, Plus, ShieldAlert, TrendingDown, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { TaskForm } from '@/kit/quality';
import { Chips, small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

const three = (words: string[]): [string, string][] => words.map((w, i) => [String(i + 1), w]);
const later = (from: string, days: number) => { const d = new Date(`${from}T12:00:00Z`); d.setUTCDate(d.getUTCDate() + days); return d.toISOString().slice(0, 10); };
const Level = ({ size }: { size: number }) => { const s = levelSays[level(size)]; return <Pill area={s.area}>{s.words}, {size} of 9</Pill>; };

/** Write a risk down, or look at one again. A person judges, the program only multiplies. */
function RiskForm({ page: p, old, onDone }: { page: RisksPage; old?: RiskRow; onDone: () => void }) {
    const form = useForm({ key: crypto.randomUUID(), title: '', words: '', over: false, plan: old?.plan ?? '', likely: old ? String(old.likely) : '', bad: old ? String(old.bad) : '', for: old?.forId ?? '', look: later(p.today, 90) });
    const { data: d, errors: e } = form;
    const set = (name: 'title' | 'words' | 'plan' | 'likely' | 'bad' | 'for' | 'look', v: string) => { form.setData(name, v); form.clearErrors(name); };
    return (
        <form noValidate className="grid gap-4" onSubmit={(ev) => { ev.preventDefault(); form.post(old ? `/centre/checks/risks/${old.id}` : '/centre/checks/risks', { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            {old ? <Field label="What did you see?" htmlFor="k-words" error={e.words}><input id="k-words" autoComplete="off" maxLength={300} value={d.words} onChange={(ev) => set('words', ev.target.value)} /></Field>
                : <Field label="What can go wrong?" unit="no names" htmlFor="k-title" error={e.title}><input id="k-title" autoComplete="off" maxLength={200} placeholder="For example: the power fails and the fridge gets warm" value={d.title} onChange={(ev) => set('title', ev.target.value)} /></Field>}
            <Chips label="How likely is it?" about="How likely" options={three(p.words.likely)} value={d.likely} onPick={(v) => set('likely', v)} error={e.likely} />
            <Chips label="How bad would it be?" about="How bad" options={three(p.words.bad)} value={d.bad} onPick={(v) => set('bad', v)} error={e.bad} />
            {d.likely && d.bad && <p className="flex flex-wrap items-center gap-2" aria-live="polite">That is <Level size={Number(d.likely) * Number(d.bad)} />{old && <span className="text-mute">It was {old.size}</span>}</p>}
            <Field label="What do we do about it?" htmlFor="k-plan" error={e.plan}><textarea id="k-plan" rows={2} maxLength={500} value={d.plan} onChange={(ev) => set('plan', ev.target.value)} /></Field>
            {old && <label className="flex min-h-11 cursor-pointer items-center gap-3"><input type="checkbox" className="!size-6 !min-h-0 shrink-0" checked={d.over} onChange={(ev) => form.setData('over', ev.target.checked)} />This risk is over</label>}
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Who watches it?" htmlFor="k-for" error={e.for}><select id="k-for" value={d.for} onChange={(ev) => set('for', ev.target.value)}><option value="">Choose</option>{p.team.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</select></Field>
                <Field label="Look again" htmlFor="k-look" error={e.look}><input id="k-look" type="date" min={later(p.today, 1)} value={d.look} onChange={(ev) => set('look', ev.target.value)} /></Field>
            </div>
            <div className="flex flex-wrap gap-2">{Object.entries(againWords).map(([n, w]) => <Button key={n} quiet className={small} aria-label={`Look again: ${w}`} onClick={() => set('look', later(p.today, Number(n)))}>{w}</Button>)}</div>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} className="min-h-14 max-sm:flex-1" disabled={form.processing}>{old ? 'Write it down' : 'Put it on the list'}</Button></div>
        </form>
    );
}

function Words({ words, onDone }: { words: ScaleWords; onDone: () => void }) {
    const form = useForm({ likely: words.likely, bad: words.bad });
    const bad = Object.values(form.errors)[0];
    return (
        <form noValidate className="grid gap-4 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.post('/centre/checks/risks/words', { onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            {(['likely', 'bad'] as const).map((k) => <fieldset key={k} className="grid gap-2"><legend className="mb-1.5 font-semibold">{k === 'likely' ? 'How likely, from rare to often' : 'How bad, from small to very bad'}</legend>{form.data[k].map((w, i) => <input key={i} aria-label={`${k === 'likely' ? 'How likely' : 'How bad'}, word ${i + 1}`} maxLength={40} autoComplete="off" value={w} onChange={(e) => { form.setData(k, form.data[k].map((x, n) => (n === i ? e.target.value : x))); form.clearErrors(); }} />)}</fieldset>)}
            {bad && <p role="alert" className="font-semibold text-bad sm:col-span-2">{bad}</p>}
            <div className="flex flex-wrap gap-2.5 sm:col-span-2"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Save the words</Button></div>
        </form>
    );
}

const shade: Record<RiskLevel, string> = { high: 'bg-[#fde4e1]', middle: 'bg-[#fff1cf]', low: 'bg-[#e2f4e8]' };

/** Nine boxes: how likely by how bad. Each one says its number, so colour is never alone. */
function Boxes({ rows, words, at, onPick }: { rows: RiskRow[]; words: ScaleWords; at: string; onPick: (at: string) => void }) {
    return (
        <table className="w-full table-fixed border-separate border-spacing-1.5 text-center"><caption className="sr-only">Open risks: how likely, by how bad</caption>
            <thead><tr><td className="w-[34%]" />{words.bad.map((b) => <th key={b} scope="col" className="align-bottom text-[15px] font-semibold break-words">{b}</th>)}</tr></thead>
            <tbody>{[3, 2, 1].map((l) => <tr key={l}><th scope="row" className="pr-1 text-left text-[15px] font-semibold break-words">{words.likely[l - 1]}</th>{[1, 2, 3].map((b) => { const n = rows.filter((r) => r.likely === l && r.bad === b).length; const key = `${l}-${b}`; return (
                <td key={b} className="p-0"><button type="button" disabled={n === 0} aria-pressed={at === key} aria-label={`${n} ${n === 1 ? 'risk' : 'risks'}: ${words.likely[l - 1]}, ${words.bad[b - 1]}`} onClick={() => onPick(at === key ? '' : key)} className={`num grid h-14 w-full place-items-center rounded-xl text-2xl ${shade[level(l * b)]} ${at === key ? 'outline-3 outline-k' : ''}`}>{n || ''}</button></td>); })}</tr>)}</tbody>
        </table>
    );
}

export default function Risks({ page: p, ...frame }: CentreFrame & { page: RisksPage }) {
    const [open, setOpen] = useState('');
    const [at, setAt] = useState('');
    const n = p.numbers;
    const live = p.rows.filter((r) => r.open);
    const shown = p.rows.filter((r) => at === '' || (r.open && `${r.likely}-${r.bad}` === at));
    return (
        <CentreShell at="quality" title="Risks" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/quality')}>Quality</Button>{p.lead && <Button quiet icon={Pencil} onClick={() => setOpen('words')}>Our words</Button>}</div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{n.late ? `${n.late} ${n.late === 1 ? 'risk has' : 'risks have'} waited too long` : live.length ? 'Every risk is watched' : 'What could go wrong here?'}</h2><p className="mt-1 text-lg">You judge how likely and how bad. The program only counts and reminds.</p></div>{p.lead && open !== 'new' && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => setOpen('new')}>New risk</Button>}</section>
            <Tiles tiles={[{ area: 'store', icon: ShieldAlert, value: String(n.open), label: 'We watch' }, { area: 'support', icon: TriangleAlert, value: String(n.high), label: 'High' }, { area: 'day', icon: CalendarClock, value: String(n.late), label: 'To look at again' }, { area: 'money', icon: TrendingDown, value: String(n.smaller), label: 'Smaller now, or over' }]} />
            {open === 'new' && <Card area="setup" title="New risk" className="mt-4"><RiskForm page={p} onDone={() => setOpen('')} /></Card>}
            {open === 'words' && <Card area="setup" title="Our words" note="If you have a scale of your own, use its words" className="mt-4"><Words words={p.words} onDone={() => setOpen('')} /></Card>}
            <div className="mt-4 grid items-start gap-4 xl:grid-cols-[1fr_1.6fr]">
                <Card title="Where they stand" note="Press a number to see only those"><Boxes rows={live} words={p.words} at={at} onPick={setAt} /><p className="mt-3 text-mute">Up and to the right is worse. 6 and 9 count as high, 3 and 4 as middle.</p></Card>
                <Card title={at ? `${shown.length} chosen` : 'All risks'} note="The highest first" action={at ? <Button quiet className={small} onClick={() => setAt('')}>Show all</Button> : undefined}>
                    {shown.length ? <ul className="grid gap-3">{shown.map((r) => (
                        <li key={r.id} data-testid="risk" className={`rounded-2xl border-[1.5px] p-3.5 ${r.late ? 'border-bad' : 'border-line'} ${r.open ? '' : 'text-mute'}`}>
                            <div className="flex flex-wrap items-center gap-2"><b className="min-w-48 flex-1 font-head text-lg break-words">{r.number}. {r.title}</b>{r.open ? <Level size={r.size} /> : <Pill area="money" icon={Check}>Over</Pill>}</div>
                            <p className="mt-1 break-words"><b>We do:</b> {r.plan}</p>
                            <p className="mt-1 text-mute">{r.mine ? 'You watch it' : `${r.who} watches it`}{r.open && `. ${r.late ? 'It was to be looked at on' : 'Look again on'} ${day(r.look)}`}{r.size !== r.first && `. At first it was ${r.first} of 9`}</p>
                            {r.tasks.length > 0 && <ul className="mt-1.5 grid gap-0.5">{r.tasks.map((t) => <li key={t.id} className="break-words">{t.done ? 'Done' : `Until ${day(t.due)}`}: {t.title}, {t.who}</li>)}</ul>}
                            {r.lines.length > 0 && <details className="mt-1"><summary className="min-h-11 cursor-pointer py-2.5 font-semibold">What was thought before</summary><ul className="grid gap-2">{r.lines.map((l) => <li key={l.id} className="break-words"><b>{day(l.at)}, {l.size} of 9:</b> {l.words} <span className="text-mute">({l.by})</span></li>)}</ul></details>}
                            {p.lead && r.open && (open === r.id ? <div className="mt-3 rounded-2xl bg-k-tint p-4"><RiskForm page={p} old={r} onDone={() => setOpen('')} /></div> : open === `t-${r.id}` ? <TaskForm photo team={p.team} about={{ about: 'risk', of: r.id }} onDone={() => setOpen('')} />
                                : <div className="mt-2.5 flex flex-wrap gap-2"><Button quiet={!r.late} icon={Eye} className={small} aria-label={`Look again: ${r.title}`} onClick={() => setOpen(r.id)}>Look again</Button><Button quiet icon={ClipboardList} className={small} aria-label={`Give a task: ${r.title}`} onClick={() => setOpen(`t-${r.id}`)}>Give a task</Button></div>)}
                        </li>
                    ))}</ul> : <p>{p.lead ? 'None yet. Ask the team one question: what are you afraid will go wrong this month?' : 'None yet.'}</p>}
                </Card>
            </div>
        </CentreShell>
    );
}
