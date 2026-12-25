import { lightPercent, type HelpNumbers } from '@bwm/domain/ai-note';
import { router } from '@inertiajs/react';
import { Clock, NotebookPen, Pencil, PlugZap, TriangleAlert } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import type { CentreFrame } from '@/kit/page';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

/** Is the computer a help, or more work? Numbers only, no patient and no words. */
export default function NoteHelp({ all, ready, practice, numbers: n, weeks, ends, ways, mayConnect, ...frame }: CentreFrame & HelpNumbers & { mayConnect: boolean }) {
    const series = [{ name: 'Light changes', values: weeks.light }, { name: 'More changes', values: weeks.more }];
    const head = n.light === null ? 'No signed draft yet' : `${n.light} of 10 notes needed only light changes`;
    return (
        <CentreShell at="patients" title="Drafts by the computer" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{head}</h2><p className="mt-1 text-lg">{n.light === null ? 'Open the story of a patient and tap "Speak, and get a draft".' : !n.enough ? `Only ${n.signed} ${n.signed === 1 ? 'note' : 'notes'} so far. Too few to judge.` : n.light >= n.goal ? `The goal is ${n.goal} of 10. It is a real help.` : `The goal is ${n.goal} of 10. Until then it may cost more time than it saves.`}</p>{practice && <p className="mt-2"><Pill area="day">Practice service, nothing here is real</Pill></p>}</div>
                <Button quiet icon={NotebookPen} className="max-sm:w-full" onClick={() => router.visit('/centre/patients')}>Patients</Button>
            </section>
            {!ready && <section data-area="day" className="mt-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#fff1cf] p-4 sm:p-5"><PlugZap aria-hidden className="shrink-0" /><p className="min-w-60 flex-1"><b>No service is connected.</b> Notes are typed.</p>{mayConnect && <Button quiet onClick={() => router.visit('/centre/settings')}>Settings</Button>}</section>}
            <Tiles tiles={[
                { area: 'day', icon: NotebookPen, value: String(n.signed), label: 'Signed drafts', note: all ? 'Everybody, 8 weeks' : 'Yours, 8 weeks' }, { area: 'control', icon: Pencil, value: n.changed === null ? 'None' : `${n.changed}%`, label: 'Words changed', note: `Usual. Up to ${lightPercent}% is light` },
                { area: 'store', icon: TriangleAlert, value: n.flagged === null ? 'None' : `${n.flagged}%`, label: 'Lines with a warning', note: 'Found before you read' }, { area: 'centres', icon: Clock, value: n.took === null ? 'None' : `${n.took} s`, label: 'Usual wait' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="Signed drafts" note="Per week" first="Week" labels={weeks.labels} series={series} className="lg:col-span-2"><ColumnChart label="Signed drafts per week" labels={weeks.labels} series={series} /></ChartCard>
                <Card title="What became of them">{ends.length ? <BarList rows={ends} /> : <p>It starts with the first draft.</p>}</Card>
                <Card title="How people used it">{ways.length ? <BarList rows={ways} /> : <p>It starts with the first draft.</p>}</Card>
            </div>
            <p className="mt-4 rounded-3xl bg-[#e8ecff] p-4">Few changes can also mean that nobody looked. Read some signed notes together, once a month.</p>
        </CentreShell>
    );
}
