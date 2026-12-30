import type { AfterQuestion, AfterRuleBody, AfterRulesPage } from '@bwm/domain/after-home';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Pencil, Plus, X } from 'lucide-react';
import { useState } from 'react';
import { Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, taken, wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

const only = (v: string) => v.replace(/\D/g, '');

function Write({ old, onDone }: { old?: AfterRuleBody; onDone: () => void }) {
    const form = useForm({ days: String(old?.days ?? ''), tries: String(old?.tries ?? ''), readDays: String(old?.readDays ?? ''), questions: old?.questions ?? ([{ key: '', words: '', look: '' }] as AfterQuestion[]) });
    const [e, qs] = [form.errors as Record<string, string | undefined>, form.data.questions];
    const set = (more: Partial<typeof form.data>) => { form.setData((d) => ({ ...d, ...more })); form.clearErrors(); };
    const one = (i: number, more: Partial<AfterQuestion>) => set({ questions: qs.map((q, j) => (j === i ? { ...q, ...more } : q)) });
    const number = (id: 'days' | 'tries' | 'readDays', label: string, unit: string) => <Field label={label} unit={unit} htmlFor={`a-${id}`} error={e[id]}><input id={`a-${id}`} inputMode="numeric" maxLength={2} value={form.data[id]} onChange={(x) => set({ [id]: only(x.target.value) })} /></Field>;
    return (
        <Card area="setup" title="Days and questions" note="We propose no day and no question" className="mb-4"><form noValidate className="grid gap-4" onSubmit={(x) => { x.preventDefault(); form.post('/centre/after-home/rules', { onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <div className="grid gap-4 sm:grid-cols-3">{number('days', 'Ask after', 'days at home')}{number('tries', 'Call so often', 'times, when nobody answers')}{number('readDays', 'Report not read after', 'days, then call')}</div>
            {qs.map((q, i) => <div key={i} className="grid gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex items-end gap-2"><div className="min-w-0 flex-1"><Field label={`Question ${i + 1}`} unit="in words that everybody understands" htmlFor={`a-q${i}`} error={e[`questions.${i}.words`]}><input id={`a-q${i}`} maxLength={200} autoComplete="off" value={q.words} onChange={(x) => one(i, { words: x.target.value })} /></Field></div>{qs.length > 1 && <Button quiet icon={X} aria-label={`Take out question ${i + 1}`} onClick={() => set({ questions: qs.filter((_, j) => j !== i) })}>{''}</Button>}</div>
                <Chips label="Which answer worries?" about={`Question ${i + 1} worries after`} options={[['', 'None'], ['yes', 'Yes'], ['no', 'No']] as ['' | 'yes' | 'no', string][]} value={q.look} onPick={(look) => one(i, { look })} />{q.look && <p className="text-mute">"I do not know" then worries too.</p>}</div>)}
            <Button quiet icon={Plus} onClick={() => set({ questions: [...qs, { key: '', words: '', look: '' }] })}>One more question</Button>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save for the signature</Button></div>
        </form></Card>
    );
}

function Shown({ p, r }: { p: AfterRulesPage; r: AfterRulesPage['rules'][number] }) {
    const form = useForm({ read: false as boolean });
    return (
        <Card area={r.signed ? 'money' : 'day'} title={r.signed ? 'What counts now' : 'Waits for the signature'} note={`Written by ${r.by}, ${day(r.at.slice(0, 10))}.${r.signed ? ` Signed by ${r.signed.by}, ${day(r.signed.at.slice(0, 10))}` : ' Nobody is asked with it yet'}`} action={<Pill area={r.signed ? 'money' : 'day'}>{r.signed ? 'Counts' : 'Not signed'}</Pill>}>
            <p><b>{r.days} {r.days === 1 ? 'day' : 'days'} after going home.</b> Up to {r.tries} calls. A report that nobody has read after {r.readDays} days: call the practice.</p>
            <ol className="mt-3 grid list-decimal gap-1.5 pl-6">{r.questions.map((q) => <li key={q.key} className="break-words">{q.words}{q.look && <span className="text-mute"> ("{q.look}" worries)</span>}</li>)}</ol>
            {!r.signed && p.can.sign && (r.byId === p.me ? <p className="mt-3 rounded-2xl bg-[#e8ecff] p-3.5">You wrote it. Another doctor has to read and sign it.</p> : <form noValidate className="mt-3 grid gap-2.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/after-home/rules/${r.id}/sign`, { preserveScroll: true }); }}><Tick on={form.data.read} onFlip={() => { form.setData('read', !form.data.read); form.clearErrors(); }}>I have read every line, and I agree</Tick>{wrong(form.errors.read)}<Button type="submit" disabled={form.processing}>Sign it</Button></form>)}
        </Card>
    );
}

export default function AfterRules({ page: p, ...frame }: CentreFrame & { page: AfterRulesPage }) {
    const [write, setWrite] = useState(false);
    const now = p.rules.find((r) => r.signed);
    return (
        <CentreShell at="goingHome" title="Days and questions" frame={frame}>
            <Button quiet icon={ArrowLeft} className="mb-4" onClick={() => router.visit('/centre/after-home')}>Some days after</Button>
            {write ? <Write old={p.rules[0]} onDone={() => setWrite(false)} /> : <section data-area={now ? 'money' : 'day'} className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{now ? `Asked after ${now.days} ${now.days === 1 ? 'day' : 'days'}` : 'Nothing is signed yet'}</h2><p className="mt-1 text-lg">Your hospital writes every word, and a doctor who did not write it signs.</p>{p.can.write && <Button quiet={!!now} icon={Pencil} className="mt-4" onClick={() => setWrite(true)}>{p.rules.length > 0 ? 'Change it' : 'Write it'}</Button>}</section>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">{p.rules.map((r) => <Shown key={r.id} p={p} r={r} />)}</div>
        </CentreShell>
    );
}
