import { closedWords, dueTime, givingHead, isLateSlot, openSlot, roundHours, roundNow, type GivingBoard, type RoundRow, type RoundSlot } from '@bwm/domain/medicine-round';
import { router } from '@inertiajs/react';
import { AlarmClock, Check, Clock4, Eye, ListChecks, UtensilsCrossed } from 'lucide-react';
import { useState } from 'react';
import { BedTabs, FreshLine } from '@/kit/beds';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { ReadyCard, RuleLines, SlotPill } from '@/kit/giving';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';
import { useLive } from '@/kit/useLive';

/** Who gets what: now, and by the hour. */
export default function MedicineRound({ round: b, ...frame }: CentreFrame & { round: GivingBoard }) {
    const { stale } = useLive('round', b, 30);
    const mine = b.rows.filter((r) => r.mine);
    const [who, setWho] = useState<'mine' | 'all'>(mine.length ? 'mine' : 'all');
    const [ward, setWard] = useState('');
    const wards = [...new Set(b.rows.map((r) => r.ward).filter(Boolean))].sort();
    const rows = (who === 'mine' ? mine : b.rows).filter((r) => ward === '' || r.ward === ward);
    const head = givingHead(rows, b.ready);
    const now = rows.flatMap((r) => r.slots.filter(openSlot));
    const seconds = b.ready.filter((r) => (r.mine ? r.second !== null : r.second === null));
    const series = [{ name: 'Given', values: b.chart.given }, { name: 'Refused or not given', values: b.chart.not }, { name: 'Nobody wrote anything', values: b.chart.open }];
    const open = (r: RoundRow) => router.visit(`/centre/stays/${r.id}/give`);
    const lines = (slots: RoundSlot[]) => <ul className="grid gap-2">{slots.map((s) => <li key={`${s.medicine}${s.due}`} className="flex flex-wrap items-start justify-between gap-x-3 gap-y-1"><span className="min-w-0 break-words"><b>{s.title}</b>, {s.how}{s.closed && <span className="block font-semibold text-bad">{closedWords[s.closed].title}</span>}{s.later && <span className="block text-mute">Later: {s.later}</span>}</span><SlotPill s={s} now={b.at} /></li>)}</ul>;
    const name = (r: RoundRow) => <div className="min-w-0"><h3 className="text-xl break-words">{r.name}</h3><p className="text-mute">{[r.place, r.nurse ?? 'nobody looks after this person'].filter(Boolean).join(', ')}</p></div>;
    return (
        <CentreShell at="beds" title="Medicine round" frame={frame}>
            <BedTabs at="giving" can={{ ask: false, setup: false }} shift={!!frame.can.wardShift && frame.new.includes('ward-nurse')} round={!!frame.can.round && frame.new.includes('ward-round')} medicines={!!frame.can.stayMedicines} />
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p><FreshLine at={b.at.slice(11)} stale={stale} /></div></section>
            <Tiles tiles={[
                { area: 'day', icon: Clock4, value: String(now.length), label: 'To give now' }, b.rule?.late || b.rule?.missed ? { area: 'store', icon: AlarmClock, value: String(now.filter(isLateSlot).length), label: 'Late or missed', note: 'As your hospital wrote it' } : { area: 'centres', icon: AlarmClock, value: String(rows.flatMap((r) => r.slots).length - now.length), label: 'Come later', note: 'In 12 hours' },
                { area: 'control', icon: Eye, value: String(b.ready.length), label: 'Prepared', note: 'With a second person' }, { area: 'money', icon: Check, value: String(b.day.given), label: 'Given', note: `24 hours. Refused or not: ${b.day.refused + b.day.not}` },
            ]} />
            <div className="mt-4 grid gap-3"><Chips label="Whose patients?" options={[['mine', `Mine (${mine.length})`], ['all', `Everybody (${b.rows.length})`]] as ['mine' | 'all', string][]} value={who} onPick={setWho} />{wards.length > 1 && <Chips label="Which ward?" options={[['', 'Each ward'], ...wards.map((w) => [w, w] as [string, string])]} value={ward} onPick={setWard} />}</div>
            {b.elsewhere > 0 && <p className="mt-3 text-mute">{b.elsewhere} more on wards where you do not work now.</p>}
            {seconds.length > 0 && <Card area="control" title="Prepared" note="Two people, before it is given" className="mt-4"><ul className="grid gap-3 lg:grid-cols-2">{seconds.map((g) => <ReadyCard key={g.id} g={g} stay={g.stay} title={g.name} text={`${g.medicine}. ${g.place ?? ''}`} to="round" />)}</ul></Card>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="day" title="Now" note="The longest wait first">{roundNow(rows).length === 0 ? <p>Nobody waits for a medicine.</p> : <ol className="grid gap-3">{roundNow(rows).map((r) => { const slots = r.slots.filter(openSlot); return (
                    <li key={r.id} className={`grid gap-3 rounded-2xl border-2 p-3.5 ${slots.some(isLateSlot) ? 'border-bad bg-[#fff5f6]' : 'border-line'}`}>{name(r)}{r.nothing && <p><Pill area="store" icon={UtensilsCrossed}>Nothing by mouth</Pill></p>}{lines(slots)}<Button className={`${small} justify-self-start max-sm:w-full`} aria-label={`${b.can.give ? 'Go to this patient' : 'Open'}: ${r.name}`} onClick={() => open(r)}>{b.can.give ? 'Go to this patient' : 'Open'}</Button></li>
                ); })}</ol>}</Card>
                <Card area="centres" title="By the hour" note="The next 12 hours">{roundHours(rows).length === 0 ? <p>Nothing more comes.</p> : <ol className="grid gap-4">{roundHours(rows).map((h) => <li key={h.hour}><h3 className="mb-2 text-lg">{dueTime(`${h.hour}:00`, b.at)}</h3><ul className="grid gap-3">{h.people.map(({ row: r, slots }) => <li key={r.id} className="grid gap-2 rounded-2xl border-2 border-line p-3"><button type="button" className="min-h-11 text-left underline" aria-label={`${r.name}${r.place ? `, ${r.place}` : ''}, ${dueTime(`${h.hour}:00`, b.at)}`} onClick={() => open(r)}><b className="break-words">{r.name}</b>{r.place && `, ${r.place}`}</button>{lines(slots)}</li>)}</ul></li>)}</ol>}</Card>
            </div>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="Given, and not given" note="All wards, 14 days" first="Day" labels={b.chart.labels} series={series}><ColumnChart label="Given, and not given" labels={b.chart.labels} series={series} /></ChartCard>
                <Card area="setup" title="Rule of your hospital" note="Late, missed, and the second person. No number comes from us">
                    {b.rule ? <><RuleLines r={b.rule} /><p className="mt-2 text-mute">{b.rule.source}. Signed by {b.rule.signed?.by}, {day(b.rule.signed?.at.slice(0, 10) ?? '')}</p></> : <p>Nobody has signed one. So the page only says how long ago a time was, and calls nothing late.</p>}
                    {b.drafts > 0 && b.can.sign && <p className="mt-3 rounded-2xl bg-[#fff1cf] p-3.5"><b>A rule waits for a second signature.</b> Read it.</p>}
                    <Button quiet icon={ListChecks} className="mt-3 max-sm:w-full" onClick={() => router.visit('/centre/beds/medicine-round/rule')}>Open the rule</Button>
                    {b.scans && b.day.given > 0 && <p className="mt-3">In 24 hours <b>{b.day.scanned} of {b.day.given}</b> were given with both scans{b.day.alone > 0 && <>, and <b>{b.day.alone}</b> without the second person</>}.</p>}
                </Card>
            </div>
        </CentreShell>
    );
}
