import { newKey } from '@bwm/domain/bill';
import { theatreHead, theatreLook, theatreSides, theatreStep, type TheatreBoard, type TheatreSide } from '@bwm/domain/theatre';
import { router, useForm } from '@inertiajs/react';
import { Activity, CalendarDays, CalendarRange, FileText, ListChecks, Moon, NotebookPen, Plus, ScanSearch, Siren, SquareCheckBig, TestTubes, UserRoundX } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { FirstDaysButton } from '@/kit/firstdays';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { useLive } from '@/kit/useLive';

function Add({ b, onDone }: { b: TheatreBoard; onDone: () => void }) {
    const form = useForm({ from: '', who: '', what: '', side: '' as TheatreSide | '', waits: null as boolean | null, urgent: '', day: '', time: '', surgeon: b.surgeons.some((s) => s.id === b.me) ? b.me : '', key: newKey() });
    const errors = form.errors as Record<string, string | undefined>;
    const set = (more: Partial<typeof form.data>) => { form.setData((d) => ({ ...d, ...more })); form.clearErrors(); };
    return (
        <Card area="centres" title="Add an operation" className="mb-4">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, at: d.day && d.time ? `${d.day} ${d.time}` : null }) as never); form.post('/centre/theatre'); }}>
                <Field label="Who?" unit="prepared at home, in hospital, or in the emergency department" htmlFor="t-who" error={errors.who}><select id="t-who" value={form.data.who} onChange={(e) => { const w = b.who.find((x) => x.id === e.target.value); set({ who: e.target.value, from: w?.from ?? '', ...(w?.what ? { what: w.what } : {}) }); }}><option value="">Choose a person</option>{b.who.map((w) => <option key={w.id} value={w.id}>{w.name}, {w.about}</option>)}</select></Field>
                <Field label="Which operation?" unit="in words that the patient understands too" htmlFor="t-what" error={errors.what}><input id="t-what" maxLength={200} autoComplete="off" value={form.data.what} onChange={(e) => set({ what: e.target.value })} /></Field>
                <Chips label="Which side?" about="Side" options={Object.entries(theatreSides) as [TheatreSide, string][]} value={form.data.side} onPick={(side) => set({ side })} error={errors.side} />
                <Chips label="Can it wait?" about="Can it wait" options={[['yes', 'Yes, it is planned'], ['no', 'No, it is an emergency']]} value={form.data.waits === null ? '' : form.data.waits ? 'yes' : 'no'} onPick={(v) => set({ waits: v === 'yes' })} error={errors.waits} />
                {form.data.waits === false && <Field label="Why can it not wait?" htmlFor="t-urgent" error={errors.urgent}><input id="t-urgent" maxLength={200} autoComplete="off" value={form.data.urgent} onChange={(e) => set({ urgent: e.target.value })} /></Field>}
                <Field label="Who operates?" htmlFor="t-surgeon" error={errors.surgeon}><select id="t-surgeon" value={form.data.surgeon} onChange={(e) => set({ surgeon: e.target.value })}><option value="">Choose a person</option>{b.surgeons.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</select></Field>
                {form.data.from !== 'operation' && <div className="grid gap-3 sm:grid-cols-2"><Field label="Day" unit="can stay empty" htmlFor="t-day" error={errors.at}><input id="t-day" type="date" min={b.today} value={form.data.day} onChange={(e) => set({ day: e.target.value })} /></Field><Field label="Time" unit="can stay empty" htmlFor="t-time"><input id="t-time" type="time" value={form.data.time} onChange={(e) => set({ time: e.target.value })} /></Field></div>}
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="min-h-14 flex-1" disabled={form.processing}>Put it on the list</Button></div>
            </form>
        </Card>
    );
}

type Show = 'today' | 'next' | 'mine';

/** Every operation from the yes to the signed note. */
export default function Theatre({ board: b, ...frame }: CentreFrame & { board: TheatreBoard }) {
    const [adds, setAdds] = useState(false);
    const [show, setShow] = useState<Show>('today');
    const { stale } = useLive('board', b, 30);
    const head = theatreHead(b);
    const rows = b.rows.filter((r) => (show === 'mine' ? r.mine : show === 'today' ? r.day <= b.today : r.day > b.today));
    const [full, part] = [b.chart.full, b.chart.part].map((v) => v.reduce((n, x) => n + x, 0)) as [number, number];
    const series = [{ name: 'All three in time', values: b.chart.full }, { name: 'One late or left out', values: b.chart.part }];
    return (
        <CentreShell at="theatre" title="Theatre" frame={frame}>
            {stale && <p role="alert" className="mb-3 font-semibold text-bad">Nothing new comes in. Look at your internet.</p>}
            {adds ? <Add b={b} onDone={() => setAdds(false)} /> : <section data-area={head.state === 'bad' ? 'store' : head.state === 'look' ? 'day' : 'money'} className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p></div>{b.can.add && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => setAdds(true)}>Add an operation</Button>}</section>}
            {!b.hasCheck && <p className="mt-4 rounded-2xl bg-[#fff1cf] p-4"><b>Your hospital has not signed its safety check yet.</b> Until then use your paper. No line comes from us.</p>}
            <Tiles tiles={[{ area: 'centres', icon: CalendarDays, value: String(b.rows.filter((r) => r.day === b.today).length), label: 'Today' }, { area: 'store', icon: UserRoundX, value: String(b.rows.filter((r) => r.day <= b.today && theatreStep(r) === 'said').length), label: 'Without a yes' }, { area: 'support', icon: NotebookPen, value: String(b.rows.filter((r) => theatreStep(r) === 'note').length), label: 'Notes not signed' }, { area: 'money', icon: SquareCheckBig, value: full + part === 0 ? '–' : `${full} of ${full + part}`, label: 'All checks in time', note: '14 days' }]} />
            <div className="mt-4"><Chips label="Show" options={[['today', 'Until today'], ['next', 'Next days'], ['mine', 'Mine']] as [Show, string][]} value={show} onPick={setShow} /></div>
            <Card title="Operations" className="mt-4"><List rows={rows} id={(r) => r.id} caption="Operations" empty="None here." columns={[
                { title: 'Patient', cell: (r) => <span className="break-words"><b className="font-head text-lg">{r.name}</b>{r.urgent && <span className="ml-2 inline-block"><Pill area="store" icon={Siren}>Emergency</Pill></span>}<span className="block text-mute">{r.number === null ? 'No file yet' : `File ${r.number}`}, {r.surgeon}</span></span> },
                { title: 'Operation', cell: (r) => <span className="break-words">{r.what}<b className="block">{theatreSides[r.side]}</b></span> },
                { title: 'Begins', cell: (r) => <b>{r.at ? (r.day === b.today ? r.at.slice(11) : `${day(r.day)}, ${r.at.slice(11)}`) : r.day === b.today ? 'Today' : day(r.day)}</b> },
                { title: 'Now', cell: (r) => { const s = theatreLook(r); return <Pill area={s.area}>{s.words}</Pill>; } },
                { title: '', right: true, cell: (r) => <Button quiet className={small} aria-label={`Open: ${r.name}`} onClick={() => router.visit(`/centre/theatre/${r.id}`)}>Open</Button> }]} /></Card>
            <ChartCard title="The three checks" note="Finished operations, last 14 days. A check typed in later does not count as in time" className="mt-4" first="Day" labels={b.chart.labels} series={series}><ColumnChart label="The three checks" labels={b.chart.labels} series={series} /></ChartCard>
            <FirstDaysButton to="theatre" className="mt-4 mr-2.5 max-sm:w-full" />
            <Button quiet icon={FileText} className="mt-4 max-sm:w-full" onClick={() => router.visit('/centre/theatre/forms')}>Words of the consent, and your check</Button>
            {b.sleep && <Button quiet icon={Moon} className="mt-4 sm:ml-2.5 max-sm:w-full" onClick={() => router.visit('/centre/sleep')}>Sleep and recovery</Button>}
            {b.plan && <Button quiet icon={CalendarRange} className="mt-4 sm:ml-2.5 max-sm:w-full" onClick={() => router.visit('/centre/theatre/plan')}>Plan of the rooms</Button>}
            {b.samples !== null && <><Button quiet={b.samples === 0} icon={TestTubes} className="mt-4 sm:ml-2.5 max-sm:w-full" onClick={() => router.visit('/centre/theatre/samples')}>{`Samples${b.samples ? ` (${b.samples} not arrived)` : ''}`}</Button><Button quiet icon={ListChecks} className="mt-4 sm:ml-2.5 max-sm:w-full" onClick={() => router.visit('/centre/theatre/counts')}>What is counted</Button></>}
            {b.monitors && <Button quiet icon={Activity} className="mt-4 sm:ml-2.5 max-sm:w-full" onClick={() => router.visit('/centre/theatre/monitors')}>Monitors</Button>}
            {b.things && <Button quiet icon={ScanSearch} className="mt-4 sm:ml-2.5 max-sm:w-full" onClick={() => router.visit('/centre/theatre/things')}>Implants and things</Button>}
        </CentreShell>
    );
}
