import { moveWords, type BookPage } from '@bwm/domain/shelf';
import { router } from '@inertiajs/react';
import { BookLock, CalendarCheck, PenLine, Printer, Signature } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Back, when } from '@/kit/shelf';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field } from '@/kit/ui';

const monthWords = (m: string) => new Date(`${m}-15T12:00:00Z`).toLocaleDateString('en-GB', { month: 'long', year: 'numeric', timeZone: 'UTC' });

export default function ControlledBook({ book: b, ...frame }: CentreFrame & { book: BookPage }) {
    const go = (item: string, month: string) => router.get('/centre/shelf/book', { item, month }, { preserveScroll: true });
    const i = b.item;
    const after = b.lines.at(-1)?.balance ?? b.before;
    return (
        <CentreShell at="shelf" title="Controlled medicines" frame={frame}>
            <Back />
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7 print:hidden"><div className="min-w-60 flex-1"><h2 className="text-3xl">{i ? `${i.now} ${i.unit} must be here` : 'The book is empty'}</h2><p className="mt-1 text-lg">{i ? 'Print each month, sign it, and file it. Keep it for five years after the last line.' : 'Schedule 6 comes into it by itself. For schedule 5 you choose.'}</p></div>{i && <Button icon={Printer} className="min-h-14 max-sm:w-full" onClick={() => window.print()}>Print this month</Button>}</section>
            {i && <>
                <div className="mt-4 grid gap-4 sm:grid-cols-2 print:hidden"><Field label="Medicine" htmlFor="which"><select id="which" value={i.id} onChange={(e) => go(e.target.value, b.month)}>{b.items.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</select></Field><Field label="Month" htmlFor="month"><select id="month" value={b.month} onChange={(e) => go(i.id, e.target.value)}>{b.months.map((m) => <option key={m} value={m}>{monthWords(m)}</option>)}</select></Field></div>
                <div className="print:hidden"><Tiles tiles={[{ area: 'control', icon: BookLock, value: String(after), label: 'At the end' }, { area: 'centres', icon: PenLine, value: String(b.lines.length), label: 'Lines' }, { area: b.lines.some((l) => !l.second) ? 'store' : 'money', icon: Signature, value: String(b.lines.filter((l) => !l.second).length), label: 'Without a second name' }, { area: 'day', icon: CalendarCheck, value: String(b.quarters[0]?.balance ?? 0), label: 'Last quarter day', note: b.quarters[0] && day(b.quarters[0].day) }]} /></div>
                <Card className="mt-4 print:border-0 print:p-0">
                    <h2 className="text-xl break-words">{frame.centre.name}: {i.name}, schedule {i.schedule}</h2>
                    <p className="mb-3">{monthWords(b.month)}. At the start: <b>{b.before} {i.unit}</b></p>
                    {b.lines.length === 0 ? <p>No line in this month.</p> : <ol className="grid gap-2.5 print:gap-0">{b.lines.map((l) => (
                        <li key={l.id} className="grid gap-x-4 gap-y-1 rounded-2xl border-[1.5px] border-line p-3.5 sm:grid-cols-[1fr_auto] print:break-inside-avoid print:rounded-none print:border-0 print:border-b print:p-1.5">
                            <div className="min-w-0"><p className="break-words"><b>{when(l.at)}: {moveWords[l.kind].toLowerCase()}</b>{l.patient && `, ${l.patient}`}{l.address && `, ${l.address}`}</p><p className="text-mute break-words">{l.words && `${l.words}. `}{l.prescriber && `Prescribed by ${l.prescriber}. `}Batch {l.batch}. {l.by}{l.second ? ` and ${l.second}` : ', no second name yet'}</p></div>
                            <p className="sm:text-right"><b className="num text-lg">{l.amount > 0 ? '+' : '−'}{Math.abs(l.amount)}</b> <span className="text-mute">({l.inWords})</span><span className="block">Left: <b>{l.balance}</b></span></p>
                        </li>
                    ))}</ol>}
                    <p className="mt-3 text-lg">At the end: <b>{after} {i.unit}</b></p>
                    <div className="mt-14 hidden gap-10 print:grid print:grid-cols-2"><p className="border-t border-ink pt-1.5">Name, signature and date</p><p className="border-t border-ink pt-1.5">Counted together with</p></div>
                </Card>
                <Card title="Balance on the quarter days" note="The law asks for the last day of March, June, September and December." className="mt-4"><dl className="grid gap-1.5">{b.quarters.map((q) => <div key={q.day} className="flex justify-between gap-4 border-b border-line py-2 last:border-0"><dt>{day(q.day)}</dt><dd className="num font-bold">{q.balance} {i.unit}</dd></div>)}</dl></Card>
            </>}
        </CentreShell>
    );
}
