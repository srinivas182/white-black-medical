import type { ShortDecision } from '@bwm/domain/close-care';
import { callWords, clockWords, inOrder, nurseRules, olderScore, partTitle, silentWords, wantsDoctor, whenOf, type ChartSet, type ChartTask, type StayChartPage } from '@bwm/domain/ward-nurse';
import { newest, numberText, trendFrom, trendOf, trends } from '@bwm/domain/vitals';
import { router } from '@inertiajs/react';
import { Syringe, Activity, Archive, ArrowLeft, Clock4, HandHeart, HeartPulse, ListChecks, Pencil, PhoneCall, Plus, Stethoscope, X, Pill as PillIcon } from 'lucide-react';
import { useState } from 'react';
import { at, CallForm, NotTheAlarm } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { CloseButtons, DecisionNote } from '@/kit/closecare';
import { ChartCard, LineChart } from '@/kit/charts';
import { day } from '@/kit/money';
import { NextMeasure } from '@/kit/nextperson';
import type { CentreFrame } from '@/kit/page';
import { CareBox, PlanForm, ScorePill, TaskCard } from '@/kit/shift';
import { Chips, small, WordsForm } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';
import { ValueLines, VitalsForm } from '@/kit/Vitals';

const noLevels = { on: false, test: false, words: {}, fromAge: 0, source: '' };

/** The score over the time. A line that was corrected is not in it. */
const scoreLine = (sets: ChartSet[]) => {
    const good = sets.filter((s) => !s.old && s.total !== null).slice(0, 20).reverse();
    return { labels: good.map((s, i) => `${day(s.at.slice(0, 10)).replace(/ \d{4}$/, '')} ${s.at.slice(11)}${good.slice(0, i).some((o) => o.at === s.at) ? ` (${i})` : ''}`), values: good.map((s) => s.total!) };
};

function OneSet({ s, onFix, mayFix }: { s: ChartSet; onFix: () => void; mayFix: boolean }) {
    return (
        <li className={`grid content-start gap-2.5 rounded-2xl border-[1.5px] border-line p-3.5 ${s.old ? 'opacity-75' : ''}`}>
            <div className="flex flex-wrap items-center justify-between gap-2"><h3 className="text-lg">{at(s.at)} <span className="font-body font-normal text-mute">{s.by}</span></h3>{s.old ? <Pill area="setup">Corrected</Pill> : s.total !== null && <Pill area="centres" icon={Activity}>Score {s.total}</Pill>}</div>
            {s.gone ? <p>Taken out: it was another patient.</p> : <ValueLines values={s.values} points={{}} words={{}} crossed={s.old} />}
            {!s.old && !s.gone && s.total !== null && Object.keys(s.points).length > 0 && <p className="text-mute">Points of your hospital: {inOrder(Object.keys(s.points)).map((k) => `${partTitle(k)} ${s.points[k as keyof typeof s.points]}`).join(', ')}</p>}
            {s.note && <p className="break-words">{s.note}</p>}{s.why && <p className="text-mute break-words">Corrected because: {s.why}</p>}
            {mayFix && !s.old && !s.gone && <Button quiet icon={Pencil} className={`${small} justify-self-start`} aria-label={`Correct the measurement of ${at(s.at)}`} onClick={onFix}>Correct</Button>}
        </li>
    );
}

/** One person on the ward: what was measured, how it goes, what is to do next. */
export default function StayChart({ chart: c, decision, ...frame }: CentreFrame & { decision?: ShortDecision | null; chart: StayChartPage }) {
    const asks = new URLSearchParams(typeof window === 'undefined' ? '' : window.location.search);
    const [does, setDoes] = useState<'' | 'measure' | 'call' | 'plan' | ChartSet>(c.open && asks.has('call') ? 'call' : c.open && asks.has('measure') ? 'measure' : '');
    const [off, setOff] = useState('');
    const begin = (x: typeof does) => { setDoes(x); window.scrollTo(0, 0); };
    const back = () => setDoes('');
    const calls = frame.new.includes('ward-round');
    const live = c.sets.filter((s) => !s.old && !s.gone);
    const s = c.score;
    const todo = c.tasks.filter((t) => t.end === null);
    const ended = c.tasks.filter((t) => t.end !== null);
    const next = todo.find((t) => t.kind === 'measure');
    const drawable = Object.entries(trends).filter(([, t]) => trendOf(c.sets, t.keys).labels.length > 1);
    const row = (t: ChartTask) => <TaskCard key={t.id} t={t} stay={c.id} name={c.patient.name} now={c.now} today={c.now.slice(0, 10)} alone>
        {(t.mine || c.can.round) && (off === t.id ? <WordsForm path={`/centre/stays/${c.id}/tasks/${t.id}/off`} name="words" label={`Why is "${t.words}" not needed?`} button="Take it back" more={{ to: 'chart' }} onDone={() => setOff('')} /> : <button type="button" className="inline-flex min-h-11 min-w-11 items-center gap-1.5 justify-self-start px-1 font-semibold underline" aria-label={`Take back: ${t.words}`} onClick={() => setOff(t.id)}><X size={18} aria-hidden />Take it back</button>)}</TaskCard>;
    const score = scoreLine(c.sets);
    const [pick, setPick] = useState('');
    const shown = pick === 'all' ? drawable : drawable.filter(([k]) => k === (pick || drawable[0]?.[0]));
    const needs = c.rule ? inOrder(c.rule.needs).map((k) => partTitle(k)).join(', ') : '';
    const quiet = c.silent && silentWords[c.silent];
    // First the doctor, then this person, and only then the next bed.
    const first = c.next && does === '' ? todo.filter((t) => t.kind === 'task' && whenOf(t) === 'late') : [];
    const rest = todo.filter((t) => !first.includes(t));
    const goOn = !!c.next && first.length === 0 && !(wantsDoctor(s) && calls) && !(next && next.left !== null && next.left <= nurseRules.soonMinutes);
    return (
        <CentreShell at="beds" title="Chart of the ward" frame={frame}>
            {first.length > 0 && <Card area="store" title="Late at this bed" note={c.next ? `Before you go on to ${c.next.name}` : undefined} className="mb-4"><ul className="grid gap-3">{first.map(row)}</ul></Card>}
            {c.next && does === '' && goOn && <NextMeasure n={c.next} main />}
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/beds/shift')}>Tasks by the hour</Button><CloseButtons id={c.id} here={c.open} fresh={frame.new} />{frame.can.medicineRound && frame.new.includes('medicine-round') && <Button quiet icon={Syringe} onClick={() => router.visit(`/centre/stays/${c.id}/give`)}>Medicines to give</Button>}{frame.can.cupboards && frame.new.includes('ward-stock') && <Button quiet icon={Archive} onClick={() => router.visit(`/centre/stays/${c.id}/items`)}>Take from a cupboard</Button>}{c.can.round && calls && <Button quiet icon={Stethoscope} onClick={() => router.visit(`/centre/stays/${c.id}/round`)}>The round</Button>}{frame.can.stayMedicines && frame.new.includes('stay-medicines') && <Button quiet icon={PillIcon} onClick={() => router.visit(`/centre/stays/${c.id}/medicines`)}>Medicines</Button>}{frame.can.patientDay && frame.new.includes('hospital-day') && <Button quiet icon={HandHeart} onClick={() => router.visit(`/centre/stays/${c.id}/day`)}>Wishes, food and day</Button>}</div>
            {c.open && <DecisionNote d={decision ?? null} id={c.id} />}
            {typeof does === 'object' ? <VitalsForm patient={c.patient} old={does} asksPregnancy={c.asksPregnancy} levels={noLevels} ward={{ path: `/centre/stays/${c.id}/vitals`, needs, who: `Born ${day(c.patient.birthDate)}. ${c.place ?? 'No bed'}` }} onDone={back} />
                : does === 'measure' ? <VitalsForm patient={c.patient} asksPregnancy={c.asksPregnancy} levels={noLevels} ward={{ path: `/centre/stays/${c.id}/vitals`, needs, who: `Born ${day(c.patient.birthDate)}. ${c.place ?? 'No bed'}` }} onDone={back} />
                : does === 'call' ? <CallForm stay={c.id} doctors={c.doctors} onDone={back} to="chart" start={s ? callWords(s, live.find((x) => x.total !== null)) : undefined} /> : (
                <section className="hero rounded-3xl p-5 lg:p-7">
                    {s ? <ScorePill score={s} /> : <Pill area="setup">No warning score</Pill>}
                    <h2 className="mt-2 text-3xl break-words">{c.patient.name}</h2><p className="mt-1">Born {day(c.patient.birthDate)}, {c.patient.age} years old, file {c.patient.number}</p>
                    <p className="mt-2 font-head text-xl font-bold">{c.place ?? (c.open ? 'No bed' : 'This stay is over')}</p>
                    {s ? <div role={wantsDoctor(s) ? 'alert' : undefined} className={`mt-3 rounded-2xl p-3.5 ${wantsDoctor(s) ? 'bg-[#fde7ea]' : 'bg-white'}`}><p className="text-lg break-words"><b>{s.words}</b></p><p>{s.high && s.called ? 'A doctor was called after it. ' : ''}From the measurement of {s.at.slice(11)}{s.one ? '. One value alone is enough for this' : ''}. {s.rule}, signed by {c.rule?.signed ?? 'your hospital'}.</p>{olderScore(s, c.sets) && <p className="mt-1 font-semibold">The newest measurement was not complete, so this score is older. Missing: {inOrder(c.missing).map(partTitle).join(', ')}.</p>}</div>
                        : quiet ? <p className="mt-3 rounded-2xl bg-white p-3.5"><b>{quiet.title}.</b> {quiet.text}</p>
                        : <p className="mt-3 rounded-2xl bg-white p-3.5">{live.length === 0 ? <b>Nothing was measured yet.</b> : <><b>Not everything was measured, so there is no score.</b> Missing: {inOrder(c.missing).map(partTitle).join(', ')}.</>}</p>}
                    {c.open && <div className="mt-4 flex flex-wrap gap-2.5">
                        <Button quiet={(wantsDoctor(s) && calls) || goOn} icon={HeartPulse} className="min-h-14 max-sm:w-full" onClick={() => begin('measure')}>Measure</Button>
                        {calls && <Button quiet={!wantsDoctor(s)} icon={PhoneCall} className="min-h-14 max-sm:w-full" onClick={() => begin('call')}>Call a doctor</Button>}
                    </div>}
                </section>)}
            {c.next && does === '' && !goOn && <NextMeasure n={c.next} main={false} />}
            {does !== 'call' && <div className="mt-4"><NotTheAlarm /></div>}
            <Tiles tiles={[
                { area: 'centres', icon: Activity, value: s ? String(s.total) : '–', label: 'Warning score', note: s?.before != null ? `before: ${s.before}` : undefined }, { area: 'support', icon: HeartPulse, value: live[0] ? live[0].at.slice(11) : '–', label: 'Last measured', note: live[0] ? day(live[0].at.slice(0, 10)) : 'Never in this stay' },
                { area: next?.left != null && next.left < 0 ? 'store' : 'day', icon: Clock4, value: next?.at ? next.at.slice(11) : '–', label: 'Measure next', note: next ? clockWords(next) : 'Nothing is planned' }, { area: 'money', icon: ListChecks, value: String(todo.length), label: 'Open tasks' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="day" title="What is to do" note="In the order of the hour" action={c.open && does !== 'plan' ? <Button quiet icon={Plus} className={small} onClick={() => setDoes('plan')}>Plan</Button> : undefined}>
                    {does === 'plan' && <div className="mb-3"><PlanForm stay={c.id} now={c.now} onDone={back} /></div>}
                    {rest.length === 0 ? <p>{first.length > 0 ? 'What is late stands on top.' : 'Nothing is planned.'}</p> : <ul className="grid gap-3">{rest.map(row)}</ul>}
                    {ended.length > 0 && <details className="mt-3"><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">Finished ({ended.length})</summary><ul className="grid gap-2">{ended.map((t) => <li key={t.id} className="border-b border-line pb-2 break-words last:border-0"><b>{t.words}</b><span className="block text-mute">{t.end!.done ? 'Done' : 'Taken back'} by {t.end!.by}, {at(t.end!.at)}{t.at && t.end!.done && `, planned for ${t.at.slice(11)}`}{t.end!.words && `. ${t.end!.words}`}</span></li>)}</ul></details>}
                </Card>
                <Card area="support" title="Who looks after this person" note="A hand over ends only when the other one takes it">
                    {c.open ? <CareBox c={c} stay={c.id} name={c.patient.name} me={c.me} team={c.team} /> : <p>This stay is over.</p>}
                    {c.handed.length > 0 && <details className="mt-3"><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">Every hand over ({c.handed.length})</summary><ol className="grid gap-2">{c.handed.map((h, i) => <li key={i} className="border-b border-line pb-2 break-words last:border-0">{h.kind === 'take' ? `${h.by} took over` : h.kind === 'give' ? `${h.by} offered it to ${h.to}` : `${h.by} stopped`}{h.words && `: ${h.words}`}<span className="block text-mute">{at(h.at)}</span></li>)}</ol></details>}
                </Card>
            </div>
            {drawable.length > 0 && <div className="mt-4"><Chips label="Show over time" options={[...drawable.map(([k, t]) => [k, t.title] as [string, string]), ['all', 'All']]} value={pick || drawable[0]![0]} onPick={setPick} /></div>}
            {(drawable.length > 0 || score.values.length > 1) && <div className="mt-3 grid items-start gap-4 lg:grid-cols-2">
                {score.values.length > 1 && <ChartCard title="Warning score" note="Only full measurements count" first="Time" labels={score.labels} series={[{ name: 'Score', values: score.values }]}><LineChart label="Warning score over time" labels={score.labels} series={[{ name: 'Score', values: score.values }]} /></ChartCard>}
                {shown.map(([k, t]) => { const l = trendOf(c.sets, t.keys); const series = l.lines.map((values, i) => ({ name: t.keys.length > 1 ? ['Upper', 'Lower'][i]! : t.title, values })); return <ChartCard key={k} title={t.title} note={t.unit} first="Time" labels={l.labels} series={series} format={numberText}><LineChart label={`${t.title} over time`} labels={l.labels} series={series} from={trendFrom(l.lines)} format={numberText} /></ChartCard>; })}
            </div>}
            <Card area="centres" title="Measurements" note="Newest first. Nobody can delete one" className="mt-4">
                {c.sets.length === 0 ? <p>Nothing was measured in this stay.</p> : <><ul className="grid gap-3 lg:grid-cols-2">{c.sets.slice(0, 4).map((x) => <OneSet key={x.id} s={x} mayFix={c.open} onFix={() => begin(x)} />)}</ul>
                    {c.sets.length > 4 && <details className="mt-3"><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">Older ({c.sets.length - 4})</summary><ul className="grid gap-3 lg:grid-cols-2">{c.sets.slice(4).map((x) => <OneSet key={x.id} s={x} mayFix={c.open} onFix={() => begin(x)} />)}</ul></details>}</>}
                {newest(c.sets, 'weight') && <p className="mt-3 text-mute">Last weight: {numberText(newest(c.sets, 'weight')!.value)} kg</p>}
            </Card>
        </CentreShell>
    );
}
