import { statementWords, type Statement as Sheet } from '@bwm/domain/finance';
import { router } from '@inertiajs/react';
import { ArrowLeft, Check, HandCoins, MessageCircleQuestion, Printer } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { Sums } from '@/kit/finance';
import { List } from '@/kit/List';
import { OwnLogo, type OwnLook } from '@/kit/look';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { WordsForm } from '@/kit/special';
import { Button, Card, Pill } from '@/kit/ui';

interface Props extends CentreFrame { statement: Sheet & { newest: boolean }; mine: boolean; paperLook: OwnLook }

export default function Statement({ statement: s, mine, paperLook, ...frame }: Props) {
    const [asking, setAsking] = useState(false);
    const b = s.body;
    const waits = mine && s.newest && s.state !== 'agreed';
    const rows = b.lines.map((l, i) => ({ ...l, id: String(i) }));
    return (
        <CentreShell at={mine ? 'share' : 'finance'} title={mine ? 'My share' : 'Finance'} frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit(mine ? '/centre/my-share' : `/centre/finance/doctors?month=${s.month}`)}>Back</Button><Button quiet icon={Printer} onClick={() => window.print()}>Print or save as PDF</Button></div>
            <header className="mb-5 hidden border-b-2 border-ink pb-4 print:block"><OwnLogo logo={paperLook.logo} className="mb-2 h-14 max-w-64 !p-0" /><p className="font-head text-2xl font-bold">{frame.centre.name}</p></header>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><p className="text-lg break-words">{s.doctor}, {s.title}{s.version > 1 && `, statement ${s.version}`}</p><h2 className="num text-5xl">{money(b.total)}</h2><p className="mt-2 flex flex-wrap items-center gap-2"><Pill area={s.state === 'asked' ? 'store' : s.state === 'agreed' ? 'money' : 'day'}>{s.paid ? `Paid on ${day(s.paid)}` : mine && s.state === 'sent' ? 'Waits for you' : statementWords[s.state]}</Pill>Made on {day(s.made)}</p></div>
                {waits && !asking && <div className="flex flex-wrap gap-2.5 max-sm:w-full max-sm:*:flex-auto print:hidden"><Button icon={Check} className="min-h-14" onClick={() => router.post(`/centre/statements/${s.id}/answer`, { yes: true }, { preserveScroll: true })}>Yes, this is right</Button><Button quiet icon={MessageCircleQuestion} className="min-h-14" onClick={() => setAsking(true)}>I have a question</Button></div>}
            </section>
            {!s.newest && <p className="mt-4 rounded-2xl bg-[#fff1cf] p-4 font-semibold">There is a newer statement for this month.</p>}
            {waits && asking && <WordsForm path={`/centre/statements/${s.id}/answer`} name="words" label="What do you want to know? No names of patients" button="Send the question" more={{ yes: false }} onDone={() => setAsking(false)} />}
            {s.answer && <p className="mt-4 rounded-2xl bg-k-tint p-4 break-words"><b>{mine ? 'You asked' : `${s.doctor} asked`}{s.answered && ` on ${day(s.answered)}`}:</b> {s.answer}</p>}
            <div className="mt-4 grid items-start gap-4 2xl:grid-cols-[1fr_1.7fr] print:block print:*:mb-4">
                <Card title="In short"><Sums rows={[['Shares from the lines', b.shares], ...(b.fixed !== 0 ? [[b.fixed > 0 ? 'Fixed amount for the month' : 'For rooms and help', b.fixed] as [string, number]] : []), ...b.extras.map((x): [string, number] => [x.words, x.cents])]} total={['Share', b.total]} />
                    <h3 className="mt-5 mb-1 flex items-center gap-2 text-lg"><HandCoins size={20} aria-hidden />What is agreed</h3>{b.terms.map((t) => <p key={t} className="break-words">{t}</p>)}
                    <p className="mt-3 text-mute">Worked out on {money(b.base)}{b.vat ? ', after VAT was taken off' : ''}. Whole cents. The centre pays from its own bank. This is no payslip and no tax invoice.</p></Card>
                <Card title="Line by line" note={`${rows.length} ${rows.length === 1 ? 'line' : 'lines'}, without names of patients`}>
                    <List rows={rows} id={(l) => l.id} caption="Lines of the statement" empty="No bills or payments in this month." columns={[
                        { title: 'Bill', cell: (l) => <span><b>Bill {l.number}</b><span className="block break-words text-mute">{l.what}</span></span> },
                        { title: 'Day', cell: (l) => <span className="whitespace-nowrap">{day(l.day)}{l.credit && <span className="block text-mute">Taken back</span>}</span> },
                        { title: 'Amount', right: true, cell: (l) => <span className="whitespace-nowrap">{money(l.base)}</span> },
                        { title: 'Share', right: true, cell: (l) => <b className="whitespace-nowrap">{money(l.share)}</b> },
                    ]} />
                </Card>
            </div>
        </CentreShell>
    );
}
