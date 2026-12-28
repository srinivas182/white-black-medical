import { setupDone, setupHead, type SetupPage, type SetupStep } from '@bwm/domain/cell-setup';
import { router } from '@inertiajs/react';
import { ArrowLeft, Check, CircleAlert, Copy, FlaskConical, Hourglass, ListChecks, Server, User } from 'lucide-react';
import { useState } from 'react';
import { Chips, small, WordsForm } from '@/kit/special';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

const looks = { open: ['control', Hourglass, 'Open'], done: ['money', Check, 'Done'], stopped: ['day', CircleAlert, 'Stopped'], failed: ['support', CircleAlert, 'Failed'] } as const;

function Step({ s, n, cell, next }: { s: SetupStep; n: number; cell: string; next: boolean }) {
    const [asks, setAsks] = useState(false);
    const [area, icon, words] = looks[s.state];
    const done = s.state === 'done';
    return (
        <li data-area={area} className={`min-w-0 rounded-2xl border-[1.5px] p-4 ${next ? 'border-k bg-k-tint' : 'border-line'}`}>
            <div className="flex flex-wrap items-center gap-2"><span className="num grid size-9 shrink-0 place-items-center rounded-full bg-k-tint font-bold">{n}</span><b className="min-w-44 flex-1 font-head text-lg break-words">{s.title}</b><Pill area={area} icon={icon}>{words}</Pill></div>
            <p className="mt-2 flex items-center gap-1.5 text-mute">{s.who === 'person' ? <User size={18} aria-hidden /> : <Server size={18} aria-hidden />}{s.who === 'person' ? 'A person does it' : 'The program does it'}</p>
            {!done && <p className="mt-1">{s.todo}</p>}
            {s.words && <p className="mt-1 break-words"><b>{s.words}</b>{s.by && <span className="text-mute">. {s.by}, {s.at}</span>}</p>}
            {s.who === 'person' && (asks ? <WordsForm path={`/hq/cells/${cell}/setup`} label={done ? 'What is wrong?' : 'What was done, and where is it written?'} button={done ? 'Open it again' : 'Tick it'} more={{ step: s.key, done: !done }} onDone={() => setAsks(false)} />
                : <Button quiet className={`${small} mt-3`} aria-label={`${done ? 'Not right' : 'It is done'}: ${s.title}`} onClick={() => setAsks(true)}>{done ? 'Not right' : 'It is done'}</Button>)}
        </li>
    );
}

/** The way to a new cell: what the program did, and what people have ticked. */
export default function CellSetup({ page: p, ...frame }: HqFrame & { page: SetupPage }) {
    const [copied, setCopied] = useState(false);
    const head = setupHead(p.steps);
    const [all, people, program] = [setupDone(p.steps), setupDone(p.steps, 'person'), setupDone(p.steps, 'program')];
    const rows = (done: boolean) => p.steps.map((s, i) => ((s.state === 'done') === done ? <Step key={`${p.cell.name}-${s.key}`} s={s} n={i + 1} cell={p.cell.name} next={s.key === head.next} /> : null));
    return (
        <HqShell at="updates" title="Set up a cell" frame={frame}>
            <Button quiet icon={ArrowLeft} className="mb-3 !min-h-11" onClick={() => router.visit('/hq/cells')}>Cells</Button>
            {p.others.length > 1 && <div className="mb-4"><Chips label="Which cell?" options={p.others.map((o) => [o.name, o.title] as [string, string])} value={p.cell.name} onPick={(v) => router.visit(`/hq/cells/${v}/setup`)} /></div>}
            <section className="hero rounded-3xl p-5 lg:p-7"><p className="text-lg break-words">{p.cell.title}{p.cell.address && `, ${p.cell.address}`}</p><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p></section>
            <Tiles tiles={[
                { area: 'centres', icon: ListChecks, value: `${all[0]} of ${all[1]}`, label: 'Steps done' }, { area: 'day', icon: User, value: `${people[0]} of ${people[1]}`, label: 'By a person' },
                { area: 'store', icon: Server, value: `${program[0]} of ${program[1]}`, label: 'By the program', note: p.run ? `Last run ${p.run.at}` : p.cell.setup === null ? 'Not heard yet' : undefined },
                { area: 'money', icon: FlaskConical, value: p.try === null ? 'Never' : p.try.ok ? 'It worked' : 'It failed', label: 'Last try-out', note: p.try ? `${p.try.at}, ${p.try.seconds} s` : 'On a test system' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[2fr_1fr]">
                <Card title="The steps" note="In this order. The program can do its steps again without harm"><ol className="grid gap-3">{rows(false)}</ol>{all[0] > 0 && <details className={all[0] < all[1] ? 'mt-3' : ''} open={all[0] === all[1]}><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">{all[0]} {all[0] === 1 ? 'step is' : 'steps are'} done</summary><ol className="mt-2 grid gap-3">{rows(true)}</ol></details>}</Card>
                <div className="grid gap-4">
                    {p.command && <Card title="One command" note="On the new server, in the folder of the website"><code data-testid="setup-command" className="block rounded-xl bg-k-tint p-3 break-all">{p.command}</code><Button quiet icon={Copy} className="mt-3" onClick={() => void navigator.clipboard?.writeText(p.command!).then(() => setCopied(true))}>{copied ? 'Copied' : 'Copy'}</Button><p className="mt-3">Put your own phone and name in. If it stops, do what it says, and start the same command again.</p></Card>}
                    <Card title="What never happens here"><ul className="grid list-disc gap-2 pl-5"><li>No key and no password stands on this page or in a message.</li><li>The program rents nothing and pays nothing.</li><li>No real person comes into a second cell before there is one central list of people.</li></ul></Card>
                </div>
            </div>
        </HqShell>
    );
}
