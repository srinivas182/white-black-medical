import { everyWords, fineArea, type QualityBoard } from '@bwm/domain/quality';
import type { Area } from '@bwm/design';
import { router, useForm } from '@inertiajs/react';
import { BookOpen, BookOpenCheck, Bug, Check, ClipboardList, Clock, Eye, FolderCheck, GraduationCap, Hand, ListChecks, type LucideIcon, Plus, ShieldAlert, Undo2 } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, LineChart } from '@/kit/charts';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { TaskForm, TaskList } from '@/kit/quality';
import { small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, IconBox, Pill } from '@/kit/ui';

/** Also used from an incident, with its words to start from. */
export function LessonForm({ incident, start = '', onDone }: { incident?: string; start?: string; onDone: () => void }) {
    const form = useForm({ key: crypto.randomUUID(), incident: incident ?? null, title: '', words: start, nameless: false });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post('/centre/quality/lessons', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="Title" htmlFor="l-title" error={form.errors.title}><input id="l-title" autoComplete="off" maxLength={120} value={form.data.title} onChange={(e) => { form.setData('title', e.target.value); form.clearErrors('title'); }} /></Field>
            <Field label="What happened, and what do we do now?" htmlFor="l-words" error={form.errors.words}><textarea id="l-words" rows={3} maxLength={2000} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            <label className="flex min-h-12 cursor-pointer items-center gap-3"><input type="checkbox" className="!min-h-0 size-6 shrink-0 accent-[var(--k)]" checked={form.data.nameless} onChange={(e) => { form.setData('nameless', e.target.checked); form.clearErrors('nameless'); }} /><span>Nobody can guess who it was: no patient, no colleague.</span></label>
            {form.errors.nameless && <p role="alert" className="font-semibold text-bad">{form.errors.nameless}</p>}
            <div className="flex flex-wrap gap-2.5 max-sm:*:flex-auto"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={GraduationCap} disabled={form.processing}>Tell the team</Button></div>
        </form>
    );
}

function Door({ to, icon, area, title, note, now }: { to: string; icon: LucideIcon; area: Area; title: string; note: string; now?: boolean }) {
    return <button type="button" onClick={() => router.visit(`/centre/checks/${to}`)} className={`flex min-h-16 items-center gap-3 rounded-3xl border-[1.5px] p-4 text-left ${now ? 'border-k bg-k-tint' : 'border-line bg-white'}`}><IconBox icon={icon} area={area} /><span className="min-w-0"><b className="block font-head text-lg break-words">{title}</b><span className="text-mute">{note}</span></span></button>;
}

export default function Quality({ board: b, ...frame }: CentreFrame & { board: QualityBoard }) {
    const [open, setOpen] = useState<'task' | 'lesson' | null>(null);
    const [loose, setLoose] = useState('');
    const n = b.numbers;
    const active = b.lists.filter((l) => l.active);
    const next = active.find((l) => l.late);
    const head = n.alarms > 0 ? ['More infections than usual', 'Look at the list, find what they have in common, and write down what you did.'] : n.mine > 0 ? [`${n.mine} ${n.mine === 1 ? 'task is' : 'tasks are'} for you`, 'A small change that is really done helps more than a big plan.'] : n.unread > 0 ? ['There is something new to learn', 'It happened here. Reading it takes a minute.'] : next ? [`Time to look: ${next.name}`, 'Ten minutes with open eyes. Nobody is written down by name.'] : ['All is done for today', 'Tell us when you see something that could be better.'];
    return (
        <CentreShell at="quality" title="Quality" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{head[0]}</h2><p className="mt-1 text-lg">{head[1]}</p></div>
                {n.alarms > 0 ? <Button icon={Bug} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/centre/infections')}>Open infections</Button> : next && n.mine === 0 && n.unread === 0 ? <Button icon={Eye} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/centre/quality/lists/${next.id}`)}>Begin</Button> : null}
            </section>
            <Tiles tiles={[
                { area: 'day', icon: ClipboardList, value: String(n.mine), label: 'Tasks for you', note: b.lead ? `${n.late} late in the team` : n.late ? `${n.late} late` : 'None is late' }, { area: 'control', icon: BookOpen, value: String(n.unread), label: 'Lessons to read' },
                ...(b.looks ? [{ area: 'centres' as const, icon: Eye, value: String(n.rounds), label: 'Walks to do', note: `${active.length} ${active.length === 1 ? 'list' : 'lists'}` }, { area: 'money' as const, icon: Check, value: b.months?.fine.length ? `${b.months.fine.at(-1)}%` : 'None', label: 'Was fine', note: b.months?.fine.length ? `In ${b.months.labels.at(-1)}` : 'No walk yet' }] : []),
            ]} />
            {b.checks && <nav aria-label="Checks and policies" className="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                <Door to="policies" icon={BookOpenCheck} area="centres" title="Policies" note={b.checks.read ? `${b.checks.read} for you to read` : 'You have read everything'} now={b.checks.read > 0} />
                {b.checks.risks && <Door to="risks" icon={ShieldAlert} area="store" title="Risks" note={b.checks.lookAgain ? `${b.checks.lookAgain} to look at again` : `${b.checks.high} high`} now={b.checks.lookAgain > 0} />}
                {b.lead && <Door to="folder" icon={FolderCheck} area="setup" title="Folder for an inspection" note="Everything in one place" />}
            </nav>}
            <div className="mt-4 grid items-start gap-4 xl:grid-cols-[1.4fr_1fr]">
                <div className="grid gap-4">
                    <Card area="day" title={b.lead ? 'Tasks' : 'Tasks for you'} note="With a person and a day" action={b.lead && open !== 'task' ? <Button quiet icon={Plus} className="!min-h-11" onClick={() => setOpen('task')}>New task</Button> : undefined}>
                        {open === 'task' && <div className="mb-4"><TaskForm photo={b.checks !== null} team={b.team} onDone={() => setOpen(null)} /></div>}
                        <TaskList tasks={b.tasks} lead={b.lead} photos={b.checks !== null} empty="Nothing to do." />
                    </Card>
                    {b.checks && b.checks.loose.length > 0 && <Card area="support" title={`${b.checks.loose.length} ${b.checks.loose.length === 1 ? 'point' : 'points'} without a person`} note="Was not fine on the last walk, and nobody has a task for it"><ul className="grid gap-2.5">{b.checks.loose.map((x) => { const k = `${x.round}-${x.line}`; return (
                        <li key={k} data-testid="loose" className="border-b border-line pb-2.5 last:border-0"><div className="flex flex-wrap items-center gap-2.5"><span className="min-w-48 flex-1 break-words"><b>{x.text}</b><span className="block text-mute">{x.place}, {x.name}, {day(x.at)}</span></span>{loose !== k && <Button quiet icon={ClipboardList} className={small} aria-label={`Give a task: ${x.text}, ${x.place}`} onClick={() => setLoose(k)}>Give a task</Button>}</div>{loose === k && <TaskForm photo team={b.team} about={{ about: 'round', of: x.round, line: x.line }} start={`${x.place}: ${x.text}`.slice(0, 300)} onDone={() => setLoose('')} />}</li>); })}</ul></Card>}
                    <Card area="control" title="What we learned" note="For everybody who works here. Never who it was" action={b.lead && open !== 'lesson' ? <Button quiet icon={Plus} className="!min-h-11" onClick={() => setOpen('lesson')}>New lesson</Button> : undefined}>
                        {open === 'lesson' && <div className="mb-4"><LessonForm onDone={() => setOpen(null)} /></div>}
                        {b.lessons.length ? <ul className="grid gap-3">{b.lessons.map((l) => (
                            <li key={l.id} data-testid="lesson" className={`rounded-2xl border-[1.5px] p-3.5 ${l.read ? 'border-line' : 'border-k bg-k-tint'}`}>
                                <div className="flex flex-wrap items-center gap-2"><b className="min-w-40 flex-1 font-head text-lg break-words">{l.title}</b>{l.read ? <Pill area="money" icon={Check}>Read</Pill> : <Pill area="control">New</Pill>}</div>
                                <p className="mt-1 break-words whitespace-pre-line">{l.words}</p>
                                <p className="mt-1 text-mute">{day(l.at)}{l.readers !== null && `. ${l.readers} of ${b.people} have read it`}</p>
                                {(!l.read || b.lead) && <div className="mt-2.5 flex flex-wrap gap-2">{!l.read && <Button className={small} icon={Check} aria-label={`I have read it: ${l.title}`} onClick={() => router.post(`/centre/quality/lessons/${l.id}/read`, {}, { preserveScroll: true })}>I have read it</Button>}{b.lead && <Button quiet className={small} icon={Undo2} aria-label={`Take back: ${l.title}`} onClick={() => router.delete(`/centre/quality/lessons/${l.id}`, { preserveScroll: true })}>Take back</Button>}</div>}
                            </li>
                        ))}</ul> : <p>Nothing yet. The best lessons come from what almost happened.</p>}
                    </Card>
                </div>
                <div className="grid gap-4">
                    {b.infections && <Card area="store" title="Infections" note="What we have, and if it is more than usual"><Button quiet icon={Bug} className="w-full" onClick={() => router.visit('/centre/infections')}>Open the list</Button></Card>}
                    {b.looks && <Card area="centres" title="Walks" note="Your own lists" action={b.lead ? <Button quiet icon={Plus} className="!min-h-11" onClick={() => router.visit('/centre/quality/lists/new')}>New list</Button> : undefined}>
                        {b.lists.length ? <ul className="grid gap-2.5">{b.lists.map((l) => (
                            <li key={l.id}><button type="button" onClick={() => router.visit(`/centre/quality/lists/${l.id}`)} className={`flex min-h-16 w-full items-center gap-3 rounded-2xl border-[1.5px] p-3 text-left ${l.active && l.late ? 'border-k bg-k-tint' : 'border-line'} ${l.active ? '' : 'text-mute'}`}>
                                <IconBox icon={l.kind === 'hands' ? Hand : ListChecks} size={36} /><span className="min-w-0 flex-1"><b className="block font-head text-lg leading-tight break-words">{l.name}</b><span className="text-mute">{!l.active ? 'Not used any more' : l.last ? `Last ${day(l.last)}, ${l.place}` : 'Never done yet'}. {everyWords[l.every]}</span></span>
                                <span className="flex flex-col items-end gap-1">{l.percent !== null && <Pill area={fineArea(l.percent)}>{l.percent}%</Pill>}{l.active && l.late && <Pill area="day" icon={Clock}>Now</Pill>}</span>
                            </button></li>
                        ))}</ul> : <p>{b.lead ? 'No list yet. Begin with clean hands: it takes ten minutes and prevents the most.' : 'No list yet.'}</p>}
                    </Card>}
                    {b.months && b.months.fine.length > 1 && <ChartCard title="What was fine" note="All walks, percent per month. Months without a walk are left out" first="Month" labels={b.months.labels} series={[{ name: 'Fine', values: b.months.fine }]} format={(v) => `${v}%`}><LineChart label="What was fine, percent per month" labels={b.months.labels} series={[{ name: 'Fine', values: b.months.fine }]} format={(v) => `${v}%`} target={{ value: 80, name: 'Aim' }} /></ChartCard>}
                    {b.fails.length > 0 && <Card title="Most often not fine" note="Last 90 days. Begin here"><BarList rows={b.fails} /></Card>}
                    {b.causes.length > 0 && <Card title="Why things go wrong" note="From the reports of a year. One report can have more than one reason"><BarList rows={b.causes} /></Card>}
                </div>
            </div>
        </CentreShell>
    );
}
