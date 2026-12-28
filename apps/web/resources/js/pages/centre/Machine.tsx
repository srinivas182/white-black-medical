import { land } from '@bwm/domain/place';
import type { Area } from '@bwm/design';
import { kindTitle, monthsOn, outWhys, workKinds, type CentreJob, type MachineFile, type WorkKind } from '@bwm/domain/machines';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, BadgeCheck, Ban, Check, CircleOff, FileCheck, LogOut, Pencil, Phone, Send, Truck, Wrench, X, Zap } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { Code } from '@/kit/delivery';
import { DoorFields, DuePill, JobPill, LatePhoto, LoanCard, MachinePill, Pairs, Tick, Warn } from '@/kit/machines';
import { day, money } from '@/kit/money';
import { SayWhy } from '@/kit/order';
import type { CentreFrame } from '@/kit/page';
import { todayHere } from '@/kit/special';
import { Button, Card, Choice, Field, Pill } from '@/kit/ui';

type Open = '' | 'stop' | 'use' | 'ask' | 'visit' | 'gone' | `no-${string}`;
const post = (path: string, data: Record<string, string | number | boolean> = {}, done?: () => void) => router.post(`/centre/machines/${path}`, data, { preserveScroll: true, onSuccess: done });

function Stop({ m, onBack }: { m: MachineFile; onBack: () => void }) {
    const form = useForm({ why: '', words: '' });
    return (
        <Card area="support" title="Nobody may use it" note="It counts at once, for everybody. Better once too often than once too late." className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/machines/${m.id}/out`, { onSuccess: onBack }); }}>
                <div className="grid gap-2.5 sm:grid-cols-2">{outWhys.map((w) => <Choice key={w.key} on={form.data.why === w.key} title={w.title} note={w.note} onPick={() => { form.setData('why', w.key); form.clearErrors('why'); }} />)}</div>
                {form.errors.why && <p role="alert" className="font-semibold text-bad">{form.errors.why}</p>}
                <Field label="What did you see?" unit="never about a patient" htmlFor="words" error={form.errors.words}><input id="words" autoComplete="off" maxLength={300} value={form.data.words} onChange={(e) => form.setData('words', e.target.value)} /></Field>
                <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={CircleOff} className="min-h-14" disabled={form.processing}>Take it out of use</Button><Button quiet className="min-h-14" onClick={onBack}>Back</Button></div>
            </form>
        </Card>
    );
}

function Ask({ m, onBack }: { m: MachineFile; onBack: () => void }) {
    const form = useForm({ kind: (m.stage === 'out' ? 'repair' : m.check && m.check === m.next ? 'check' : 'service') as WorkKind, words: m.stage === 'out' ? [m.why, m.whyWords].filter(Boolean).join('. ') : '', stop: false, ...m.door });
    return (
        <Card area="money" title={`Ask ${m.vendor?.name}`} note="They answer within 2 working days: free, or with a price. Nothing is to pay before your yes." className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/machines/${m.id}/ask`, { onSuccess: onBack }); }}>
                <fieldset><legend className="mb-2 font-semibold">What do you need?</legend><div className="grid gap-2.5 lg:grid-cols-3">{workKinds.map((k) => <Choice key={k.key} on={form.data.kind === k.key} title={k.title} note={k.note} onPick={() => form.setData('kind', k.key)} />)}</div></fieldset>
                <Field label="What do you see?" unit="never about a patient" htmlFor="words" error={form.errors.words}><textarea id="words" rows={2} maxLength={500} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
                <DoorFields data={form.data} errors={form.errors} set={(k, v) => { form.setData(k, v); form.clearErrors(k); }} />
                {form.data.kind === 'repair' && m.stage === 'use' && <Tick on={form.data.stop} onTurn={(on) => form.setData('stop', on)}>Take it out of use now</Tick>}
                <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={Send} className="min-h-14" disabled={form.processing}>Ask the vendor</Button><Button quiet className="min-h-14" onClick={onBack}>Back</Button></div>
            </form>
        </Card>
    );
}

function Visit({ m, onBack }: { m: MachineFile; onBack: () => void }) {
    const today = todayHere();
    const months = (kind: WorkKind) => (kind === 'check' ? m.checkMonths : m.serviceMonths);
    const form = useForm({ kind: 'service' as WorkKind, day: today, who: m.helper, good: '' as '' | 'yes' | 'no', words: '', next: m.serviceMonths ? monthsOn(today, m.serviceMonths) : '' });
    form.transform((d) => ({ ...d, good: d.good === '' ? '' : d.good === 'yes', next: d.good === 'yes' ? d.next : '' }) as never);
    return (
        <Card area="centres" title="Somebody was here" note="For a technician who is not in our store. Keep the paper too." className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/machines/${m.id}/visit`, { onSuccess: onBack }); }}>
                <div className="grid gap-2.5 lg:grid-cols-3">{workKinds.map((k) => <Choice key={k.key} on={form.data.kind === k.key} title={k.title} onPick={() => form.setData((d) => ({ ...d, kind: k.key, next: months(k.key) ? monthsOn(d.day || today, months(k.key)) : '' }))} />)}</div>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Day" htmlFor="day" error={form.errors.day}><input id="day" type="date" max={today} value={form.data.day} onChange={(e) => form.setData('day', e.target.value)} /></Field>
                    <Field label="Who?" unit="name and company" htmlFor="who" error={form.errors.who}><input id="who" autoComplete="off" maxLength={120} value={form.data.who} onChange={(e) => { form.setData('who', e.target.value); form.clearErrors('who'); }} /></Field>
                </div>
                <fieldset><legend className="mb-2 font-semibold">Is it safe to use?</legend><div className="grid gap-2.5 sm:grid-cols-2"><Choice on={form.data.good === 'yes'} title="Yes, the technician said so" onPick={() => { form.setData('good', 'yes'); form.clearErrors('good'); }} /><Choice on={form.data.good === 'no'} title="No, nobody may use it" onPick={() => { form.setData('good', 'no'); form.clearErrors('good'); }} /></div>{form.errors.good && <p role="alert" className="mt-2 font-semibold text-bad">{form.errors.good}</p>}</fieldset>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label={form.data.good === 'no' ? 'What is wrong?' : 'What was done?'} htmlFor="words" error={form.errors.words}><input id="words" autoComplete="off" maxLength={300} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
                    {form.data.good === 'yes' && <Field label="Next time" htmlFor="next" error={form.errors.next}><input id="next" type="date" value={form.data.next} onChange={(e) => form.setData('next', e.target.value)} /></Field>}
                </div>
                <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={Check} className="min-h-14" disabled={form.processing}>Write it down</Button><Button quiet className="min-h-14" onClick={onBack}>Back</Button></div>
            </form>
        </Card>
    );
}

function Gone({ m, onBack }: { m: MachineFile; onBack: () => void }) {
    const form = useForm({ reason: '', erased: false });
    return (
        <Card area="setup" title="It leaves the centre" note="Its life stays saved. It does not come back on this list." className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/machines/${m.id}/gone`); }}>
                <Field label="Where does it go?" htmlFor="reason" error={form.errors.reason}><input id="reason" autoComplete="off" maxLength={300} placeholder="For example: sold to Hope Clinic" value={form.data.reason} onChange={(e) => { form.setData('reason', e.target.value); form.clearErrors('reason'); }} /></Field>
                {m.data && <Tick on={form.data.erased} onTurn={(on) => form.setData('erased', on)}>Names and pictures of patients were deleted from it</Tick>}
                {m.radiation && <Warn><b>It makes X-rays.</b> {land().offices.medicines} has to hear when it is sold, moved or scrapped.</Warn>}
                <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={LogOut} disabled={form.processing}>Take it off the list</Button><Button quiet onClick={onBack}>Back</Button></div>
            </form>
        </Card>
    );
}

function Job({ j, may, open, setOpen }: { j: CentreJob; may: MachineFile['may']; open: Open; setOpen: (o: Open) => void }) {
    const [read, setRead] = useState(false);
    const l = j.loan;
    const running = !['done', 'refused', 'cancelled'].includes(j.stage);
    const loanOpen = l && (['offered', 'agreed', 'out'].includes(l.stage) || (l.stage === 'back' && l.back?.proof === 'wait'));
    return (
        <>
            <Card area="money" title={`${kindTitle(j.kind)} ${j.number}`} note={`${j.vendor}, asked ${j.at}`} action={<JobPill stage={j.stage} side="centre" />} className="mt-4">
                <div className="grid gap-4">
                    {j.code && <Code code={j.code} words={`Your code for ${j.who ?? 'the technician'}, ${j.day ? day(j.day) : ''}`} when="when it works, or when it goes to the workshop" />}
                    {j.stage === 'priced' && <div className="hero rounded-3xl p-5"><p className="num text-4xl font-bold">{money(j.price!)}</p><p>{j.vat ? `With ${money(j.vat)} VAT` : 'No VAT'}{j.priceUntil && `. Good until ${day(j.priceUntil)}`}</p><p className="mt-1 break-words">{j.priceWords}</p></div>}
                    {j.stage === 'priced' && j.kind === 'repair' && (j.again || j.inWarranty) && <Warn>{j.again ? <><b>The same vendor repaired it in the last 3 months.</b> The law can give you a new one or your money back in place of another repair. Ask first.</> : <><b>It was in the warranty when you asked{j.warranty && `, until ${day(j.warranty)}`}.</b> Ask why it is not free before you say yes.</>}</Warn>}
                    <Pairs rows={[['You wrote', j.asked], ['Price', j.stage !== 'priced' && j.price !== null ? (j.price === 0 ? `Free. ${j.priceWords ?? ''}` : `${money(j.price)}. ${j.priceWords ?? ''}`) : null], ['Technician', j.who && j.day && running ? `${j.who}, ${day(j.day)}` : null], [j.stage === 'unsafe' ? 'What is wrong' : 'What was done', j.words], ['Why', j.reason], ['Next time', j.next && day(j.next)], ['Data of patients', j.erased ? 'Deleted before it left' : null]]} />
                    {j.late && <Warn>The vendor is late. It had time until {j.answerBy}. Call {j.phone}.</Warn>}
                    {j.photo && <LatePhoto src={`/centre/machines/work/${j.id}/photo`} alt="The machine" button="Show the photo" />}
                    {open === `no-${j.id}` ? <SayWhy label="Why not?" hint="The vendor can read it" button="Say no" icon={X} busy={false} onSend={(reason) => post(`work/${j.id}/no`, { reason }, () => setOpen(''))} onBack={() => setOpen('')} /> : <div className="flex flex-wrap gap-2.5 max-sm:*:w-full">
                        {j.stage === 'priced' && j.mayYes && !j.ended && <Button icon={Check} className="min-h-14" onClick={() => post(`work/${j.id}/yes`, { price: j.price! })}>Yes, for {money(j.price!)}</Button>}
                        {j.stage === 'priced' && may.keep && <Button quiet icon={X} className="min-h-14" onClick={() => setOpen(`no-${j.id}`)}>No</Button>}
                        {j.stage === 'done' && !j.signed && may.keep && <Button icon={BadgeCheck} className="min-h-14" onClick={() => post(`work/${j.id}/sign`)}>It works, we sign</Button>}
                        {j.stage === 'done' && <Button quiet icon={FileCheck} onClick={() => router.visit(`/centre/machines/work/${j.id}`)}>Open the report</Button>}
                        {may.keep && ['asked', 'agreed', 'planned', 'unsafe'].includes(j.stage) && !j.away && <Button quiet icon={Ban} onClick={() => post(`work/${j.id}/cancel`)}>We do not need it</Button>}
                    </div>}
                    {j.stage === 'priced' && !j.mayYes && <p>Somebody who may buy for {money(j.price!)} has to say yes.</p>}
                    {j.stage === 'priced' && j.mayYes && <p className="text-mute">You pay the vendor, not us.</p>}
                </div>
            </Card>
            {loanOpen && <LoanCard l={l} side="centre" path="/centre/machines/loans">
                {l.stage === 'offered' && may.buy && <><Tick on={read} onTurn={setRead}>I read what counts, and that the centre can have to pay up to {money(l.value)}</Tick><div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button icon={Truck} className="min-h-14" disabled={!read} onClick={() => post(`loans/${l.id}/yes`, { read })}>Yes, bring it</Button><Button quiet icon={X} className="min-h-14" onClick={() => post(`loans/${l.id}/no`)}>We do not need it</Button></div></>}
                {may.keep && (l.stage === 'out' ? l.out : l.stage === 'back' ? l.back : null)?.proof === 'wait' && <Button icon={BadgeCheck} className="max-sm:w-full" onClick={() => post(`loans/${l.id}/sign`)}>The state is right, we sign</Button>}
            </LoanCard>}
        </>
    );
}

const lineArea: Record<MachineFile['lines'][number]['kind'], [Area, string]> = { added: ['money', 'On the list'], changed: ['setup', 'Changed'], out: ['support', 'Out of use'], use: ['money', 'In use again'], asked: ['day', 'Asked for help'], visit: ['centres', 'Somebody was here'], away: ['control', 'To the workshop'], service: ['money', 'Looked after'], gone: ['setup', 'Left'] };

export default function Machine({ machine: m, ...frame }: CentreFrame & { machine: MachineFile }) {
    const [open, setOpen] = useState<Open>('');
    const running = m.jobs.filter((j) => !['done', 'refused', 'cancelled'].includes(j.stage) || (j.stage === 'done' && !j.signed));
    const old = m.jobs.filter((j) => !running.includes(j));
    const busy = m.jobs.some((j) => !['done', 'refused', 'cancelled'].includes(j.stage));
    const here = m.stage !== 'gone';
    const go = (o: Open) => { setOpen(o); if (o) window.scrollTo(0, 0); };
    const title = m.stage === 'use' ? (m.due === 'late' ? 'The service or test is late' : 'It can work') : m.stage === 'out' ? 'Do not use it' : m.stage === 'away' ? 'It is in the workshop' : 'It is not here any more';
    return (
        <CentreShell at="machines" title={m.name} frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/machines')}>Machines</Button>{m.may.keep && !m.lent && <Button quiet icon={Pencil} onClick={() => router.visit(`/centre/machines/${m.id}/edit`)}>Change</Button>}</div>
            <section className="hero grid gap-4 rounded-3xl p-5 lg:p-7">
                <div className="flex flex-wrap gap-2"><MachinePill m={m} />{here && (m.due === 'late' || m.due === 'soon') && <DuePill m={m} />}{m.radiation && <Pill area="control" icon={Zap}>X-rays</Pill>}{m.lent && <Pill area="centres" icon={Truck}>Belongs to {m.vendor?.name}</Pill>}</div>
                <div><h2 className="text-3xl break-words">{title}</h2>{m.stage === 'out' && <p className="mt-1 text-lg break-words">{[m.why, m.whyWords].filter(Boolean).join('. ')}, since {m.since}</p>}</div>
                {here && <div className="flex flex-wrap gap-2.5 max-sm:*:w-full">
                    {m.stage === 'use' && open !== 'stop' && <Button icon={CircleOff} className="min-h-14" onClick={() => go('stop')}>Stop it now</Button>}
                    {m.may.keep && !busy && m.vendor?.helps && open !== 'ask' && <Button quiet={m.stage === 'use'} icon={Wrench} className="min-h-14" onClick={() => go('ask')}>Ask for help</Button>}
                    {m.may.keep && m.stage === 'out' && !m.whyNotUse && open !== 'use' && <Button quiet icon={Check} className="min-h-14" onClick={() => go('use')}>It is safe again</Button>}
                    {m.may.keep && m.stage !== 'away' && !m.lent && open !== 'visit' && <Button quiet icon={BadgeCheck} className="min-h-14" onClick={() => go('visit')}>Somebody was here</Button>}
                </div>}
            </section>
            {open === 'stop' && <Stop m={m} onBack={() => setOpen('')} />}
            {open === 'use' && <div className="mt-4"><SayWhy label="Why is it safe again?" hint="For example: the plug was loose" button="Use it again" icon={Check} busy={false} onSend={(reason) => post(`${m.id}/use`, { reason }, () => setOpen(''))} onBack={() => setOpen('')} /></div>}
            {open === 'ask' && <Ask m={m} onBack={() => setOpen('')} />}
            {open === 'visit' && <Visit m={m} onBack={() => setOpen('')} />}
            {open === 'gone' && <Gone m={m} onBack={() => setOpen('')} />}
            {m.whyNotUse && <div className="mt-4"><Warn>{m.whyNotUse}</Warn></div>}
            {m.lent && m.loan && <LoanCard l={m.loan} side="centre" path="/centre/machines/loans"><Button quiet className="max-sm:w-full" onClick={() => router.visit(`/centre/machines/${m.loan!.for}`)}>Open your own machine</Button></LoanCard>}
            {running.map((j) => <Job key={j.id} j={j} may={m.may} open={open} setOpen={setOpen} />)}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card title="Facts">
                    <Pairs rows={[['Serial number', m.serial || 'Not written down'], ['Room', m.place], ['Here since', m.got && day(m.got)], ['Warranty', m.warranty && `${m.inWarranty ? 'Until' : 'Ended on'} ${day(m.warranty)}`], ['Next service', m.service ? `${day(m.service)}, then each ${m.serviceMonths} months` : 'No day set'], ['Next test', m.check && `${day(m.check)}, then each ${m.checkMonths} months`], ['Patient data inside', m.data ? 'Yes. Delete it before it leaves' : null], ['Who helps', m.vendor ? m.vendor.name : m.helper || 'Nobody yet']]} />
                    <div className="mt-4 flex flex-wrap gap-2.5 max-sm:*:w-full">
                        {m.setup && <Button quiet icon={FileCheck} onClick={() => router.visit(`/centre/store/orders/${m.setup!.order}/machines/${m.setup!.id}`)}>Certificate {m.setup.number}</Button>}
                        {m.vendor && <a href={`tel:${m.vendor.phone}`} className="inline-flex min-h-12 items-center justify-center gap-2 rounded-2xl border-[1.5px] border-line px-4 font-semibold"><Phone size={20} aria-hidden />Call {m.vendor.name}</a>}
                        {m.may.keep && !m.lent && !busy && open !== 'gone' && <Button quiet icon={LogOut} onClick={() => go('gone')}>It leaves the centre</Button>}
                    </div>
                </Card>
                <Card title="Its life" note="Lines are only added">
                    <ul className="grid gap-3">{m.lines.map((l) => <li key={l.id} className="break-words"><Pill area={lineArea[l.kind][0]}>{lineArea[l.kind][1]}</Pill><span className="mt-1 block">{l.words}</span><span className="text-mute">{l.by}, {l.at}</span></li>)}</ul>
                </Card>
            </div>
            {old.length > 0 && <Card title="Work before" className="mt-4"><ul className="grid gap-3">{old.map((j) => <li key={j.id} className="flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><span className="min-w-40 flex-1 break-words"><b>{kindTitle(j.kind)} {j.number}, {j.vendor}</b><span className="block text-mute">{j.words ?? j.reason ?? j.asked}</span></span><JobPill stage={j.stage} side="centre" />{j.stage === 'done' && <Button quiet className="!min-h-11" aria-label={`Open report ${j.number}`} onClick={() => router.visit(`/centre/machines/work/${j.id}`)}>Report</Button>}</li>)}</ul></Card>}
        </CentreShell>
    );
}
