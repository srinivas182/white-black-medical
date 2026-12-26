import type { MoneyCheckPage, MoneyItem, MoneyPart } from '@bwm/domain/finance';
import { router } from '@inertiajs/react';
import { ArrowRight, CalendarCheck, CircleAlert, Download, Eye, Printer, Scale, ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { FinanceShell, MonthPick } from '@/kit/finance';
import { day, money } from '@/kit/money';
import { ExactRow, Few, StateBox, stateWord } from '@/kit/moneycheck';
import type { CentreFrame } from '@/kit/page';
import { small, WordsForm } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card } from '@/kit/ui';

const rand = (v: number) => money(Math.round(v * 100));

function Item({ item: i, month }: { item: MoneyItem; month: string }) {
    const [asking, setAsking] = useState(false);
    const about = `${i.title}, ${day(i.day)}`;
    return (
        <li className={`rounded-2xl border-[1.5px] border-line p-3.5 ${i.answer ? 'bg-k-tint' : ''}`}>
            <div className="flex flex-wrap items-start justify-between gap-x-4 gap-y-1"><b className="min-w-48 flex-1 font-head text-lg break-words">{i.title}</b>{i.cents !== 0 && <b className="num whitespace-nowrap text-xl">{money(i.cents)}</b>}</div>
            <p className="text-mute">{day(i.day)}{i.name && `, ${i.name}`}</p>
            <p className="mt-1">{i.text}</p>
            {i.answer ? (
                <div className="mt-2 flex flex-wrap items-center gap-3"><Eye size={20} aria-hidden className="shrink-0" /><span className="min-w-40 flex-1 break-words">{i.answer.words}<span className="block text-mute">{i.answer.by}, {day(i.answer.day)}</span></span><Button quiet className={small} aria-label={`Open again: ${about}`} onClick={() => router.post(`/centre/finance/check/${i.answer!.id}/back`, {}, { preserveScroll: true })}>Open again</Button></div>
            ) : (
                <>
                    <p className="mt-2 flex gap-2 font-semibold"><ArrowRight size={20} aria-hidden className="mt-0.5 shrink-0" />{i.next}</p>
                    {asking ? <WordsForm path={`/centre/finance/check?month=${month}`} label="What did you find?" button="Write it down" more={{ target: i.target }} onDone={() => setAsking(false)} /> : (
                        <div className="mt-3 flex flex-wrap items-center gap-2.5">
                            {i.path && <Button className={small} aria-label={`Go there: ${about}`} onClick={() => router.visit(i.path!)}>Go there</Button>}
                            {i.mayAnswer && <Button quiet className={small} aria-label={`I looked at it: ${about}`} onClick={() => setAsking(true)}>I looked at it</Button>}
                            {i.own && <span className="text-mute">You wrote this down, so somebody else looks at it.</span>}
                        </div>
                    )}
                </>
            )}
        </li>
    );
}

function Part({ part: p, month }: { part: MoneyPart; month: string }) {
    const list = [...p.items].sort((a, b) => Number(a.answer !== null) - Number(b.answer !== null));
    const head = <><StateBox state={p.state} /><span className="min-w-0 flex-1"><b className="block font-head text-lg">{p.title}</b><span className="block text-mute">{p.what}</span></span><b className="shrink-0 whitespace-nowrap">{stateWord(p)}</b></>;
    if (list.length === 0) return <li className="flex min-h-16 items-center gap-3 rounded-2xl border-[1.5px] border-line p-3">{head}</li>;
    return (
        <li className="rounded-2xl border-[1.5px] border-line"><details open={p.state !== 'ok'}>
            <summary className="flex min-h-16 cursor-pointer items-center gap-3 rounded-2xl p-3">{head}</summary>
            <div className="px-3 pb-3"><Few rows={list} label={p.title}>{(i) => <Item key={i.target} item={i} month={month} />}</Few>{p.more > 0 && <p className="mt-2.5 font-semibold">And {p.more} more, together {money(p.moreCents)}. They come up when these are finished.</p>}</div>
        </details></li>
    );
}

export default function FinanceCheck({ check: c, ...frame }: CentreFrame & { check: MoneyCheckPage }) {
    const used = c.ways.filter((w) => w.cents !== 0 || w.seen !== 0);
    const all = c.ways.reduce((a, w) => a + w.cents, 0);
    const seen = c.ways.reduce((a, w) => a + w.seen, 0);
    const wrongSums = c.sums.filter((s) => s.wrong > 0).length;
    const series = [{ name: 'Seen', values: used.map((w) => w.seen / 100) }, { name: 'Not yet', values: used.map((w) => Math.max(0, w.cents - w.seen) / 100) }];
    return (
        <FinanceShell at="check" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1">
                    <p className="text-lg">{c.title}, until {day(c.until)}</p>
                    <h2 className="text-3xl lg:text-5xl">{c.open === 0 ? 'All money fits' : c.open === 1 ? 'One thing does not fit' : `${c.open} things do not fit`}</h2>
                    <p className="mt-1 text-lg">{c.open === 0 ? 'Cash, bank, money back and vendors.' : 'Each one has a next step. It goes away when it is solved.'}</p>
                </div>
                <div className="max-sm:w-full"><MonthPick month={c.month} months={c.months} path="/centre/finance/check" /></div>
            </section>
            <Tiles tiles={[
                { area: c.open === 0 ? 'money' : 'store', icon: c.open === 0 ? ShieldCheck : CircleAlert, value: String(c.open), label: 'Open', note: c.open === 0 ? 'Nothing is left to do' : 'With a next step' },
                { area: 'day', icon: Scale, value: money(c.amount), label: 'To look at', note: 'All open amounts together' },
                { area: 'centres', icon: Eye, value: all === 0 ? 'None' : `${Math.floor((seen * 100) / all)}%`, label: 'Of the money is seen', note: 'Counted, or on the bank statement' },
                { area: 'support', icon: CalendarCheck, value: `${Math.min(c.exact.inRow, c.exact.goal)} of ${c.exact.goal}`, label: 'Days with exact cash', note: 'One after the other' },
            ]} />
            <div className="mt-4 grid items-start gap-4 xl:grid-cols-[1.6fr_1fr]">
                <Card title="What we looked at" note="Open ones first need you, not the program"><ul className="grid gap-2.5">{c.parts.map((p) => <Part key={`${c.month}${p.key}`} part={p} month={c.month} />)}</ul></Card>
                <div className="grid gap-4">
                    <Card title="Exact cash" note="Every drawer had what should be in it"><ExactRow exact={c.exact} /></Card>
                    {used.length > 0 && <ChartCard title="Written down and seen" note="Cash is seen when the drawer is finished" first="Way" labels={used.map((w) => w.name)} series={series} format={rand}><ColumnChart label="Money seen and not seen yet per way" labels={used.map((w) => w.name.replace('Bank transfer', 'Transfer').replace('Medical aid', 'Aid'))} series={series} format={rand} /></ChartCard>}
                    <Card title="We calculate twice" note={wrongSums === 0 ? 'Every sum is right' : 'Call our help'}><ul className="grid gap-2">{c.sums.map((s) => <li key={s.title} className="flex items-start gap-3 border-b border-line pb-2 last:border-0"><StateBox state={s.wrong === 0 ? 'ok' : 'wrong'} /><span className="min-w-0 flex-1">{s.title}<span className="block text-mute">{s.wrong === 0 ? `${s.n} looked at` : `${s.wrong} of ${s.n} are wrong`}</span></span></li>)}</ul></Card>
                    <Card title="For the accountant" note="Without names of patients"><div className="flex flex-wrap gap-2.5"><Button icon={Printer} className="max-sm:w-full" onClick={() => router.visit(`/centre/finance/check/paper?month=${c.month}`)}>Print the list</Button><a href={`/centre/finance/check/file?month=${c.month}`} className="inline-flex min-h-12 items-center justify-center gap-2 rounded-2xl bg-k-tint px-5 font-head text-[1.05rem] font-bold text-k-ink max-sm:w-full"><Download size={20} aria-hidden />As a file</a></div></Card>
                </div>
            </div>
            <p className="mt-5 text-mute">We only compare what was written down with what was counted and what the bank says. We never move money, and we are not connected to your bank.</p>
        </FinanceShell>
    );
}
