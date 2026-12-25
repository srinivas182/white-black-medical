import type { NoticeFile } from '@bwm/domain/safety';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, CircleHelp, Hand, ShieldAlert, UserRound } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Button, Card, Field, Pill } from '@/kit/ui';

export default function Notice({ notice: n, ...frame }: CentreFrame & { notice: NoticeFile }) {
    const form = useForm({ found: '' });
    const recall = n.kind === 'recall';
    return (
        <CentreShell at="safety" title={`Notice ${n.number}`} frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/safety')}>Safety</Button></div>
            <section data-area="support" className="rounded-3xl bg-k-tint p-5 lg:p-7">
                <h2 className="text-3xl break-words">{n.title}</h2>
                {recall && <p className="mt-2 font-head text-xl font-bold break-words">{n.batch ? `Batch ${n.batch}` : 'All batches'}</p>}
                <p className="mt-2 text-lg break-words whitespace-pre-line">{n.words}</p>
                <p className="mt-2 text-mute">From {n.from}, {n.at}</p>
            </section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="support" title="Do this now" action={<Hand size={24} aria-hidden />}>
                    <p className="text-lg break-words whitespace-pre-line">{n.todo}</p>
                    {recall && n.bought !== null && <p className="mt-3 rounded-2xl bg-k-tint p-3.5">Your centre bought <b>{n.bought}</b> in the store.{!n.certain && <span className="mt-1.5 flex items-start gap-2"><CircleHelp size={20} aria-hidden className="mt-0.5 shrink-0" />The vendor wrote no batch on your order. Look at the box.</span>}</p>}
                    {n.done ? <p className="mt-3"><Pill area="money" icon={Check}>{recall ? `Answered, ${n.found ?? 0} put aside` : 'Answered'}</Pill></p> : n.mayAnswer ? (
                        <form noValidate className="mt-4 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/safety/notices/${n.id}`); }}>
                            {recall && <Field label="How many did you put aside?" unit="0 if none are left" htmlFor="found" error={form.errors.found}><input id="found" inputMode="numeric" autoComplete="off" value={form.data.found} onChange={(e) => { form.setData('found', e.target.value.replace(/\D/g, '')); form.clearErrors(); }} /></Field>}
                            <Button type="submit" icon={Check} className="min-h-14" disabled={form.processing}>{recall ? 'We have looked everywhere' : 'We have read it'}</Button>
                        </form>
                    ) : <p className="mt-3 text-mute">The owner or the practice manager answers.</p>}
                </Card>
                {n.patients !== null && <Card title="Patients who got this batch" note="Found in the treatments of the last two years, where somebody wrote the batch. The vendor and HQ do not see this.">
                    {n.patients.length === 0 ? <p>Nobody was found. Look also in your papers: a batch that was not written down cannot be found.</p> : <ul className="grid gap-2.5">{n.patients.map((p) => <li key={p.id + p.day + p.what}><button type="button" onClick={() => router.visit(`/centre/patients/${p.id}`)} className="flex min-h-14 w-full items-center gap-3 rounded-2xl border-[1.5px] border-line p-3 text-left hover:border-k-light"><UserRound size={22} aria-hidden className="shrink-0" /><span className="min-w-0"><b className="block break-words">{p.name}</b><span className="text-mute break-words">{p.what}, {day(p.day)}</span></span></button></li>)}</ul>}
                </Card>}
                {n.kind === 'privacy' && <Card title="Is it about your patients?" note="Then your centre has to report it too."><Button quiet icon={ShieldAlert} className="max-sm:w-full" onClick={() => router.visit('/centre/safety/report?kind=privacy')}>Make an incident of it</Button></Card>}
            </div>
        </CentreShell>
    );
}
