import type { AskColumns } from '@bwm/domain/matching';
import { pairSays, type LabTrialPage, type NameAsk, type PairState } from '@bwm/domain/lab-trial';
import { router } from '@inertiajs/react';
import { CircleCheckBig, FileUp, ListChecks, PenLine, Printer, Scale, ShieldAlert } from 'lucide-react';
import { useState } from 'react';
import { BarList } from '@/kit/charts';
import { CentreShell } from '@/kit/CentreShell';
import { when } from '@/kit/lab';
import { Begin, DaysChart, EndIt, OneTest, Pair, ReadList } from '@/kit/labTrial';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { chip } from '@/kit/passport';
import { small, WordsForm } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card } from '@/kit/ui';

/** Before a laboratory leaves its old system: does every result say the same in both? */
export default function LabTrial({ page: p, columns, ask, ...frame }: CentreFrame & { page: LabTrialPage; columns: AskColumns | null; ask: NameAsk[] | null }) {
    const [only, setOnly] = useState<'open' | 'all' | PairState>('open');
    const [open, setOpen] = useState('');
    const [reading, setReading] = useState(columns !== null || ask !== null);
    const [stopping, setStopping] = useState(false);
    const [again, setAgain] = useState(false);
    const h = p.trial;
    const live = h !== null && !h.ended && !h.stopped;
    const sum = (f: (t: LabTrialPage['tests'][number]) => number) => p.tests.reduce((n, t) => n + f(t), 0);
    const [both, same, care, left] = [sum((t) => t.both), sum((t) => t.same + t.round + t.within), sum((t) => t.care), sum((t) => t.open)];
    const signed = p.tests.filter((t) => t.state === 'signed').length;
    const rows = p.rows.filter((r) => only === 'all' || (only === 'open' ? r.open : r.state === only));
    const title = !h ? 'Is our program as good as your old one?' : h.stopped ? 'It was stopped' : h.ended ? 'Our program leads now' : care ? `${care} ${care === 1 ? 'result' : 'results'} could change the care` : signed === p.tests.length ? 'Every test is signed' : h.day === 0 ? `It begins on ${day(h.from)}` : h.over ? 'The two weeks are over' : `Day ${h.day} of ${h.days}`;
    return (
        <CentreShell at="labTrial" title="Old and new lab" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{title}</h2>
                    <p className="mt-1 text-lg break-words">{!h ? 'Work in both systems for two weeks. We compare every result, and quality signs test by test.' : h.stopped ? `${h.stopped.by}, ${when(h.stopped.at)}: ${h.stopped.why}. What was not signed stays with ${h.system}.` : h.ended ? `Finished by ${h.ended.by}, ${when(h.ended.at)}.` : `${h.system} leads until a test is signed. No doctor and no patient gets it from here before.`}</p></div>
                {h && <div className="flex flex-wrap gap-2.5 max-sm:w-full max-sm:*:flex-1">{live && p.may.work && !reading && <Button icon={FileUp} onClick={() => setReading(true)}>Read a list</Button>}<Button quiet icon={Printer} onClick={() => router.visit(`/centre/lab-trial/${h.id}/paper`)}>Paper</Button>{p.may.joint && <Button quiet icon={Scale} onClick={() => router.visit('/centre/switching')}>With claims</Button>}</div>}
            </section>
            {!h && <Card area="day" title="Begin" className="mt-4">{p.may.keep ? <Begin p={p} /> : <p>Whoever looks after the laboratory begins it.</p>}</Card>}
            {h && <>
                {live && reading && <Card area="day" title="Read a list" className="mt-4"><ReadList p={p} columns={columns} ask={ask} onDone={() => setReading(false)} /></Card>}
                <Tiles tiles={[{ area: 'centres', icon: ListChecks, value: String(both), label: 'Compared', note: `${p.tests.length} ${p.tests.length === 1 ? 'test' : 'tests'}` }, { area: 'money', icon: CircleCheckBig, value: both ? `${Math.floor(100 * same / both)}%` : 'None yet', label: 'Say the same', note: `${same} of ${both}` }, { area: 'support', icon: ShieldAlert, value: String(left), label: 'Not settled', note: care ? `${care} could change the care` : undefined }, { area: 'day', icon: PenLine, value: `${signed} of ${p.tests.length}`, label: 'Signed' }]} />
                {live && signed === p.tests.length && p.may.keep && <EndIt />}
                <Card title="Results" note="What could change the care stands first. A tube has its number here, never a name" className="mt-4">
                    <div role="group" aria-label="Which ones" className="mb-3 flex flex-wrap gap-2">{([['open', 'Not settled'], ['all', 'All'], ...(['differs', 'ours', 'theirs', 'within', 'round', 'same'] as PairState[]).map((k) => [k, pairSays[k].words])] as [typeof only, string][]).map(([k, w]) => <button key={k} type="button" aria-pressed={only === k} className={chip(only === k)} onClick={() => setOnly(k)}>{w}</button>)}</div>
                    {!p.values && <p className="mb-3">You see which ones differ. The values are only for people who work with results.</p>}
                    {rows.length === 0 ? <p className="rounded-2xl bg-k-tint p-4">{only === 'open' ? (both ? 'Everything is settled. Good.' : 'Nothing to compare yet. Type results on the list of the laboratory, and then read the list of the other system.') : 'None here.'}</p>
                        : <ul aria-label="Results to compare" tabIndex={0} className={`grid items-start gap-2.5 lg:grid-cols-2 ${open ? '' : 'max-h-[46rem] overflow-y-auto'}`}>{rows.map((r) => <Pair key={r.id} r={r} p={p} open={open === r.id} onOpen={setOpen} />)}</ul>}
                    {p.rows.length >= p.most && <p className="mt-2 text-mute">The first {p.most} stand here. The numbers count all.</p>}
                </Card>
                <Card area="setup" title="Each test" note={`At least ${h.least} results of each, as your laboratory wants it`} className="mt-4"><ul className="grid items-start gap-2.5 lg:grid-cols-2">{p.tests.map((t) => <OneTest key={t.id} t={t} p={p} h={h} />)}</ul></Card>
                <div className="mt-4 grid items-start gap-4 lg:grid-cols-2"><DaysChart days={p.days} />
                    <Card title="How many say the same" note="Of 100 results in both systems">{both ? <BarList max={100} rows={p.tests.filter((t) => t.percent !== null).map((t) => ({ name: t.name, value: t.percent ?? 0, note: `${t.both} compared` }))} format={(v) => `${v}%`} /> : <p>Nothing was compared yet.</p>}</Card></div>
                {live && p.may.keep && (stopping ? <Card title="Stop it" note="What is not signed stays with the other system" className="mt-4"><WordsForm path="/centre/lab-trial/stop" name="words" label="Why do you stop?" button="Stop it" onDone={() => setStopping(false)} /></Card> : <div className="mt-4"><Button quiet className={small} onClick={() => setStopping(true)}>Stop before the end</Button></div>)}
                {!live && p.may.keep && p.choice.length > 0 && <Card area="day" title="Begin again" note="For other tests, or once more" className="mt-4">{again ? <Begin p={p} onDone={() => setAgain(false)} /> : <Button quiet onClick={() => setAgain(true)}>Begin</Button>}</Card>}
            </>}
        </CentreShell>
    );
}
