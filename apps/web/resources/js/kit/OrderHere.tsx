import { addLine, orderLine, type StoryOrders } from '@bwm/domain/follow';
import { AlarmClockCheck, Check, ScanLine, TestTubes } from 'lucide-react';
import { useState } from 'react';
import { Remember } from './follow';
import { day } from './money';
import { OrderForm, PictureForm } from './orders';
import { Button } from './ui';

type Tab = '' | 'tests' | 'picture' | 'later';

/** Tests, pictures and what has to be done later, while the note is open. Each one counts at once and becomes a line in the note. */
export function OrderHere({ patient, o, reason, plan, onPlan, today }: { patient: string; o: StoryOrders; /** Why the person came. */ reason: string; plan: string; onPlan: (text: string) => void; today: string }) {
    const [tab, setTab] = useState<Tab>('');
    const [made, setMade] = useState<string[]>([]);
    const add = (line: string) => { onPlan(addLine(plan, line)); setMade((m) => [...m, line]); setTab(''); };
    const quiet = { reason: reason.replace(/\s+/g, ' ').trim().slice(0, 300), onDone: (kind: 'tests' | 'picture', what: string[], number: number) => add(orderLine(kind, what, number)) };
    const tabs = [...(o.tests ? [['tests', 'Order tests', TestTubes] as const] : []), ...(o.exams ? [['picture', 'Order a picture', ScanLine] as const] : []), ['later', 'Do not forget', AlarmClockCheck] as const];
    return (
        <section aria-label="Order and remember" data-area="setup" className="grid gap-3 rounded-3xl bg-k-tint p-3.5">
            <div className="flex flex-wrap gap-2.5 max-sm:*:w-full">{tabs.map(([k, w, Icon]) => <Button key={k} quiet={tab !== k} icon={Icon} aria-expanded={tab === k} onClick={() => setTab(tab === k ? '' : k)}>{w}</Button>)}</div>
            <div role="status" className="empty:hidden">{made.length > 0 && <ul className="grid gap-1.5">{made.map((m) => <li key={m} className="flex items-start gap-2 font-semibold"><Check size={20} aria-hidden className="mt-0.5 shrink-0" /><span className="min-w-0 break-words">{m}</span></li>)}</ul>}</div>
            {tab !== '' && <div className="rounded-2xl bg-white p-3.5">
                {tab === 'tests' && o.tests && (o.tests.tests.length ? <OrderForm f={{ patient: { id: patient }, inApp: o.inApp, ...o.tests }} often={o.tests.often} quiet={quiet} /> : <p><b>The list of tests is empty.</b> The owner, a practice manager or the laboratory fills it in under Tests.</p>)}
                {tab === 'picture' && o.exams && (o.exams.length ? <PictureForm f={{ patient: { id: patient }, exams: o.exams, may: { self: true } }} quiet={quiet} /> : <p><b>The list of pictures is empty.</b> Somebody has to write down first what your machines can do.</p>)}
                {tab === 'later' && <Remember patient={patient} people={o.people} me={o.me} today={today} onDone={(title, due, who) => add(`To do until ${day(due)}, ${who}: ${title}`)} />}
            </div>}
        </section>
    );
}
