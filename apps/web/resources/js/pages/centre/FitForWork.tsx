import { newKey } from '@bwm/domain/bill';
import { kinds, kindWords, paperSays, wayWords, type FitKind, type FitPage, type PaperRow } from '@bwm/domain/employers';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, Eye, FilePenLine, Printer, X } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { when } from '@/kit/lab';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken, wrong } from '@/kit/special';
import { Button, Card, Choice, Field, Pill } from '@/kit/ui';

const box = 'mt-0.5 !size-6 !min-h-0 shrink-0';

/** The doctor decides. The program proposes nothing. */
function Sign({ p, newest, onDone }: { p: FitPage; newest: PaperRow | null; onDone: () => void }) {
    const form = useForm({ key: newKey(), kind: '' as FitKind | '', limits: '', until: '', replaces: newest?.id ?? null, looked: false });
    const e = form.errors as Record<string, string | undefined>;
    const kind = form.data.kind;
    return (
        <form noValidate className="grid gap-4" onSubmit={(ev) => { ev.preventDefault(); form.post(`/centre/employers/people/${p.worker.id}/paper`, { onSuccess: (r) => { if (taken(r)) onDone(); } }); }}>
            <div role="group" aria-label="What do you decide?" className="grid gap-2.5 sm:grid-cols-3">{kinds.map((k) => <Choice key={k} on={kind === k} title={kindWords[k].title} note={kindWords[k].words} area={kindWords[k].area} onPick={() => { form.setData('kind', k); form.clearErrors(); }} />)}</div>{wrong(e.kind)}
            {kind === 'limits' && <Field label="What must this person not do at work?" unit="never why" htmlFor="s-limits" error={e.limits}><textarea id="s-limits" rows={3} maxLength={400} placeholder="For example: no work on ladders, no lifting above 10 kg" value={form.data.limits} onChange={(ev) => { form.setData('limits', ev.target.value); form.clearErrors('limits'); }} /></Field>}
            {kind && <Field label={kind === 'fit' ? 'Look again on' : 'Until and with'} unit={kind === 'fit' ? 'if you want to' : undefined} htmlFor="s-until" error={e.until}><input id="s-until" type="date" min={p.today} value={form.data.until} onChange={(ev) => { form.setData('until', ev.target.value); form.clearErrors('until'); }} /></Field>}
            {kind && <section aria-label="What the employer will read" className="rounded-2xl border-2 border-dashed border-k p-4"><p className="text-mute">This is all that the employer reads</p><p className="mt-1 break-words"><b>{p.file?.name}</b>, {p.worker.job}</p><p className="font-head text-xl font-bold">{kindWords[kind].title}</p>{kind === 'limits' && form.data.limits && <p className="break-words">Must not do: {form.data.limits}</p>}{form.data.until && <p>{kind === 'fit' ? 'Look again on' : 'Until'} {day(form.data.until)}</p>}</section>}
            <label className="flex min-h-11 items-start gap-3"><input type="checkbox" className={box} checked={form.data.looked} onChange={(ev) => { form.setData('looked', ev.target.checked); form.clearErrors('looked'); }} /><span>I examined this person, I know the work, and nothing here tells about an illness</span></label>{wrong(e.looked)}
            <div className="flex flex-wrap gap-2.5">{newest && <Button quiet onClick={onDone}>Back</Button>}<Button type="submit" icon={FilePenLine} className="min-h-14 max-sm:flex-1" disabled={form.processing}>Sign it</Button></div>
        </form>
    );
}

function Yes({ id }: { id: string }) {
    const form = useForm({ way: '' as 'paper' | 'here' | '', read: false });
    return (
        <form noValidate className="mt-4 grid gap-3 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/employers/papers/${id}/yes`, { preserveScroll: true }); }}>
            <p className="font-semibold">Without a phone? Print it, let the person read it, and ask.</p>
            <label className="flex min-h-11 items-start gap-3"><input type="checkbox" className={box} checked={form.data.read} onChange={(e) => { form.setData('read', e.target.checked); form.clearErrors('read'); }} /><span>The worker has read it, and knows that a no is allowed</span></label>{wrong(form.errors.read)}
            <Chips label="How did the worker say yes?" options={[['paper', 'Signed on paper'], ['here', 'Said it here']]} value={form.data.way} onPick={(way) => { form.setData('way', way); form.clearErrors('way'); }} error={form.errors.way} />
            <Button type="submit" icon={Check} className="sm:justify-self-start" disabled={form.processing}>Write down the yes</Button>
        </form>
    );
}

/** One worker: the paper that counts, the yes, who looked, and the ones before. */
export default function FitForWork({ page: p, ...frame }: CentreFrame & { page: FitPage }) {
    const newest = p.papers[0] ?? null;
    const [write, setWrite] = useState(newest === null);
    const says = newest && paperSays(newest, p.today);
    return (
        <CentreShell at="employers" title="Fit for work" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit(p.dayId ? `/centre/employers/days/${p.dayId}` : `/centre/employers/${p.employer.id}`)}>{p.dayId ? 'The day' : p.employer.name}</Button>{p.file && p.may.sign && <Button quiet onClick={() => router.visit(`/centre/patients/${p.file!.id}`)}>Open the file</Button>}</div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{p.worker.name}</h2><p className="mt-1 text-lg break-words">Work at {p.employer.name}: <b>{p.worker.job}</b></p><p className="mt-1 break-words">{p.file ? `File ${p.file.number}, ${p.file.name}, born ${day(p.file.born)}` : 'Nobody has connected this person with a file yet. The desk does it on the page of the day.'}{p.came && `. Came on ${day(p.came.day)}, ${p.came.what}`}</p></section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]">
                <div className="grid min-w-0 gap-4">
                    {write && p.may.sign && p.file && p.employer.on && <Card area="day" title={newest ? 'A new paper' : 'Your decision'} note={newest ? 'The employer does not see the old one any more, as soon as you sign' : undefined}>{p.registered ? <Sign p={p} newest={newest} onDone={() => setWrite(false)} /> : <p>First type your registration number, under <button type="button" className="min-h-11 font-semibold underline underline-offset-4" onClick={() => router.visit('/centre/prescriptions')}>Prescriptions</button>. It has to stand on the paper.</p>}</Card>}
                    {newest && says && !write && <Card area={says.area} title={`Paper ${newest.number}`} note={`${newest.doctor}, ${when(newest.at)}`}><Pill area={says.area}>{says.words}</Pill>{newest.limits && <p className="mt-3 text-lg break-words"><b>Must not do:</b> {newest.limits}</p>}{newest.until && <p className="mt-2">{newest.kind === 'fit' ? 'Look again on' : 'Until'} {day(newest.until)}</p>}
                        <p className="mt-3 rounded-2xl bg-k-tint p-3.5">{newest.yes ? <><b>The employer can see it.</b> {wayWords[newest.yes.way]}, {when(newest.yes.at)}</> : <><b>The employer sees nothing.</b> {newest.before ? 'The yes was stopped.' : 'The worker has not said yes.'}</>}</p>
                        <div className="mt-4 flex flex-wrap gap-2.5"><Button quiet icon={Printer} onClick={() => router.visit(`/centre/employers/papers/${newest.id}`)}>Print</Button>{newest.yes && <Button quiet icon={X} onClick={() => router.post(`/centre/employers/papers/${newest.id}/no`, {}, { preserveScroll: true })}>The worker says stop</Button>}{p.may.sign && p.employer.on && <Button quiet icon={FilePenLine} onClick={() => setWrite(true)}>Write a new one</Button>}</div>
                        {!newest.yes && newest.open && <Yes key={newest.id} id={newest.id} />}</Card>}
                    {!p.may.sign && !newest && <Card title="Waits for a doctor"><p>No paper is signed yet.</p></Card>}
                </div>
                <div className="grid min-w-0 gap-4">
                    {newest && <Card title="Who looked" note="The worker sees this too">{newest.looks.length ? <ul className="grid gap-2">{newest.looks.map((l) => <li key={l.id} className="flex items-start gap-2"><Eye aria-hidden size={20} className="mt-0.5 shrink-0" /><span className="min-w-0 break-words">{l.person}<span className="block text-mute">{when(l.at)}</span></span></li>)}</ul> : <p>Nobody yet.</p>}</Card>}
                    {p.papers.length > 1 && <Card title="Papers before" note="The employer does not see them"><ul className="grid gap-2">{p.papers.slice(1).map((o) => <li key={o.id} className="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-2 last:border-0"><span>{o.number}. {kindWords[o.kind].title}<span className="block text-mute">{when(o.at)}</span></span><Button quiet className={small} aria-label={`Open paper ${o.number}`} onClick={() => router.visit(`/centre/employers/papers/${o.id}`)}>Open</Button></li>)}</ul></Card>}
                    <Card title="What the employer never gets"><ul className="grid gap-1.5"><li>The illness, a test or a medicine</li><li>That there is a file here</li><li>Why there is no paper</li></ul></Card>
                </div>
            </div>
        </CentreShell>
    );
}
