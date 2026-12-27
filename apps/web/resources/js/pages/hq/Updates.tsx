import { router } from '@inertiajs/react';
import { Boxes, Check, CircleDashed, Rocket, Stethoscope, Undo2, Users, X } from 'lucide-react';
import { useState } from 'react';
import { BarList } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';
import { HealthPill, UpdatePill, Waves, type UpdateLine } from '@/kit/updates';

interface Release { id: number; cell: string; version: string; step: 'before' | 'after' | 'back'; ok: boolean; at: string; checks: { title: string; ok: boolean; note: string }[] }
interface Props extends HqFrame { updates: UpdateLine[]; numbers: { out: number; ready: number; back: number; volunteers: number }; paces: { name: string; value: number }[]; program: { cell: string; version: string }; releases: Release[] }
const steps = { before: 'Before the update', after: 'Does it work?', back: 'After going back' };

export default function Updates({ updates, numbers: n, paces, program, releases, ...frame }: Props) {
    const [open, setOpen] = useState<number | null>(releases[0]?.id ?? null);
    const [busy, setBusy] = useState(false);
    const looks = updates.find((u) => ['paused', 'back'].includes(u.state)) ?? updates.find((u) => u.state === 'running') ?? updates.find((u) => u.state === 'ready');
    return (
        <HqShell at="updates" title="Updates" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{frame.openUpdates > 0 ? `${frame.openUpdates} ${frame.openUpdates === 1 ? 'update needs' : 'updates need'} you` : n.out > 0 ? `${n.out} on ${n.out === 1 ? 'its' : 'their'} way` : n.ready > 0 ? `${n.ready} ready to start` : 'Everything is up to date'}</h2><p className="mt-1 text-lg">A few centres first, then more. What makes errors goes back by itself.</p></div>
                {looks && <Button icon={Rocket} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/hq/updates/${looks.key}`)}>Open {looks.title}</Button>}
            </section>
            <Tiles tiles={[
                { area: 'money', icon: Rocket, value: String(n.out), label: 'On their way' }, { area: 'centres', icon: CircleDashed, value: String(n.ready), label: 'Ready to start' },
                { area: 'store', icon: Undo2, value: String(n.back), label: 'Taken back', note: 'Last 12 months' }, { area: 'support', icon: Users, value: String(n.volunteers), label: 'Want to be first', note: 'Centres that said so' },
            ]} />
            <Card title="New functions" note="Each one can be turned off without a new program" className="mt-4">
                <ul className="grid gap-3 lg:grid-cols-2">{updates.map((u) => (
                    <li key={u.key} data-area="money" className="rounded-2xl border-[1.5px] border-line p-4"><div className="mb-2 flex flex-wrap gap-1.5"><UpdatePill u={u} /><HealthPill u={u} /></div><h3 className="text-xl break-words">{u.title}</h3><p className="mb-3 text-mute break-words">{u.words}</p>{!['ready', 'back'].includes(u.state) && <Waves u={u} />}{u.why && <p className="mt-2 break-words">{u.why}</p>}<div className="mt-3 flex flex-wrap items-center justify-between gap-3"><span className="num">{u.has} of {u.of} centres</span><Button quiet className="!min-h-11" aria-label={`Open ${u.title}, details`} onClick={() => router.visit(`/hq/updates/${u.key}`)}>Open</Button></div></li>
                ))}</ul>
            </Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[2fr_1fr]">
                <Card title="The program" note={`Cell ${program.cell}, version ${program.version}. All centres of a cell share it.`} action={<div className="flex flex-wrap justify-end gap-2"><Button quiet icon={Boxes} className="!min-h-11" onClick={() => router.visit('/hq/cells')}>All cells</Button><Button quiet icon={Stethoscope} className="!min-h-11" disabled={busy} onClick={() => router.post('/hq/updates/check', {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setOpen(null); } })}>Check</Button></div>}>
                    {releases.length === 0 ? <p>No check yet. Tap Check to see if everything works.</p> : <ul className="grid gap-2.5">{releases.map((r, i) => { const shown = (open ?? releases[0]?.id) === r.id; return (
                        <li key={r.id} className="rounded-2xl border-[1.5px] border-line p-3.5"><button type="button" aria-expanded={shown} onClick={() => setOpen(shown ? -1 : r.id)} className="flex min-h-11 w-full flex-wrap items-center gap-x-3 gap-y-1 text-left"><Pill area={r.ok ? 'money' : 'store'} icon={r.ok ? Check : X}>{r.ok ? 'All fine' : 'Not fine'}</Pill><b className="font-head">{steps[r.step]}</b><span className="text-mute">{r.version}, {r.at}{i === 0 && ', newest'}</span></button>
                            {shown && <ul className="mt-2 grid gap-1.5 border-t border-line pt-3">{r.checks.map((c) => <li key={c.title} className="flex gap-2.5">{c.ok ? <Check size={20} aria-label="Fine" className="mt-0.5 shrink-0 text-good" /> : <X size={20} aria-label="Not fine" className="mt-0.5 shrink-0 text-bad" />}<span className="min-w-0 break-words">{c.title}<span className="block text-mute">{c.note}</span></span></li>)}</ul>}</li>
                    ); })}</ul>}
                </Card>
                <Card title="When centres want new things" note="They choose it under Settings"><BarList rows={paces} /></Card>
            </div>
        </HqShell>
    );
}
