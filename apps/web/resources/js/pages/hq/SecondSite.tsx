import { aimMinutes, siteCheck, siteHead, siteSteps, span, type SecondSitePage, type SiteLook } from '@bwm/domain/second-site';
import { router, useForm } from '@inertiajs/react';
import { Check, CircleAlert, Clock, Copy, ListChecks, Printer, RefreshCw, Siren, Timer, X } from 'lucide-react';
import { useState } from 'react';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import { Chips, small, taken, todayHere, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

const kinds = { first: 'First day', planned: 'In order', forced: 'After a failure', again: 'Went on' } as const;
const days = (n: number | null) => (n === null ? 'Never' : n === 0 ? 'Today' : `${n} ${n === 1 ? 'day' : 'days'} ago`);

function Command({ text }: { text: string }) {
    const [copied, setCopied] = useState(false);
    return (
        <div className="mt-2 flex flex-wrap items-center gap-2.5"><code className="min-w-0 max-sm:w-full sm:flex-1 rounded-xl bg-k-tint p-3 text-base break-words">{text}</code>
            <Button quiet icon={copied ? Check : Copy} className={`${small} print:hidden`} aria-label={`${copied ? 'Copied' : 'Copy'}: ${text}`} onClick={() => { void navigator.clipboard.writeText(text).then(() => setCopied(true), () => setCopied(false)); }}>{copied ? 'Copied' : 'Copy'}</Button></div>
    );
}

function Look({ l }: { l: SiteLook }) {
    return (
        <li className={`rounded-2xl border-[1.5px] p-3 ${l.ok ? 'border-line' : 'border-warn bg-[#fffaf0]'}`}><div className="flex items-start gap-2.5">{l.ok ? <Check className="mt-1 shrink-0 text-good" size={20} aria-label="Yes" /> : <CircleAlert className="mt-1 shrink-0 text-warn" size={20} aria-label="No" />}
            <div className="min-w-0"><b>{siteCheck(l.key).title}</b><span className="block break-words text-mute">{l.words}</span>{!l.ok && <p className="mt-1">{siteCheck(l.key).todo}{l.hard && <b> Without it nobody can switch.</b>}</p>}</div></div></li>
    );
}

function Practised({ onDone }: { onDone: () => void }) {
    const form = useForm({ day: todayHere(), minutes: '', lost: '', ok: null as boolean | null, real: null as boolean | null, words: '', key: crypto.randomUUID() });
    const { data, errors } = form;
    const set = (k: keyof typeof data, v: string | boolean) => { form.setData(k, v as never); form.clearErrors(k); };
    return (
        <form noValidate className="mb-4 grid gap-3.5 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post('/hq/second-site/practice', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Chips label="Where was it?" options={[['yes', 'At the hosting'], ['no', 'On one computer']]} value={data.real === null ? null : data.real ? 'yes' : 'no'} onPick={(v) => set('real', v === 'yes')} />{wrong(errors.real)}
            <Chips label="Did it work?" options={[['yes', 'Yes'], ['no', 'No']]} value={data.ok === null ? null : data.ok ? 'yes' : 'no'} onPick={(v) => set('ok', v === 'yes')} />{wrong(errors.ok)}
            <div className="grid gap-3.5 sm:grid-cols-3">
                <Field label="Day" htmlFor="site-day" error={errors.day}><input id="site-day" type="date" max={todayHere()} value={data.day} onChange={(e) => set('day', e.target.value)} /></Field>
                <Field label="Minutes until people could work" htmlFor="site-minutes" error={errors.minutes}><input id="site-minutes" inputMode="decimal" value={data.minutes} onChange={(e) => set('minutes', e.target.value.replace(',', '.'))} /></Field>
                <Field label="Missing lines, if counted" htmlFor="site-lost" error={errors.lost}><input id="site-lost" inputMode="numeric" value={data.lost} onChange={(e) => set('lost', e.target.value)} /></Field>
            </div>
            <Field label="What went well, and what did not?" htmlFor="site-words" error={errors.words}><textarea id="site-words" rows={3} maxLength={300} value={data.words} onChange={(e) => set('words', e.target.value)} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

/** Could the second site take over, when was it practised, and what has to be done. Nothing here starts a switch. */
export default function SecondSite({ page: p, ...frame }: HqFrame & { page: SecondSitePage }) {
    const [writing, setWriting] = useState(false);
    const head = siteHead(p);
    const looks = p.pair?.looks ?? [];
    const bad = looks.filter((l) => !l.ok);
    const fine = looks.length - bad.length;
    const last = p.practices.find((x) => x.real && x.ok) ?? p.practices.find((x) => x.ok);
    const drawn = p.practices.filter((x) => x.ok && x.real).slice(0, 8).reverse();
    const minutes = [{ name: 'Minutes', values: drawn.map((x) => Math.round((x.seconds / 60) * 10) / 10) }];
    return (
        <HqShell at="site" title="Second site" frame={frame}>
            <section data-area={head.state === 'good' ? 'money' : head.state === 'bad' ? 'store' : 'day'} className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{head.title}</h2><p className="mt-1 text-lg">{head.note}</p></div>
                <Button quiet icon={Printer} className="min-h-14 max-sm:w-full print:hidden" onClick={() => window.print()}>Print the steps</Button>
            </section>
            <Tiles tiles={[
                { area: 'centres', icon: ListChecks, value: p.pair && looks.length ? `${fine} of ${looks.length}` : 'None yet', label: 'Things that are fine', note: p.pair?.heard ? `Heard ${p.pair.heard}` : undefined },
                { area: 'support', icon: RefreshCw, value: p.pair?.behind == null ? 'Not known' : p.pair.behind === 0 ? 'Nothing' : span(p.pair.behind), label: 'Behind the first site', note: 'So much could be lost' },
                { area: last && last.seconds > aimMinutes * 60 ? 'day' : 'money', icon: Timer, value: last ? span(last.seconds) : 'Never', label: 'Last practice', note: last ? `${last.real ? 'At the hosting' : 'Only on one computer'}. The aim is ${aimMinutes} min` : `The aim is ${aimMinutes} min` },
                { area: 'store', icon: Siren, value: days(p.reachedAgo), label: 'A test alarm was answered', note: p.duty.first ? `Now ${p.duty.first}${p.duty.second ? `, then ${p.duty.second}` : ', nobody after that'}` : 'Nobody is on call this week' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]">
                <div className="grid min-w-0 gap-4">
                    <Card title="When this site does not work" note="Two people, in this order. Print it: when you need it, this page is gone too">
                        <ol className="grid gap-3">{siteSteps.map((s, i) => (
                            <li key={s.title} className="flex gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><span className="num grid size-9 shrink-0 place-items-center rounded-full bg-k-tint font-bold" aria-hidden>{i + 1}</span><div className="min-w-0 flex-1"><b className="font-head text-lg">{s.title}</b><p>{s.text}</p>{s.command && <Command text={s.command} />}</div></li>
                        ))}</ol>
                    </Card>
                    {drawn.length > 0 && <ChartCard title="How long the practices took" note={`At the hosting, minutes until people could work. The aim is ${aimMinutes}`} first="Day" labels={drawn.map((x, i) => `${day(x.day).replace(/ \d{4}$/, '')}${drawn.findIndex((y) => y.day === x.day) === i ? '' : ` (${i + 1})`}`)} series={minutes} format={(n) => `${n} min`}><ColumnChart label="How long the practices took" labels={drawn.map((x, i) => `${day(x.day).replace(/ \d{4}$/, '')}${drawn.findIndex((y) => y.day === x.day) === i ? '' : ` (${i + 1})`}`)} series={minutes} format={(n) => `${n} min`} /></ChartCard>}
                    <Card title="Practices" note="At the hosting each 90 days, in a quiet hour" action={!writing && p.may && <Button icon={Clock} className={`${small} print:hidden`} onClick={() => setWriting(true)}>Write one down</Button>}>
                        {writing && <Practised onDone={() => setWriting(false)} />}
                        <List rows={p.practices} id={(x) => `${x.day}-${x.seconds}-${x.words}`} caption="Practices" empty="Nobody has practised it yet. A second site that was never tried is only a hope." columns={[
                            { title: 'Day', cell: (x) => <><b>{day(x.day)}</b><span className="block text-base text-mute">{x.words}. {x.by}</span></> },
                            { title: 'Where', cell: (x) => (x.real ? 'At the hosting' : 'One computer') }, { title: 'It worked', cell: (x) => <Pill area={x.ok ? 'money' : 'store'} icon={x.ok ? Check : X}>{x.ok ? 'Yes' : 'No'}</Pill> },
                            { title: 'Time', right: true, cell: (x) => span(x.seconds) }, { title: 'Missing', right: true, cell: (x) => x.lost ?? 'Not counted' },
                        ]} />
                    </Card>
                </div>
                <div className="grid min-w-0 gap-4 print:hidden">
                    {looks.length > 0 && <Card title="Could it take over now?" note="It asks itself each minute">
                        {bad.length > 0 && <ul className="grid gap-2.5">{bad.map((l) => <Look key={l.key} l={l} />)}</ul>}
                        {fine > 0 && <details className={bad.length ? 'mt-3' : ''} open={bad.length === 0}><summary className="min-h-11 cursor-pointer py-2 font-semibold">{fine} fine</summary><ul className="mt-1 grid gap-2.5">{looks.filter((l) => l.ok).map((l) => <Look key={l.key} l={l} />)}</ul></details>}
                    </Card>}
                    {p.pair === null && <Card title="What the hosting has to supply"><ul className="grid list-disc gap-2 pl-5"><li>A second place in the same country, with its own power and network.</li><li>A copy of the database that follows all the time.</li><li>A copy of the papers and pictures.</li><li>One address that goes to the site which says yes at /writes.</li><li>A way to turn the first site off from outside.</li></ul></Card>}
                    <Card title="Who has worked when">{p.terms.length === 0 ? <p>Nothing yet. It begins when the second site answers for the first time.</p> : <ul className="grid gap-2.5">{p.terms.map((t) => <li key={t.term} className="rounded-2xl border-[1.5px] border-line p-3"><b>Site {t.site}, from {t.at}</b><span className="block text-mute">{kinds[t.kind]}. {t.by}</span><span className="block break-words">{t.why}</span></li>)}</ul>}</Card>
                    <Card title="What never happens"><ul className="grid list-disc gap-2 pl-5"><li>No page and no single person starts a switch. It is a command on the second site, with two codes.</li><li>A site that comes back does not write before it has asked the other one. When nobody answers, it stands still.</li><li>One thing the program cannot know: if the first site is really off. So a person says it, with a name.</li><li>The old site does not go on by itself. It is built new, and then it follows.</li></ul><Button quiet className={`${small} mt-3`} onClick={() => router.visit('/hq/on-call')}>Who is on call</Button></Card>
                </div>
            </div>
        </HqShell>
    );
}
