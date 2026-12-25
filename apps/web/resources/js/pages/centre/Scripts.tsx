import { signedWords, stateWords, type ScriptsPage, type ScriptState } from '@bwm/domain/script';
import { router } from '@inertiajs/react';
import { FilePlus2, FileText, Hourglass, MessageCircleQuestion, PackageCheck, Search } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { chip } from '@/kit/passport';
import { Answer, StatePill } from '@/kit/scripts';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Notice, type Message } from '@/kit/ui';

export default function Scripts({ scripts, more, numbers, states, weeks, questions, mayWrite, ...frame }: CentreFrame & ScriptsPage) {
    const [message, setMessage] = useState<Message | null>(null);
    const [only, setOnly] = useState<ScriptState | 'all'>('all');
    const [find, setFind] = useState('');
    const words = find.toLowerCase().split(/\s+/).filter(Boolean);
    const rows = scripts.filter((s) => (only === 'all' || s.state === only) && words.every((w) => `${s.patient} ${s.what} ${s.number} ${s.by}`.toLowerCase().includes(w)));
    const first = questions[0];
    return (
        <CentreShell at="scripts" title="Prescriptions" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{first ? `${first.pharmacist} asks something` : numbers.open ? `${numbers.open} not collected yet` : 'Everything is collected'}</h2><p className="mt-1 text-lg">{first ? 'A patient may be waiting at the pharmacy.' : numbers.open ? 'Written in the last 30 days. Maybe a call helps.' : 'Prescriptions of the last 30 days.'}</p></div>
                {mayWrite && <Button icon={FilePlus2} className="min-h-14 max-sm:w-full lg:text-xl" onClick={() => router.visit('/centre/patients')}>Choose a patient</Button>}
            </section>
            <div className="mt-4"><Notice message={message} /></div>
            <Tiles tiles={[
                { area: 'centres', icon: FileText, value: String(numbers.month), label: 'Written', note: 'Last 30 days' }, { area: 'day', icon: Hourglass, value: String(numbers.open), label: 'Not collected' },
                { area: 'money', icon: PackageCheck, value: numbers.collected === null ? 'None' : `${numbers.collected}%`, label: 'Collected', note: 'All or a part' }, { area: 'support', icon: MessageCircleQuestion, value: String(numbers.asks), label: 'Questions' },
            ]} />
            {questions.length > 0 && <Card area="day" title="Questions of pharmacies" className="mt-4"><ul className="grid gap-5 lg:grid-cols-2">{questions.map((q) => <li key={q.id} className="min-w-0"><p className="mb-1 flex flex-wrap items-center gap-2"><Button quiet className="!min-h-11 !px-3.5 !text-base" onClick={() => router.visit(`/centre/scripts/${q.script}`)}>Prescription {q.number}, {q.patient}</Button></p><Answer q={q} mayWrite={mayWrite} onDone={(m) => { setMessage(m); window.scrollTo(0, 0); router.reload(); }} /></li>)}</ul></Card>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="Written per week" note="Last 8 weeks" labels={weeks.labels} series={[{ name: 'Prescriptions', values: weeks.written }]}><ColumnChart label="Prescriptions per week" labels={weeks.labels} series={[{ name: 'Prescriptions', values: weeks.written }]} /></ChartCard>
                <Card title="What happened with them" note="Last 30 days">{numbers.month ? <BarList rows={(Object.keys(stateWords) as ScriptState[]).filter((k) => states[k]).map((k) => ({ name: stateWords[k], value: states[k] ?? 0 }))} /> : <p>It starts with the first prescription.</p>}</Card>
            </div>
            <Card title="All prescriptions" note={more ? 'The newest 200' : undefined} className="mt-4">
                <div className="mb-4 grid gap-3"><div className="max-w-md"><Field label="Find" htmlFor="find"><span className="relative block"><Search size={20} aria-hidden className="absolute top-1/2 left-3.5 -translate-y-1/2" /><input id="find" type="search" autoComplete="off" className="!pl-11" value={find} onChange={(e) => setFind(e.target.value)} placeholder="Patient or medicine" /></span></Field></div>
                    <div role="group" aria-label="Which ones" className="flex flex-wrap gap-2">{(['all', ...Object.keys(stateWords)] as (ScriptState | 'all')[]).map((k) => <button key={k} type="button" aria-pressed={only === k} onClick={() => setOnly(k)} className={chip(only === k)}>{k === 'all' ? 'All' : stateWords[k]}</button>)}</div></div>
                <List rows={rows} id={(s) => s.id} caption="Prescriptions" empty={scripts.length ? 'Nothing fits. Take a word away.' : 'No prescription yet. A doctor writes one from the story of a patient.'} columns={[
                    { title: 'Patient', cell: (s) => <span><b className="font-head text-lg break-words">{s.patient}</b><span className="block text-mute break-words">Number {s.number}, {day(s.day)}, {s.by}</span></span> },
                    { title: 'Medicine', cell: (s) => <span className="break-words">{s.what}</span> },
                    { title: 'State', cell: (s) => <span className="grid justify-items-start gap-1"><StatePill state={s.state} /><span className="text-mute">{signedWords[s.signed]}</span></span> },
                    { title: '', right: true, cell: (s) => <Button quiet className="!min-h-11" aria-label={`Open prescription ${s.number}`} onClick={() => router.visit(`/centre/scripts/${s.id}`)}>Open</Button> },
                ]} />
            </Card>
        </CentreShell>
    );
}
