import { newKey } from '@bwm/domain/bill';
import { bedOrder, byLevel, leadHead, needWords, riskLate, shiftLook, wants, type LeadBoard, type LeadPerson, type LeadShift, type LeadSupply } from '@bwm/domain/ward-lead';
import { router } from '@inertiajs/react';
import { BedDouble, Boxes, ChevronDown, ChevronUp, CircleAlert, ClipboardPenLine, MessageCircleWarning, Phone, Settings2, ShieldAlert, Star, UserRoundX, UsersRound } from 'lucide-react';
import { useState } from 'react';
import { BedTabs, FreshLine } from '@/kit/beds';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, WordsForm } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';
import { useLive } from '@/kit/useLive';

const hour = (at: string) => at.slice(11);

function Shift({ s, ward, lead }: { s: LeadShift; ward: string | null; lead: boolean }) {
    const [does, setDoes] = useState<'note' | null>(null);
    const look = shiftLook(s);
    const about = `${s.name}, ${day(s.day)}${ward ? `, ${ward}` : ''}`;
    return (
        <li data-area={look.area} className={`rounded-3xl border-[1.5px] p-4 ${s.missing > 0 ? 'border-bad bg-[#fff5f6]' : 'border-line bg-white'}`}>
            <div className="flex flex-wrap items-start justify-between gap-2"><div className="min-w-32 flex-1"><h3 className="text-xl break-words">{s.name}{ward && `, ${ward}`}</h3><p className="text-mute">{s.now ? 'Runs now' : day(s.day)}, {hour(s.from)} to {hour(s.until)}</p></div><Pill area={look.area} icon={s.missing > 0 ? CircleAlert : undefined}>{look.words}</Pill></div>
            <p className="mt-3 flex items-baseline gap-2"><b className="num font-head text-4xl">{s.there}</b><span className="text-lg">{s.need === null ? 'nurses planned' : `of ${s.need} ${s.need === 1 ? 'nurse' : 'nurses'}`}</span></p><p>{needWords(s)}</p>
            {s.unknown > 0 && s.missing > 0 && <p className="font-semibold">{s.unknown} {s.unknown === 1 ? 'person has' : 'people have'} no level yet. It can be more.</p>}
            {s.who.length > 0 && <ul className="mt-3 grid gap-1.5" aria-label={`Planned: ${about}`}>{s.who.map((p) => <li key={p.id} className="flex flex-wrap items-center gap-2 rounded-xl bg-[#f4f6fb] px-3 py-1.5">{p.leads && <Star size={17} aria-label="Leads" />}<span className={`min-w-24 flex-1 break-words ${p.absent ? 'line-through' : ''}`}>{p.name}</span>{p.absent ? <Pill area="store">Not here</Pill> : !p.counts && <span className="text-mute">not counted</span>}{lead && <Button quiet className={small} aria-label={`${p.absent ? 'Is here' : 'Not here'}: ${p.name}, ${about}`} onClick={() => router.post(`/centre/beds/lead/came/${p.id}`, { here: p.absent, key: newKey() }, { preserveScroll: true })}>{p.absent ? 'Is here' : 'Not here'}</Button>}</li>)}</ul>}
            {s.notes.map((n) => <p key={n.id} className="mt-2 rounded-xl bg-[#fff1cf] p-2.5 break-words">{n.words}<span className="block text-mute">{n.by}, {hour(n.at)}</span></p>)}
            {lead && (does === 'note' ? <WordsForm path="/centre/beds/lead/note" name="words" more={{ ward: s.ward, shift: s.shift, day: s.day, key: newKey() }} label="What did you decide?" button="Write it down" onDone={() => setDoes(null)} /> : <div className="mt-3 flex flex-wrap gap-2.5"><Button quiet={s.missing === 0} icon={Phone} className={small} aria-label={`Who can come: ${about}`} onClick={() => router.visit(`/centre/beds/lead/ask?ward=${s.ward}&shift=${s.shift}&day=${s.day}`)}>Who can come{s.asked > 0 && ` (${s.asked} asked)`}</Button><Button quiet icon={ClipboardPenLine} className={small} aria-label={`Write what you decided: ${about}`} onClick={() => setDoes('note')}>What I decided</Button></div>)}
        </li>
    );
}

function Bed({ p, grade }: { p: LeadPerson; grade: boolean }) {
    return (
        <li className={`grid content-start gap-2.5 rounded-3xl border-2 p-4 ${wants(p) ? 'border-bad' : 'border-line'}`}>
            <div className="flex flex-wrap items-start justify-between gap-2"><div className="min-w-32 flex-1"><p className="text-mute">{p.place ?? 'No bed yet'}</p><h3 className="text-xl break-words">{p.name}</h3></div>{p.level ? <Pill area={p.level.old ? 'day' : 'centres'}>{p.level.name}{p.level.old && ', look again'}</Pill> : <Pill area="day">No level yet</Pill>}</div>
            {p.score?.call && <p className="flex items-center gap-2 font-semibold text-bad"><CircleAlert size={20} aria-hidden className="shrink-0" />Score {p.score.total}, your rule says to call. {hour(p.score.at)}</p>}
            {p.risks.length > 0 && <ul className="grid gap-1.5" aria-label={`Risks of ${p.name}`}>{p.risks.map((r) => <li key={r.root} className={`flex items-start gap-2 rounded-xl p-2.5 ${r.late ? 'bg-[#fff5f6]' : 'bg-[#fdeadd]'}`}><ShieldAlert size={20} aria-hidden className="mt-0.5 shrink-0" /><span className="min-w-0 break-words"><b>{r.name}</b>: {r.words}{r.late && <b className="block text-bad">Look again since {day(r.due!.slice(0, 10))}, {hour(r.due!)}</b>}</span></li>)}</ul>}
            {p.allergies.length > 0 && <p className="break-words"><b>Allergy written down:</b> {p.allergies.join(', ')}</p>}
            {(p.late > 0 || p.wishes > 0 || p.may) && <p className="flex flex-wrap gap-2">{p.late > 0 && <Pill area="store">{p.late === 1 ? '1 task is late' : `${p.late} tasks are late`}</Pill>}{p.wishes > 0 && <Pill area="support">{p.wishes === 1 ? '1 wish' : `${p.wishes} wishes`}</Pill>}{p.may && <Pill area="money">May go home</Pill>}</p>}
            <Button quiet className={`${small} mt-auto justify-self-start`} aria-label={`Care and risks: ${p.name}`} onClick={() => router.visit(`/centre/stays/${p.id}/risks`)}>{grade ? 'Care and risks' : 'Open'}</Button>
        </li>
    );
}

function Supplies({ all }: { all: LeadSupply[] }) {
    const open = all.filter((c) => c.low.length + c.soon + c.bad + c.coming > 0);
    return (
        <Card area="day" title="Supplies" note="From the cupboards of the wards" className="mt-4">{open.length === 0 ? <p>Nothing is low in the cupboards, as far as a smallest number is written down.</p> : <ul className="grid gap-3 md:grid-cols-2">{open.map((c) => (
            <li key={c.id} className="grid content-start gap-2 rounded-2xl border-[1.5px] border-line p-3.5"><b className="font-head text-lg break-words">{c.name}<span className="block font-sans text-base font-normal text-mute">{c.ward}</span></b>
                {c.low.map((i) => <p key={i.name} className="break-words"><b>{i.name}</b>: {i.left} left, at least {i.least}{i.coming > 0 && `, ${i.coming} on the way`}</p>)}
                {c.bad > 0 && <p className="font-semibold text-bad">{c.bad === 1 ? '1 thing has ended or was called back. Take it out.' : `${c.bad} things have ended or were called back. Take them out.`}</p>}{c.soon > 0 && <p>{c.soon} {c.soon === 1 ? 'ends' : 'end'} soon.</p>}
                <Button quiet className={`${small} justify-self-start`} aria-label={`Open the cupboard: ${c.name}`} onClick={() => router.visit(`/centre/beds/cupboards/${c.id}`)}>Open the cupboard</Button></li>))}</ul>}</Card>
    );
}

/** One page for whoever runs a ward: staff against need, risks by bed, supplies. */
export default function WardLead({ board: b, ...frame }: CentreFrame & { board: LeadBoard }) {
    const [ward, setWard] = useState('');
    const [show, setShow] = useState<'all' | 'wants' | 'level'>('all');
    const [later, setLater] = useState(false);
    const { stale } = useLive('board', b, 30, true);
    const at = b.wards.find((w) => w.id === ward);
    const shifts = b.shifts.filter((s) => !at || s.ward === at.id);
    const people = b.people.filter((p) => !at || p.wardId === at.id);
    const supplies = b.supplies?.filter((c) => !at || c.ward === at.name) ?? null;
    const head = leadHead(shifts, people);
    const beds = bedOrder(people).filter((p) => (show === 'all' ? true : show === 'wants' ? wants(p) : !p.level || p.level.old));
    const weeks = b.wards.filter((w) => !at || w.id === at.id).map((w) => b.week[w.id]!).filter(Boolean);
    const sum = (k: 'there' | 'missing') => (weeks[0]?.labels ?? []).map((_, i) => weeks.reduce((n, w) => n + w[k][i]!, 0));
    const series = [{ name: 'Planned', values: sum('there') }, { name: 'Missing', values: sum('missing') }];
    const missing = shifts.reduce((n, s) => n + s.missing, 0);
    const name = (s: LeadShift) => (at || b.wards.length < 2 ? null : b.wards.find((w) => w.id === s.ward)!.name);
    const next = shifts.filter((s) => !s.now);
    const soon = next.reduce((n, s) => n + s.missing, 0);
    // Whoever misses somebody first.
    const list = (of: LeadShift[]) => <ul className="grid items-start gap-4 md:grid-cols-2 xl:grid-cols-3">{[...of].sort((x, y) => x.from.localeCompare(y.from) || y.missing - x.missing).map((s) => <Shift key={`${s.ward}/${s.shift}/${s.day}`} s={s} ward={name(s)} lead={b.can.lead} />)}</ul>;
    return (
        <CentreShell at="beds" title="The ward now" frame={frame}>
            <BedTabs at="lead" can={{ setup: false, names: true, ask: false, give: false, end: false, clean: false, plan: b.can.lead }} />
            {b.wards.length > 1 && <div className="mb-4"><Chips label="Ward" options={[['', 'All'], ...b.wards.map((w): [string, string] => [w.id, w.name])]} value={ward} onPick={setWard} /></div>}
            <section data-area={head.state === 'bad' ? 'store' : head.state === 'look' ? 'day' : 'money'} className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p><FreshLine at={b.at} stale={stale} /></section>
            {(!b.levels || b.risks === 0) && <p className="mt-4 rounded-2xl bg-[#fff1cf] p-4"><b>{b.levels ? 'No risk is written yet.' : 'No level of care is signed yet.'}</b> Your hospital writes them first, and somebody else signs. No number and no risk comes from us.</p>}
            <Tiles tiles={[{ area: 'store', icon: UserRoundX, value: String(missing), label: 'Nurses missing', note: 'In the next 36 hours' }, { area: 'centres', icon: BedDouble, value: String(people.length), label: 'People here', note: people.some((p) => !p.level) ? `${people.filter((p) => !p.level).length} without a level` : 'All have a level' }, { area: 'support', icon: ShieldAlert, value: String(people.reduce((n, p) => n + riskLate(p), 0)), label: 'Risks to look at again', note: `${people.reduce((n, p) => n + p.risks.length, 0)} stand at beds` }, { area: 'day', icon: Boxes, value: supplies === null ? 'Not here' : String(supplies.reduce((n, c) => n + c.low.length, 0)), label: 'Things that are low' }]} />
            <h2 className="mt-6 mb-3 flex items-center gap-2 text-2xl"><UsersRound size={26} aria-hidden />Staff against need</h2>
            {shifts.length === 0 ? <p>Write down the shifts of the wards first.</p> : <>{list(shifts.filter((s) => s.now))}{next.length > 0 && <><Button quiet className="my-4 max-sm:w-full" icon={later ? ChevronUp : ChevronDown} aria-expanded={later} onClick={() => setLater(!later)}>{later ? 'Hide the next shifts' : `Show the next shifts${soon > 0 ? ` (${soon} missing)` : ''}`}</Button>{later && list(next)}</>}</>}
            <p className="mt-3 text-mute">Later shifts are counted with the people who lie here now. The page only counts. Whether a ward is safe, a person decides.</p>
            <h2 className="mt-6 mb-3 flex items-center gap-2 text-2xl"><ShieldAlert size={26} aria-hidden />Risks by bed</h2>
            <Chips label="Show" options={[['all', 'All'], ['wants', 'Somebody is needed'], ['level', 'No level today']] as ['all' | 'wants' | 'level', string][]} value={show} onPick={setShow} />
            {beds.length === 0 ? <p className="mt-3">Nobody here.</p> : <ul className="mt-3 grid gap-4 md:grid-cols-2 xl:grid-cols-3">{beds.map((p) => <Bed key={p.id} p={p} grade={b.can.grade} />)}</ul>}
            {b.elsewhere > 0 && <p className="mt-3 text-mute">{b.elsewhere} {b.elsewhere === 1 ? 'person lies' : 'people lie'} on other wards.</p>}
            {supplies && <Supplies all={supplies} />}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="The next 7 days" note="With the number that a ward always needs" first="Day" labels={weeks[0]?.labels ?? []} series={series}><ColumnChart label="Nurses planned and missing" labels={weeks[0]?.labels ?? []} series={series} /></ChartCard>
                {b.levels && <Card title="How much care people need" note="People for each level"><BarList rows={byLevel(b.levels, people)} /></Card>}
            </div>
            <div className="mt-4 flex flex-wrap gap-2.5">{b.can.report && <Button quiet icon={MessageCircleWarning} className="max-sm:w-full" onClick={() => router.visit('/centre/safety')}>Report that something went wrong</Button>}{b.can.rules && <Button quiet icon={Settings2} className="max-sm:w-full" onClick={() => router.visit('/centre/beds/lead/rules')}>Levels, numbers and risks of the hospital</Button>}</div>
        </CentreShell>
    );
}
