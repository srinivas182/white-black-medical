import type { MoneyPage, Term } from '@bwm/domain/partners';
import { useForm } from '@inertiajs/react';
import { Banknote, Check, Clock, FileText, Target } from 'lucide-react';
import { useState } from 'react';
import { day, money } from '@/kit/money';
import { FeeLines, MonthChart, PartnerShell, TermCard, type PartnerFrame } from '@/kit/partners';
import { taken, WordsForm, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

function Answer({ t }: { t: Term }) {
    const form = useForm({ yes: true as boolean, fair: false as boolean });
    const [no, setNo] = useState(false);
    if (no) return <WordsForm path={`/partner/money/${t.id}`} name="why" label="What has to change?" button="Say no" more={{ yes: false }} onDone={() => setNo(false)} />;
    return (
        <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/partner/money/${t.id}`, { preserveScroll: true, onSuccess: (x) => { taken(x); } }); }}>
            <div><label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.fair} onChange={(e) => { form.setData('fair', e.target.checked); form.clearErrors('fair'); }} className="!size-6 !min-h-0 shrink-0" />We get this fee for the program only. We never give or take anything for sending patients</label>{wrong(form.errors.fair)}</div>
            <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={Check} disabled={form.processing}>Yes, we agree</Button><Button quiet onClick={() => setNo(true)}>No</Button></div>
        </form>
    );
}

export default function Money({ page: p, ...frame }: PartnerFrame & { page: MoneyPage }) {
    const now = p.terms.find((t) => t.state === 'yes' && t.from <= p.today);
    const shown = p.terms.filter((t) => t.state !== 'hq');
    const bank = p.papers.filter((x) => x.paid === null).reduce((a, x) => a + x.total, 0);
    return (
        <PartnerShell at="money" title="Money" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{frame.asks > 0 ? 'An agreement waits for your answer' : bank > 0 ? `${money(bank)} is on its way to you` : 'Nothing waits for you'}</h2><p className="mt-1 max-w-[62ch] text-lg">Your fee comes from us, after a centre has paid us. The centre does not pay more because of you.</p></section>
            <Tiles tiles={[{ area: 'money', icon: Banknote, value: money(Math.max(0, p.open.total)), label: 'For the next paper' }, { area: 'day', icon: Clock, value: money(p.open.waits), label: 'Centre has not paid yet' }, { area: 'centres', icon: FileText, value: money(bank), label: 'Written, not paid' }, { area: 'support', icon: Check, value: money(p.paid), label: 'Paid to you' }]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="store" title="What we agreed" note={now ? undefined : 'Nothing counts yet'}>{shown.length === 0 ? <p>We have not written anything yet.</p> : <ul className="grid gap-3">{shown.map((t) => <TermCard key={t.id} t={t}>{t.state === 'partner' && !frame.partner.ended && <Answer t={t} />}</TermCard>)}</ul>}</Card>
                <div className="grid gap-4">
                    <Card area="money" title="For the next paper" note={p.open.total < 0 ? 'Below zero: it comes off the next one' : undefined}>{p.open.ready.length === 0 ? <p className="flex gap-2"><Target aria-hidden className="shrink-0" />Nothing yet. A line comes when a centre has paid.</p> : <><FeeLines lines={p.open.ready} caption="For the next paper" /><p className="mt-2 flex justify-between"><b>Together</b><b className="num text-xl">{money(p.open.total)}</b></p></>}</Card>
                    <MonthChart title="Written for you" note="Last 6 months" name="Fees" m={p.months} format={(c) => money(c)} />
                </div>
            </div>
            <Card area="centres" title="Papers" note="Send us your own invoice with this number. We pay by bank" className="mt-4">{p.papers.length === 0 ? <p>No paper yet.</p> : <ul className="grid gap-3 lg:grid-cols-2">{p.papers.map((x) => <li key={x.id} data-testid="paper" className="rounded-2xl border-[1.5px] border-line p-3.5"><div className="mb-2 flex flex-wrap items-center justify-between gap-2"><b className="font-head text-lg">Paper {x.number}, {day(x.on)}</b>{x.paid ? <Pill area="money" icon={Check}>Paid on {day(x.paid)}</Pill> : <Pill area="day" icon={Clock}>Not paid yet</Pill>}</div><FeeLines lines={x.lines} caption={`Paper ${x.number}`} /><p className="mt-2 flex justify-between"><b>Together</b><b className="num text-xl">{money(x.total)}</b></p></li>)}</ul>}</Card>
        </PartnerShell>
    );
}
