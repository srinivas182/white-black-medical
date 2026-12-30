import { groups, type FileAsk, type LocalLabPage } from '@bwm/domain/local-lab';
import type { AskColumns } from '@bwm/domain/matching';
import { router } from '@inertiajs/react';
import { ArrowLeft, CalendarDays, FileUp, Hourglass, Link2, Tags, TestTubes, UserRoundCheck } from 'lucide-react';
import { useState } from 'react';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { CentreShell } from '@/kit/CentreShell';
import { FileRow, LinkForm, ReadFile } from '@/kit/localLab';
import type { CentreFrame } from '@/kit/page';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

export default function LocalLab({ page: p, columns, ask, ...frame }: CentreFrame & { page: LocalLabPage; columns: AskColumns | null; ask: FileAsk[] | null }) {
    const [open, setOpen] = useState('');
    const g = groups(p);
    const look = p.files.reduce((n, f) => n + f.look, 0);
    const series = [{ name: 'Doctor can read it', values: p.weeks.out }, { name: 'Still missing', values: p.weeks.open }];
    return (
        <CentreShell at="tests" title="Names and other laboratories" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/tests')}>Tests</Button>{p.may.month && <Button quiet icon={CalendarDays} onClick={() => router.visit(`/centre/tests/local/month?month=${p.month}`)}>One month on paper</Button>}</div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{p.waits ? `${p.waits} ${p.waits === 1 ? 'result waits' : 'results wait'} for a second person` : g.open.length && p.names.length ? `${g.open.length} ${g.open.length === 1 ? 'test has' : 'tests have'} no common name yet` : 'Everything is in order'}</h2><p className="mt-1 max-w-[62ch] text-lg">One test, many names. Say once what is the same, and read results of other laboratories from a file.</p></div>{p.waits > 0 && p.reads && <Button icon={UserRoundCheck} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/centre/collect')}>Compare and release</Button>}</section>
            <Tiles tiles={[{ area: 'centres', icon: Tags, value: `${p.tests.length - g.open.length} of ${p.tests.length}`, label: 'Tests with a common name' }, { area: 'money', icon: FileUp, value: String(p.files.reduce((n, f) => n + f.taken, 0)), label: 'Results from files', note: `${p.files.length} ${p.files.length === 1 ? 'file' : 'files'}` }, { area: 'support', icon: Hourglass, value: String(p.missing), label: 'Results missing', note: 'from other laboratories' }, { area: 'day', icon: TestTubes, value: String(look), label: 'Needed a look', note: 'in these files' }]} />
            {p.reads && p.may.read && <Card area="money" title="Read a file" note="Every result still goes to a second person, who has the paper in the hand" className="mt-4"><ReadFile p={p} columns={columns} ask={ask} /></Card>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                {p.reads && <Card area="setup" title="Files of before" note="The last 20">{p.files.length ? <ul className="grid gap-2.5">{p.files.map((f) => <FileRow key={f.id} f={f} />)}</ul> : <p>No file yet. Ask your laboratory if it can send results as a list. Until then you type them from the paper.</p>}</Card>}
                <ChartCard title="Results of other laboratories" note="By the week in which the tube arrived there" labels={p.weeks.labels} first="Week of" series={series}><ColumnChart labels={p.weeks.labels} series={series} label={`${p.weeks.out.reduce((a, b) => a + b, 0)} came in eight weeks, ${p.weeks.open.reduce((a, b) => a + b, 0)} are missing.`} /></ChartCard>
            </div>
            <Card area="centres" title="Which tests are the same?" note={`The common names were read by somebody who works in a laboratory in ${p.country}`} className="mt-4">
                {p.names.length === 0 ? <p>There are no common names for {p.country} yet. HQ writes them, and a person from a laboratory reads them. Your tests work without them.</p> : <>
                    {g.open.length > 0 && <><h3 className="mb-2 text-lg">Without a common name</h3><ul className="grid items-start gap-2.5 lg:grid-cols-2">{g.open.map((t) => <li key={t.id} data-testid="open" className="rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-center gap-2"><p className="min-w-0 flex-1 basis-40 break-words"><b className="font-head text-lg">{t.name}</b><span className="block text-mute">{t.lab}</span></p>{t.maybe && <Pill area="day">{`Perhaps ${p.names.find((n) => n.id === t.maybe)?.title ?? ''}`}</Pill>}{p.may.link && open !== t.id && <Button quiet icon={Link2} className={small} aria-label={`Say what ${t.name} of ${t.lab} is`} onClick={() => setOpen(t.id)}>Say what it is</Button>}</div>{open === t.id && <LinkForm t={t} p={p} onDone={() => setOpen('')} />}</li>)}</ul></>}
                    {g.named.length > 0 && <><h3 className="mt-4 mb-2 text-lg">With a common name</h3><ul className="grid items-start gap-2.5 lg:grid-cols-2">{g.named.map((n) => <li key={n.id} data-testid="named" className="rounded-2xl border-[1.5px] border-line p-3.5"><b className="font-head text-lg break-words">{n.title}</b>{n.names.length > 0 && <p className="text-mute break-words">{n.names.join(', ')}</p>}
                        <ul className="mt-2 grid gap-2">{n.tests.map((t) => <li key={t.id} className="flex flex-wrap items-center justify-between gap-2 border-t border-line pt-2"><span className="min-w-0 break-words">{t.name}<span className="block text-mute">{t.lab}{t.own && ', our own'}</span></span>{p.may.link && <Button quiet className={small} aria-label={`${t.name} of ${t.lab} is not ${n.title}`} onClick={() => router.post(`/centre/tests/local/link/${t.id}`, { name: null }, { preserveScroll: true })}>Not the same</Button>}</li>)}</ul></li>)}</ul></>}
                </>}
            </Card>
        </CentreShell>
    );
}
