import { planHead, sameDay, wardCounts, wardNeeds, wardStates, type ReadyLine, type WardPlanPage, type WardRow } from '@bwm/domain/ward-plan';
import { router, useForm } from '@inertiajs/react';
import { BedDouble, CalendarDays, CircleCheckBig, GitCompareArrows, ListChecks, MessageCircleQuestion, Plus, Trash2, UserRoundCheck } from 'lucide-react';
import { useState } from 'react';
import { BedTabs } from '@/kit/beds';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small, taken, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { Questions } from '@/kit/wardplan';

/** One list for all wards, in the words of the hospital. We propose nothing. */
function ReadyForm({ list, onDone }: { list: ReadyLine[]; onDone?: () => void }) {
    const form = useForm<{ lines: { key: string | null; words: string }[] }>({ lines: list.length ? list : [{ key: null, words: '' }] });
    const errors = form.errors as Record<string, string | undefined>;
    const put = (lines: { key: string | null; words: string }[]) => { form.setData('lines', lines); form.clearErrors(); };
    const lines = form.data.lines;
    return (
        <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post('/centre/ward-plan', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone?.(); } }); }}>
            {lines.map((l, i) => <Field key={i} label={`Thing ${i + 1}`} htmlFor={`l-${i}`} error={errors[`lines.${i}.words`]}><div className="flex gap-2"><input id={`l-${i}`} className="min-w-0 flex-1" maxLength={160} autoComplete="off" value={l.words} onChange={(e) => put(lines.map((x, n) => (n === i ? { ...x, words: e.target.value } : x)))} /><Button quiet icon={Trash2} className={small} disabled={lines.length === 1} aria-label={`Take out thing ${i + 1}`} onClick={() => put(lines.filter((_, n) => n !== i))} /></div></Field>)}
            {wrong(errors.lines)}
            <Button quiet icon={Plus} className="justify-self-start" onClick={() => put([...lines, { key: null, words: '' }])}>One more thing</Button>
            <div className="flex flex-wrap gap-2.5">{onDone && <Button quiet onClick={onDone}>Back</Button>}<Button type="submit" disabled={form.processing}>Use this list for every ward</Button></div>
        </form>
    );
}

function WardCard({ w }: { w: WardRow }) {
    const s = wardStates[w.state];
    const needs = wardNeeds(w);
    return (
        <li data-area={s.area} data-testid="ward" className="flex min-w-0 flex-col rounded-3xl border-[1.5px] border-line p-4">
            <div className="flex flex-wrap items-start justify-between gap-2"><h3 className="min-w-0 text-xl break-words">{w.name}</h3><Pill area={w.late ? 'store' : s.area}>{w.late ? 'The day has passed' : s.words}</Pill></div>
            {w.state !== 'live' && <p className="mt-1 text-lg">{w.goes ? <b>{day(w.goes)}</b> : w.back ? 'Went back to its old way' : 'No day yet'}{w.moved > 0 && <span className="text-mute">, moved {w.moved === 1 ? 'once' : `${w.moved} times`}</span>}</p>}
            {w.state !== 'live' && w.of > 0 && <><div className="mt-2 h-3 overflow-hidden rounded-full bg-line" role="img" aria-label={`${w.done} of ${w.of} ready`}><span className="block h-full rounded-full bg-k" style={{ width: `${(w.done / w.of) * 100}%` }} /></div><p className="text-mute">{w.done} of {w.of} ready</p></>}
            <p className="mt-1.5">{w.champions === 0 ? 'No champion yet' : `${w.champions} ${w.champions === 1 ? 'champion' : 'champions'}`}{w.asked > 0 && `, ${w.asked} asked`}{w.open > 0 && `, ${w.open} ${w.open === 1 ? 'question waits' : 'questions wait'}`}</p>
            {needs.length > 0 && <ul className="mt-1.5 grid gap-1">{needs.map((n) => <li key={n} className="flex gap-2 break-words"><span aria-hidden className="mt-2.5 size-1.5 shrink-0 rounded-full bg-ink" />{n}</li>)}</ul>}
            <Button quiet={w.state === 'live'} className={`${small} mt-3 self-start max-sm:w-full`} aria-label={`Open ${w.name}`} onClick={() => router.visit(`/centre/ward-plan/${w.id}`)}>Open</Button>
        </li>
    );
}

/** All wards on one page. The hospital decides which one comes when. */
export default function WardsLive({ plan: p, ...frame }: CentreFrame & { plan: WardPlanPage }) {
    const [edit, setEdit] = useState(false);
    const head = planHead(p, day);
    const n = wardCounts(p.wards);
    const twice = sameDay(p.wards);
    const values = [{ name: 'Wards', values: p.line.wards }];
    return (
        <CentreShell at="beds" title="Ward by ward" frame={frame}>
            <BedTabs at="wardplan" can={{ ask: false, setup: false }} />
            {p.asked.map((a) => <section key={a.id} aria-label="You are asked" data-area="support" className="mb-4 flex flex-wrap items-center gap-3 rounded-3xl bg-k-tint p-4"><UserRoundCheck aria-hidden className="shrink-0 text-k max-sm:hidden" /><p className="min-w-48 flex-1"><b className="font-head text-lg">Do you want to be a champion of {a.ward}, {a.shift}?</b><br />Colleagues ask you first. You may say no, and nobody asks why.</p>
                <div className="flex gap-2.5 max-sm:w-full max-sm:[&>button]:flex-1"><Button quiet aria-label={`No: ${a.ward}, ${a.shift}`} onClick={() => router.post(`/centre/ward-plan/champions/${a.id}/no`, {}, { preserveScroll: true })}>No</Button><Button aria-label={`Yes: ${a.ward}, ${a.shift}`} onClick={() => router.post(`/centre/ward-plan/champions/${a.id}/yes`, {}, { preserveScroll: true })}>Yes</Button></div></section>)}
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{head.title}</h2><p className="mt-1 text-lg break-words">{head.text}</p><p className="mt-2 text-mute">This page switches nothing on. Your hospital decides, ward by ward.</p></section>
            <Tiles tiles={[
                { area: 'money', icon: CircleCheckBig, value: String(n.live), label: 'Work with it', note: `Of ${p.wards.length} wards` }, { area: 'centres', icon: GitCompareArrows, value: String(n.pilot), label: 'Try it', note: 'Beside the old system' },
                { area: 'day', icon: CalendarDays, value: String(n.date), label: 'Have a day', note: n.none ? `${n.none} without one` : undefined }, { area: 'store', icon: MessageCircleQuestion, value: String(n.open), label: 'Questions wait' },
            ]} />
            {twice.map((t) => <p key={t.day} className="mt-3 rounded-2xl bg-[#fff1cf] p-3.5 break-words"><b>{t.wards.join(' and ')} begin on the same day,</b> {day(t.day)}. Are there enough people to help both?</p>)}
            {p.list.length === 0 && <Card area="centres" title="What has to be ready before a ward begins?" note="Your hospital writes it once, and it counts for every ward. We have no list" className="mt-4">{p.may.run ? <ReadyForm list={[]} /> : <p>Your ward manager can write it.</p>}</Card>}
            <section aria-label="Wards" className="mt-4">{p.wards.length === 0 ? <Card title="No ward yet"><Button icon={BedDouble} onClick={() => router.visit('/centre/beds/setup')}>Write down the wards</Button></Card> : <ul className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">{p.wards.map((w) => <WardCard key={w.id} w={w} />)}</ul>}</section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="Wards that work with it" note="By the end of each week. Light: planned, and it can still move" first="Week from" labels={p.line.labels} series={values}>{p.line.labels.length ? <ColumnChart label="Wards that work with it, by week" labels={p.line.labels} series={values} now={p.line.now} /> : <p>No ward has a day yet.</p>}</ChartCard>
                {p.list.length > 0 && <Card area="centres" title="What has to be ready" note="The same list for every ward" action={p.may.run && !edit ? <Button quiet icon={ListChecks} className={small} onClick={() => setEdit(true)}>Change</Button> : undefined}>{edit ? <ReadyForm list={p.list} onDone={() => setEdit(false)} /> : <ul className="grid gap-1.5">{p.list.map((l) => <li key={l.key} className="flex gap-2.5 break-words"><span aria-hidden className="mt-2.5 size-1.5 shrink-0 rounded-full bg-k" />{l.words}</li>)}</ul>}</Card>}
            </div>
            <Questions rows={p.questions} answer={p.may.answer} />
        </CentreShell>
    );
}
