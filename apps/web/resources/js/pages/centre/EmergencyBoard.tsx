import { sortColours } from '@bwm/design';
import { boardTitle, freeBays, mixUps, over, unsorted, waitOrder, type EmergencyBoard as Board } from '@bwm/domain/emergency-board';
import { spell } from '@bwm/domain/first-hour';
import { router } from '@inertiajs/react';
import { BedDouble, Monitor, Palette, Plus, Settings2, Siren, Timer, TriangleAlert, Users } from 'lucide-react';
import { FreshLine } from '@/kit/beds';
import { NotTheAlarm } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { FirstDaysButton } from '@/kit/firstdays';
import { BarList } from '@/kit/charts';
import { BoardCard, Bays, Colour } from '@/kit/emergency';
import { List } from '@/kit/List';
import type { CentreFrame } from '@/kit/page';
import { Tiles } from '@/kit/Tiles';
import { Button, Card } from '@/kit/ui';
import { useLive } from '@/kit/useLive';

/** The emergency department on one page. People give the colours, and the hospital has written what they mean. */
export default function EmergencyBoard({ board: b, ...frame }: CentreFrame & { board: Board }) {
    const { stale } = useLive('board', b, 10);
    const head = boardTitle(b);
    const waits = waitOrder(b.rows.filter((r) => !r.doctor));
    const seen = waitOrder(b.rows.filter((r) => r.doctor));
    const warn = mixUps(b.rows);
    const past = b.past.colours;
    const bays = b.bays.filter((x) => !x.many).length;
    return (
        <CentreShell at="firstHour" title="Emergency board" frame={frame}>
            <div className="mb-4"><NotTheAlarm /></div>
            <section data-area={head.state === 'bad' ? 'store' : head.state === 'look' ? 'day' : 'money'} className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p><FreshLine at={b.at.slice(11)} stale={stale} /></div><Button icon={Plus} className="min-h-16 text-xl max-sm:w-full" onClick={() => router.visit('/centre/first-hour?come=1')}>Somebody has come</Button></section>
            <Tiles tiles={[
                { area: 'centres', icon: Users, value: String(b.rows.length), label: 'Here now', note: b.coming ? `${b.coming} on the way` : undefined }, { area: 'day', icon: Palette, value: b.form ? String(waits.filter(unsorted).length) : 'Not used', label: 'Without a colour' },
                { area: 'store', icon: TriangleAlert, value: b.form ? String(waits.filter(over).length) : 'Not used', label: 'A time is over', note: 'By your signed minutes' }, { area: 'money', icon: BedDouble, value: bays ? `${freeBays(b)} of ${bays}` : 'None', label: 'Bays are free' },
            ]} />
            {warn.length > 0 && <div role="alert" className="mt-4 grid gap-1 rounded-2xl bg-[#fff1cf] p-4 text-lg">{warn.map((w) => <p key={w}><b>Careful.</b> {w}</p>)}</div>}
            {waits.length > 0 && <Card area="store" title="Wait for a doctor" note={b.form ? 'Without a colour first, then in the order of your hospital' : 'Who came first stands first'} className="mt-4"><ol className="grid items-start gap-3 lg:grid-cols-2">{waits.map((r) => <BoardCard key={r.id} b={b} r={r} />)}</ol></Card>}
            {b.bays.length > 0 && <Card area="centres" title="Bays" note="Who is where now" className="mt-4"><Bays bays={b.bays} rows={b.rows} /></Card>}
            {seen.length > 0 && <Card area="money" title="A doctor is there" className="mt-4"><ol className="grid items-start gap-3 lg:grid-cols-2">{seen.map((r) => <BoardCard key={r.id} b={b} r={r} />)}</ol></Card>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="control" title="Minutes until a doctor was there" note="The middle of 30 days, from the door">{past.some((c) => c.middle !== null) ? <BarList rows={past.filter((c) => c.middle !== null).map((c) => ({ name: c.name, value: c.middle!, note: `${c.many} ${c.many === 1 ? 'patient' : 'patients'}` }))} format={(n) => `${n} min`} /> : <p>Nobody yet.</p>}
                    <p className="mt-3 text-mute">{b.past.sorted === null ? 'No colour was given yet.' : `Until somebody gave a colour: ${spell(b.past.sorted)}.`} A short time alone does not say that care was good.</p></Card>
                <Card area="centres" title="Inside the time of your hospital" note="30 days. Only patients with a time, and a doctor who came"><List rows={past} id={(c) => `${c.colour}-${c.name}`} caption="Colours" empty="Nobody yet." columns={[
                    { title: 'Colour', cell: (c) => <span className="inline-flex items-center gap-2"><span aria-hidden className="size-4 shrink-0 rounded-full border border-ink" style={{ background: sortColours[c.colour].back }} /><b className="break-words">{c.name}</b></span> }, { title: 'Patients', right: true, cell: (c) => c.many }, { title: 'In time', right: true, cell: (c) => (c.timed ? `${c.inTime} of ${c.timed}` : 'No time') }]} /></Card>
            </div>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                {b.form && <Card area="setup" title="What the colours mean here" note="Written by your hospital, signed by a doctor"><ul className="grid gap-2.5">{b.form.lines.map((l, i) => <li key={l.key} className="flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-line pb-2.5 last:border-0"><Colour place={i} name={l.name} colour={l.colour} /><span className="min-w-40 flex-1 break-words">{l.help}<span className="block text-mute">{[l.minutes !== null && (l.minutes === 0 ? 'A doctor at once' : `A doctor in ${l.minutes} min`), l.again !== null && `look again each ${l.again} min`].filter(Boolean).join(', ') || 'No time'}</span></span></li>)}</ul></Card>}
                <Card area="control" title="More"><div className="flex flex-wrap gap-2.5"><Button quiet icon={Monitor} className="max-sm:w-full" onClick={() => router.visit('/centre/emergency-board/wall')}>For the screen on the wall</Button><Button quiet icon={Timer} className="max-sm:w-full" onClick={() => router.visit('/centre/first-hour')}>First hour</Button><FirstDaysButton to="emergency" className="max-sm:w-full" />{b.setup && <Button quiet icon={Settings2} className="max-sm:w-full" onClick={() => router.visit('/centre/emergency-board/setup')}>Colours and bays</Button>}</div>
                    <p className="mt-3 flex items-start gap-2"><Siren size={20} aria-hidden className="mt-1 shrink-0" />The board makes no sound and calls nobody. Whoever gets worse needs your eyes, not this page.</p></Card>
            </div>
        </CentreShell>
    );
}
