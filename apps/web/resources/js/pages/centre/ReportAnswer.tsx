import { filtersFor, periodsFor, repair, reportPath, type ReportAnswer, type ReportBlocks, type ReportQuestion } from '@bwm/domain/reports';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Blocks, CalendarRange, FileDown, Filter, Layers, Printer, Save, Sigma, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { ask } from '@/kit/ask';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { chip, Remove } from '@/kit/passport';
import { Changed, ReportChart, say, span } from '@/kit/reports';
import { Button, Card, Field, IconBox } from '@/kit/ui';

interface Saved { id: string; name: string; roles: string[]; every: string; may: boolean }
interface Props extends CentreFrame { question: ReportQuestion; answer: ReportAnswer; blocks: ReportBlocks; safe: number; round: number; roles: { key: string; title: string }[]; saved: Saved | null; build: boolean }

export default function ReportAnswerPage({ question: q, answer: a, blocks, safe, round, roles, saved, build, ...frame }: Props) {
    const [open, setOpen] = useState<'build' | 'save' | null>(build ? 'build' : null);
    const form = useForm({ name: saved?.name ?? '', question: q, roles: saved?.roles ?? [], every: saved?.every ?? 'never' });
    const go = (part: Partial<ReportQuestion>) => router.get(reportPath(repair({ ...q, ...part }, blocks), 'show', saved?.id), {}, { preserveState: true, preserveScroll: true, replace: true });
    const words = Object.entries(q.filters).map(([k, v]) => blocks.filters[k]?.find((f) => f.value === v)?.name ?? 'Not known');
    const measure = blocks.measures.find((m) => m.key === q.measure);
    const splits = blocks.splits.filter((s) => measure?.splits.includes(s.key));
    const path = reportPath(q, 'file');
    // The browser prints by itself, also with the keyboard. So we listen, and write down that a paper was made.
    useEffect(() => {
        const told = () => void ask('POST', '/centre/reports/printed', { ...q });
        window.addEventListener('beforeprint', told);
        return () => window.removeEventListener('beforeprint', told);
    }, [path]);
    const save = (as: 'new' | 'same') => {
        form.transform((d) => ({ ...d, question: q }));
        if (as === 'same' && saved) form.put(`/centre/reports/${saved.id}`, { preserveScroll: true, onSuccess: () => setOpen(null) });
        else form.post('/centre/reports', { preserveScroll: true, onSuccess: () => setOpen(null) });
    };
    return (
        <CentreShell at="reports" title={saved?.name ?? 'Report'} frame={frame}>
            <Button quiet icon={ArrowLeft} className="mb-4 print:hidden" onClick={() => router.visit('/centre/reports')}>All reports</Button>
            <section className="hero flex flex-wrap items-center gap-5 rounded-3xl p-5 lg:p-8 print:border-0 print:p-0">
                <div className="min-w-60 flex-1">
                    <p className="hidden print:block">{frame.centre.name}. Made on {a.made} by {frame.me.name}</p>
                    <p className="text-lg break-words">{a.title}, {span(a.from, a.to)}{words.length > 0 && `. Only: ${words.join(', ')}`}</p>
                    <h2 className="num text-5xl lg:text-7xl">{say(a.total, a.unit)}</h2>
                    <p className="mt-2 text-lg"><Changed now={a.total} before={a.before} unit={a.unit} /></p>
                </div>
                <div className="flex flex-wrap gap-2.5 max-sm:w-full max-sm:*:flex-auto print:hidden">
                    <Button icon={Save} aria-expanded={open === 'save'} onClick={() => setOpen(open === 'save' ? null : 'save')}>Save</Button>
                    <Button quiet icon={Printer} onClick={() => window.print()}>Print</Button>
                    <a href={path} className="inline-flex min-h-12 items-center justify-center gap-2 rounded-2xl border-[1.5px] border-line bg-white px-5 font-head text-lg font-bold"><FileDown size={20} aria-hidden />File</a>
                </div>
            </section>
            {open === 'save' && (
                <Card className="mt-4 print:hidden" title={saved ? 'Change the saved report' : 'Save this report'} note="Only the question is saved. Each time you open it, it counts again." action={<Button quiet icon={X} className="!min-h-11 !px-3" aria-label="Close" onClick={() => setOpen(null)} />}>
                    <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); save(saved?.may ? 'same' : 'new'); }}>
                        <Field label="Name of the report" unit="never a name of a patient" htmlFor="name" error={form.errors.name}><input id="name" maxLength={60} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></Field>
                        <fieldset><legend className="mb-1.5">Who else can open it?</legend><div className="flex flex-wrap gap-2">{roles.map((r) => { const on = form.data.roles.includes(r.key); return <button key={r.key} type="button" aria-pressed={on} className={chip(on)} onClick={() => form.setData('roles', on ? form.data.roles.filter((x) => x !== r.key) : [...form.data.roles, r.key])}>{r.title}</button>; })}</div><p className="mt-1.5 text-mute">Each one still sees only what the role may see.</p></fieldset>
                        <Field label="Send a message when it is ready" htmlFor="every"><select id="every" value={form.data.every} onChange={(e) => form.setData('every', e.target.value)}>{blocks.every.map((x) => <option key={x.key} value={x.key}>{x.title}</option>)}</select></Field>
                        <div className="flex flex-wrap items-center gap-2.5"><Button type="submit" icon={Save} disabled={form.processing}>{saved?.may ? 'Save the change' : 'Save the report'}</Button>{saved && <Button quiet type="button" disabled={form.processing} onClick={() => save('new')}>Save as a new one</Button>}{saved?.may && <Remove path={`/centre/reports/${saved.id}`} who="" name={saved.name} />}</div>
                    </form>
                </Card>
            )}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[20rem_1fr] print:block">
                <Card className="print:hidden" title="Build it" note="Four steps, in any order" action={<span className="lg:hidden"><Button quiet icon={Blocks} className="!min-h-11 !px-3 !text-base" aria-expanded={open === 'build'} onClick={() => setOpen(open === 'build' ? null : 'build')}>{open === 'build' ? 'Close' : 'Change'}</Button></span>}>
                    <div className={`grid gap-4 ${open === 'build' ? '' : 'max-lg:hidden'}`}>
                        <Pick icon={Sigma} area="centres" label="What to count" value={q.measure} options={blocks.measures} onPick={(v) => go({ measure: v })} />
                        <Pick icon={Layers} area="support" label="Split by" value={q.split} options={splits} onPick={(v) => go({ split: v })} />
                        <Pick icon={CalendarRange} area="day" label="Which days" value={q.period} options={periodsFor(q, blocks)} onPick={(v) => go({ period: v })} />
                        {filtersFor(q, blocks).length > 0 && <div className="flex gap-3"><IconBox icon={Filter} area="control" /><fieldset className="grid min-w-0 flex-1 gap-3"><legend className="mb-1">Only some <span className="text-mute">(two at most)</span></legend>{filtersFor(q, blocks).map((f) => <Field key={f} label={blocks.splits.find((s) => s.key === f)?.title ?? f} htmlFor={`only-${f}`}><select id={`only-${f}`} disabled={!q.filters[f] && Object.keys(q.filters).length >= 2} value={q.filters[f] ?? ''} onChange={(e) => go({ filters: { ...q.filters, [f]: e.target.value } })}><option value="">All</option>{blocks.filters[f]!.map((o) => <option key={o.value} value={o.value}>{o.name}</option>)}</select></Field>)}</fieldset></div>}
                    </div>
                </Card>
                <div className="grid min-w-0 gap-4">
                    <ReportChart a={a} />
                    <Card title="What does this number say?" className="print:border-0 print:p-0"><p>{a.about}</p><p className="mt-2 text-mute">Compared with {span(a.beforeFrom, a.beforeTo)}. {a.unit === 'count' && `Rounded to the nearest ${round}, so the parts can add up to a little more or less. `}{a.unit === 'money' && 'Rounded to R100. The exact money stands under Income. '}{a.unit !== 'things' && `Groups under ${safe} patients are hidden, so nobody can be found in them.`}</p></Card>
                </div>
            </div>
        </CentreShell>
    );
}

function Pick({ icon, area, label, value, options, onPick }: { icon: typeof Sigma; area: 'centres' | 'support' | 'day'; label: string; value: string; options: { key: string; title: string }[]; onPick: (v: string) => void }) {
    const id = `pick-${label.replaceAll(' ', '-').toLowerCase()}`;
    return <div className="flex gap-3"><IconBox icon={icon} area={area} /><div className="min-w-0 flex-1"><Field label={label} htmlFor={id}><select id={id} value={value} onChange={(e) => onPick(e.target.value)}>{options.map((o) => <option key={o.key} value={o.key}>{o.title}</option>)}</select></Field></div></div>;
}
