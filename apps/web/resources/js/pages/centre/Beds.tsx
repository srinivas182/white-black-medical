import { bedArea, bedHead, bedStates, bedWords, dayWords, namesMinutes, sinceWords, type BedBoard, type BedBox, type BedState } from '@bwm/domain/wards';
import { dayOf, type LiveBed } from '@bwm/domain/bed-board';
import { router } from '@inertiajs/react';
import { BedDouble, Eye, EyeOff, Hourglass, Settings2, Sparkles, UserPlus, Users, Wrench } from 'lucide-react';
import { useEffect, useState } from 'react';
import { BedTabs, FreshLine } from '@/kit/beds';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart, LineChart } from '@/kit/charts';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, WordsForm } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';
import { useLive } from '@/kit/useLive';

type Show = 'all' | 'open' | 'taken' | 'cleaning' | 'shut';

/** What can be done with an empty bed. */
function Change({ b, ward, onDone }: { b: BedBox; ward: string; onDone: () => void }) {
    const [why, setWhy] = useState<BedState | null>(null);
    const to = (state: BedState) => router.post(`/centre/beds/${b.id}/state`, { state }, { preserveScroll: true, onSuccess: onDone });
    const others = (Object.keys(bedStates) as BedState[]).filter((s) => s !== b.state);
    return (
        <div data-area={bedArea(b.state)} className="mt-3 rounded-2xl bg-k-tint p-3.5" role="group" aria-label={`Bed ${b.name}`}>
            <p className="font-head text-lg font-bold">{ward}, bed {b.name}: {bedWords(b.state).toLowerCase()}</p>
            {b.words && <p className="break-words">{b.words}</p>}
            {why ? <WordsForm path={`/centre/beds/${b.id}/state`} label={why === 'repair' ? 'What is broken?' : 'Why is it closed?'} button="Save" more={{ state: why }} onDone={onDone} />
                : <div className="mt-2 flex flex-wrap gap-2.5">{others.map((s) => <Button key={s} quiet={s !== 'open'} className="!min-h-12" onClick={() => (s === 'repair' || s === 'closed' ? setWhy(s) : to(s))}>{s === 'open' ? 'It can be used' : bedStates[s].title}</Button>)}<Button quiet onClick={onDone}>Back</Button></div>}
        </div>
    );
}

function Bed({ b, live, clean, on, onPick }: { b: BedBox; live?: LiveBed; clean: boolean; on: boolean; onPick: () => void }) {
    const s = b.stay;
    const can = s !== null || (b.state !== 'taken' && clean);
    const inside = (
        <>
            <span className="flex items-center justify-between gap-1"><b className="num text-xl">{b.name}</b>{b.state === 'taken' ? <Users size={20} aria-hidden /> : b.state === 'open' ? <BedDouble size={20} aria-hidden /> : b.state === 'cleaning' ? <Sparkles size={20} aria-hidden /> : <Wrench size={20} aria-hidden />}</span>
            <span className="block font-semibold break-words">{s?.name ?? bedWords(b.state)}</span>
            <span className="block text-[0.95rem] text-mute">{s ? (s.ready ? 'May go' : dayWords(s.days)) : b.minutes !== null ? sinceWords(b.minutes) : '\u00a0'}</span>
            {live?.cleaner && <span className="block text-[0.95rem] font-semibold">Being cleaned</span>}
            {live?.held && <span className="block text-[0.95rem] font-semibold">{live.held.counts ? 'Held for' : 'Held from'} {dayOf(live.held.day)}</span>}
            {live?.soon && !live.soon.ready && <span className="block text-[0.95rem]">Likely until {dayOf(live.soon.day!)}</span>}
        </>
    );
    const look = `block w-full min-w-0 rounded-2xl border-2 p-3 text-left ${b.state === 'taken' || b.state === 'open' ? 'border-k' : 'border-dashed border-k'} ${b.state === 'open' ? 'bg-white' : 'bg-k-tint'} ${on ? 'outline-3 outline-offset-2 outline-ink' : ''}`;
    return (
        <li data-area={s?.ready ? 'support' : bedArea(b.state)} className="min-w-0">
            {can ? <button type="button" className={look} aria-expanded={s ? undefined : on} aria-label={`Bed ${b.name}: ${s ? `${s.name ?? `stay ${s.number}`}${s.ready ? ', may go' : ''}` : bedWords(b.state).toLowerCase()}`} onClick={onPick}>{inside}</button> : <div className={look}>{inside}</div>}
        </li>
    );
}

/** Every bed on one page. Names stay hidden until somebody asks for them, and hide again by themselves. */
export default function Beds({ board: b, ...frame }: CentreFrame & { board: BedBoard }) {
    const [show, setShow] = useState<Show>('all');
    const [open, setOpen] = useState('');
    const names = (on: boolean) => router.get('/centre/beds', on ? { names: 1 } : {}, { preserveScroll: true, preserveState: true, replace: true });
    useEffect(() => {
        if (!b.names) return;
        const t = setTimeout(() => names(false), namesMinutes * 60_000);
        return () => clearTimeout(t);
    }, [b.names]);
    const live = b.live;
    const { stale } = useLive('board', b, 15, live !== null);
    const [mark, setMark] = useState('');
    const head = bedHead(b);
    const fits = (x: BedBox) => (mark === '' || !!live?.beds[x.id]?.marks.includes(mark)) && (show === 'all' || (show === 'shut' ? x.state === 'repair' || x.state === 'closed' : x.state === show));
    const c = b.counts;
    return (
        <CentreShell at="beds" title="Beds" frame={frame}>
            <BedTabs at="board" medicines={!!frame.can.stayMedicines && frame.new.includes('stay-medicines')} can={b.can} ahead={b.can.names && frame.new.includes('stay-ahead')} admits={b.can.names && frame.new.includes('admissions')} access={!!b.can.check && frame.new.includes('ward-access')} clean={b.can.clean && !!b.live} family={b.can.names && frame.new.includes('family-news')} round={b.can.round && frame.new.includes('ward-round')} day={!!frame.can.patientDay && frame.new.includes('hospital-day')} kitchen={!!frame.can.meals && frame.new.includes('hospital-day')} shift={!!frame.can.wardShift && frame.new.includes('ward-nurse')} paper={b.can.paper && frame.new.includes('ward-paper')} cases={b.can.cases && frame.new.includes('stay-cases')} />
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.text}{live?.soon ? ` ${live.soon} more ${live.soon === 1 ? 'bed' : 'beds'} may be free today.` : ''}</p>{live && <FreshLine at={live.at} stale={stale} />}</div>
                {c.all === 0 ? b.can.setup && <Button icon={Settings2} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/centre/beds/setup')}>Write down the wards</Button>
                    : b.can.ask && <Button icon={UserPlus} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/centre/beds/ask')}>Ask for a bed</Button>}
                {live && b.can.clean && !b.can.ask && !b.can.give && c.cleaning > 0 && <Button icon={Sparkles} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/centre/beds/clean')}>Clean {c.cleaning} {c.cleaning === 1 ? 'bed' : 'beds'}</Button>}
            </section>
            <Tiles tiles={[
                { area: 'money', icon: BedDouble, value: String(c.free), label: 'Free' }, { area: 'centres', icon: Users, value: String(c.taken), label: 'Taken', note: c.all ? `${Math.floor((100 * c.taken) / c.all)} percent of ${c.all}` : undefined },
                { area: 'day', icon: Sparkles, value: String(c.cleaning), label: 'To clean' }, { area: 'store', icon: Wrench, value: String(c.shut), label: 'Broken or closed' },
            ]} />
            {b.asked.length > 0 && <Card area="day" title="Waits for a bed" note="Who asked first stands first" className="mt-4"><ul className="grid gap-2.5 lg:grid-cols-2">{b.asked.map((a) => (
                <li key={a.id} className="flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><Hourglass size={24} aria-hidden className="shrink-0" /><span className="min-w-32 flex-1 break-words"><b className="font-head text-lg">{a.name ?? `Stay ${a.number}`}</b><span className="block text-mute">{sinceWords(a.minutes)}{a.ward && `, asked for ${a.ward}`}</span></span>
                    <Button className={small} quiet={!b.can.give} aria-label={`${b.can.give ? 'Give a bed' : 'Open'}: stay ${a.number}`} onClick={() => router.visit(`/centre/stays/${a.id}`)}>{b.can.give ? 'Give a bed' : 'Open'}</Button></li>))}</ul></Card>}
            {c.all > 0 && <div className="mt-4 flex flex-wrap items-end justify-between gap-3">
                <Chips label="Show" options={[['all', 'All'], ['open', 'Free'], ['taken', 'Taken'], ['cleaning', 'To clean'], ['shut', 'Broken or closed']] as [Show, string][]} value={show} onPick={setShow} />
                {b.can.names && <Button quiet icon={b.names ? EyeOff : Eye} aria-pressed={b.names} onClick={() => names(!b.names)}>{b.names ? 'Hide names' : 'Show names'}</Button>}
            </div>}
            {live && live.marks.length > 0 && <div className="mt-3"><Chips label="What the bed has" options={[['', 'Anything'], ...live.marks.map((m) => [m.id, m.name] as [string, string])] as [string, string][]} value={mark} onPick={setMark} /></div>}
            {b.names && <p className="mt-2 text-mute">Names hide by themselves after {namesMinutes} minutes. Nobody else should see this screen.</p>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">{b.wards.map((w) => {
                const beds = w.beds.filter(fits);
                const picked = w.beds.find((x) => x.id === open && x.stay === null);
                if ((show !== 'all' || mark !== '') && beds.length === 0) return null;
                return (
                    <Card key={w.id} title={w.name} note={[w.kind, `${w.beds.filter((x) => x.state === 'open').length} of ${w.beds.length} free`].filter(Boolean).join(', ')}>
                        <p className="mb-3 flex flex-wrap items-center gap-1.5">{w.onDuty.length ? <><span className="text-mute">On duty now:</span>{w.onDuty.map((d) => <Pill key={d.name} area={d.leads ? 'support' : 'setup'}>{d.name}{d.leads && ', leads'}</Pill>)}</> : <span className="text-mute">Nobody is planned for now.</span>}</p>
                        {beds.length ? <ul className="grid grid-cols-2 gap-2.5 min-[420px]:grid-cols-3 xl:grid-cols-4">{beds.map((x) => <Bed key={x.id} b={x} live={live?.beds[x.id]} clean={b.can.clean} on={open === x.id} onPick={() => (x.stay ? router.visit(`/centre/stays/${x.stay.id}`) : setOpen(open === x.id ? '' : x.id))} />)}</ul> : <p>No beds yet.</p>}
                        {picked && <Change key={picked.id} b={picked} ward={w.name} onDone={() => setOpen('')} />}
                    </Card>
                );
            })}</div>
            {c.all > 0 && <div className="mt-4 grid gap-4 lg:grid-cols-2">
                <ChartCard title="Taken beds" note={`At noon, the last 14 days, of ${c.all} beds now`} first="Day" labels={b.days.labels} series={[{ name: 'Taken', values: b.days.beds }]}><LineChart label="Taken beds" labels={b.days.labels} series={[{ name: 'Taken', values: b.days.beds }]} /></ChartCard>
                {live && <ChartCard title="From empty to clean" note="The middle of each day, in minutes. No column: none on that day" first="Day" labels={live.charts.labels} series={[{ name: 'Minutes', values: live.charts.clean }]}><ColumnChart label="Minutes until a bed is clean" labels={live.charts.labels} series={[{ name: 'Minutes', values: live.charts.clean }]} /></ChartCard>}
                {live?.charts.waited && <ChartCard title="Waiting for a bed" note="The middle of each day, in minutes, from the question to the bed" first="Day" labels={live.charts.labels} series={[{ name: 'Minutes', values: live.charts.waited }]}><ColumnChart label="Minutes of waiting for a bed" labels={live.charts.labels} series={[{ name: 'Minutes', values: live.charts.waited }]} /></ChartCard>}
                <ChartCard title="Came and went" note="People, the last 14 days" first="Day" labels={b.days.labels} series={[{ name: 'Came', values: b.days.came }, { name: 'Went', values: b.days.went }]}><LineChart label="Came and went" labels={b.days.labels} series={[{ name: 'Came', values: b.days.came }, { name: 'Went', values: b.days.went }]} /></ChartCard>
            </div>}
        </CentreShell>
    );
}
