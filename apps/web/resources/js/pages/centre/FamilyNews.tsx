import { daysInWords, type NewsBoard, type VisitHours } from '@bwm/domain/family-news';
import { router, useForm } from '@inertiajs/react';
import { CalendarX, Clock, MessageCircleHeart, MessageCircleOff, Plus, UsersRound } from 'lucide-react';
import { useState } from 'react';
import { BedTabs } from '@/kit/beds';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

const week = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

function Times({ b, at, onDone }: { b: NewsBoard; at: NewsBoard['times'][number] | null; onDone: () => void }) {
    const form = useForm<{ ward: string; hours: VisitHours[]; people: string; words: string }>({ ward: at?.ward ?? '', hours: at?.hours ?? [{ days: [1, 2, 3, 4, 5, 6, 7], from: '', until: '' }], people: at?.people ? String(at.people) : '', words: at?.words ?? '' });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const set = (i: number, more: Partial<VisitHours>) => { form.setData('hours', d.hours.map((h, j) => (j === i ? { ...h, ...more } : h))); form.clearErrors(); };
    return (
        <form noValidate className="grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.transform((x) => ({ ...x, ward: x.ward || null, people: x.people || null })); form.post('/centre/beds/family/times', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="For which ward?" htmlFor="times-ward" error={errors.ward}><select id="times-ward" value={d.ward} onChange={(e) => form.setData('ward', e.target.value)}><option value="">All wards that have no own times</option>{b.wards.map((w) => <option key={w.id} value={w.id}>{w.name}</option>)}</select></Field>
            {d.hours.map((h, i) => <fieldset key={i} className="grid gap-2.5 rounded-2xl bg-white p-3.5"><legend className="sr-only">Hours {i + 1}</legend>
                <div className="flex flex-wrap gap-1.5" role="group" aria-label={`Days, line ${i + 1}`}>{week.map((w, n) => { const on = h.days.includes(n + 1); return <button key={w} type="button" aria-pressed={on} onClick={() => set(i, { days: on ? h.days.filter((x) => x !== n + 1) : [...h.days, n + 1].sort() })} className={`min-h-11 min-w-12 rounded-xl border-2 px-2 font-bold ${on ? 'border-k bg-k text-white' : 'border-line'}`}>{w}</button>; })}</div>
                <div className="flex flex-wrap items-end gap-3"><Field label="From" htmlFor={`from-${i}`} error={errors[`hours.${i}.from`]}><input id={`from-${i}`} type="time" value={h.from} onChange={(e) => set(i, { from: e.target.value })} /></Field><Field label="Until" htmlFor={`until-${i}`} error={errors[`hours.${i}.until`]}><input id={`until-${i}`} type="time" value={h.until} onChange={(e) => set(i, { until: e.target.value })} /></Field><Button quiet className={small} aria-label={`Take away line ${i + 1}`} onClick={() => form.setData('hours', d.hours.filter((_, j) => j !== i))}>Take away</Button></div>
                {errors[`hours.${i}.days`] && <p role="alert" className="font-semibold text-[#a3123f]">{errors[`hours.${i}.days`]}</p>}</fieldset>)}
            {d.hours.length < 6 && <Button quiet icon={Plus} className="justify-self-start" onClick={() => form.setData('hours', [...d.hours, { days: [], from: '', until: '' }])}>More hours</Button>}
            <Field label="Visitors at one time" unit="can stay empty" htmlFor="times-people" error={errors.people}><input id="times-people" inputMode="numeric" autoComplete="off" className="max-w-32" value={d.people} onChange={(e) => form.setData('people', e.target.value)} /></Field>
            <Field label="In your words" unit="which door, children, flowers" htmlFor="times-words" error={errors.words}><textarea id="times-words" rows={3} maxLength={500} value={d.words} onChange={(e) => form.setData('words', e.target.value)} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save the times</Button></div>
        </form>
    );
}

function Different({ b, onDone }: { b: NewsBoard; onDone: () => void }) {
    const form = useForm({ ward: '', from: b.today, until: b.today, words: '' });
    return (
        <form noValidate className="grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.transform((x) => ({ ...x, ward: x.ward || null }) as typeof x); form.post('/centre/beds/family/breaks', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="Where?" htmlFor="break-ward" error={form.errors.ward}><select id="break-ward" value={form.data.ward} onChange={(e) => form.setData('ward', e.target.value)}><option value="">The whole hospital</option>{b.wards.map((w) => <option key={w.id} value={w.id}>{w.name}</option>)}</select></Field>
            <div className="grid gap-4 sm:grid-cols-2">{(['from', 'until'] as const).map((k) => <Field key={k} label={k === 'from' ? 'First day' : 'Last day'} htmlFor={`break-${k}`} error={form.errors[k]}><input id={`break-${k}`} type="date" min={b.today} value={form.data[k]} onChange={(e) => form.setData(k, e.target.value)} /></Field>)}</div>
            <Field label="What is different?" htmlFor="break-words" error={form.errors.words}><input id="break-words" autoComplete="off" maxLength={200} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save these days</Button></div>
        </form>
    );
}

type Show = 'open' | 'all' | 'none';

/** Who has somebody to tell, who was told today, and when people may visit. */
export default function FamilyNews({ news: b, ...frame }: CentreFrame & { news: NewsBoard }) {
    const [does, setDoes] = useState<string | null>(null);
    const open = b.rows.filter((r) => r.people > 0 && !r.today);
    const [show, setShow] = useState<Show>('all');
    const rows = b.rows.filter((r) => (show === 'all' ? true : show === 'none' ? r.people === 0 : r.people > 0 && !r.today));
    const stopped = b.rows.reduce((n, r) => n + r.stopped, 0);
    const series = [{ name: 'News sent', values: b.chart.told }, { name: 'Page opened', values: b.chart.read }];
    return (
        <CentreShell at="beds" title="Family news" frame={frame}>
            <BedTabs at="family" can={{ ask: false, setup: b.can.setup }} />
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{open.length ? `${open.length} ${open.length === 1 ? 'family has' : 'families have'} heard nothing today` : 'Every family that may know has heard'}</h2><p className="mt-1 text-lg">Only with a yes in writing. Bad news is a talk, never a message.</p></section>
            <Tiles tiles={[
                { area: 'money', icon: UsersRound, value: `${b.rows.filter((r) => r.people > 0).length} of ${b.rows.length}`, label: 'Somebody may be told' }, { area: 'day', icon: MessageCircleHeart, value: String(open.length), label: 'Heard nothing today' },
                { area: 'control', icon: MessageCircleOff, value: String(b.rows.filter((r) => r.people === 0).length), label: 'No yes. Tell nothing' }, { area: 'store', icon: Clock, value: String(stopped), label: 'Closed after wrong codes' },
            ]} />
            <Card title="People who are here" className="mt-4"><div className="mb-3"><Chips label="Show" options={[['all', 'All'], ['open', 'Heard nothing today'], ['none', 'No yes']] as [Show, string][]} value={show} onPick={setShow} /></div>
                <List rows={rows} id={(r) => r.id} caption="People who are here" empty="Nobody." columns={[
                    { title: 'Patient', cell: (r) => <span className="break-words"><b className="font-head text-lg">{r.name}</b><span className="block text-mute">{r.place ?? 'Waits for a bed'}</span></span> },
                    { title: 'May be told', cell: (r) => <span className="flex flex-wrap gap-1.5 max-sm:justify-end"><Pill area={r.people ? 'money' : 'control'}>{r.people === 0 ? 'Nobody' : r.people === 1 ? '1 person' : `${r.people} people`}</Pill>{r.stopped > 0 && <Pill area="store">Needs a new code</Pill>}</span> },
                    { title: 'Last news', cell: (r) => <span>{r.last ? `${day(r.last.slice(0, 10))}, ${r.last.slice(11)}` : 'None'}</span> },
                    { title: '', right: true, cell: (r) => <Button quiet className={small} aria-label={`Open the family of ${r.name}`} onClick={() => router.visit(`/centre/stays/${r.id}/family`)}>Open</Button> },
                ]} />
                {b.elsewhere > 0 && <p className="mt-3 text-mute">{b.elsewhere} more {b.elsewhere === 1 ? 'person is' : 'people are'} on other wards. You see the ward where you are planned now.</p>}</Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card title="When people may visit" note="Your own times and words. None come from us">
                    {b.times.length === 0 ? <p>Nobody has written any. Families read: ask the ward.</p> : <ul className="grid gap-3">{b.times.map((x) => <li key={x.ward ?? 'all'} className="rounded-2xl border-[1.5px] border-line p-4"><h3 className="text-lg">{x.name ?? 'All other wards'}</h3>{x.hours.map((h, i) => <p key={i}>{daysInWords(h.days)}: <b className="num">{h.from}–{h.until}</b></p>)}{x.people !== null && <p>At most {x.people} at one time</p>}{x.words && <p className="break-words whitespace-pre-line text-mute">{x.words}</p>}{b.can.times && <Button quiet className={`${small} mt-2`} aria-label={`Change the times: ${x.name ?? 'all other wards'}`} onClick={() => setDoes(x.ward ?? 'all')}>Change</Button>}</li>)}</ul>}
                    {b.can.times && <div className="mt-3">{does !== null && does !== 'break' ? <Times key={does} b={b} at={b.times.find((x) => (x.ward ?? 'all') === does) ?? null} onDone={() => setDoes(null)} /> : <Button icon={Plus} quiet onClick={() => setDoes('new')}>Write times</Button>}</div>}
                </Card>
                <Card title="Days that are different" note="Holidays, building work, an infection on a ward">
                    {b.breaks.length === 0 ? <p>None in the next two weeks.</p> : <ul className="grid gap-3">{b.breaks.map((x) => <li key={x.id} className="rounded-2xl border-[1.5px] border-line p-4"><p><b>{x.from === x.until ? day(x.from) : `${day(x.from)} to ${day(x.until)}`}</b>, {x.ward ?? 'the whole hospital'}</p><p className="break-words">{x.words}</p>{b.can.times && <Button quiet className={`${small} mt-2`} aria-label={`Take away: ${x.words}`} onClick={() => router.post(`/centre/beds/family/breaks/${x.id}/off`, {}, { preserveScroll: true })}>Take it away</Button>}</li>)}</ul>}
                    {b.can.times && <div className="mt-3">{does === 'break' ? <Different b={b} onDone={() => setDoes(null)} /> : <Button icon={CalendarX} quiet onClick={() => setDoes('break')}>Write a different day</Button>}</div>}
                </Card>
            </div>
            <ChartCard title="News, and how often it was opened" note="The last 14 days" className="mt-4" first="Day" labels={b.chart.labels} series={series}><ColumnChart side label="News for each day" labels={b.chart.labels} series={series} /></ChartCard>
        </CentreShell>
    );
}
