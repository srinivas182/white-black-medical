import { newKey } from '@bwm/domain/bill';
import { measures } from '@bwm/domain/vitals';
import { filled, givenWords, itemTitle, measureOf, pilotRules, type ChartItem, type TypedItem } from '@bwm/domain/ward-pilot';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, EyeOff, Plus, Trash2 } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Tick } from '@/kit/calls';
import { small, wrong } from '@/kit/special';
import { Button, Card, Field } from '@/kit/ui';

interface Sheet { pilot: { id: string; system: string; ward: string }; stay: string; name: string; born: string; bed: string | null; first: string; today: string; yesterday: string }
const row = (kind: TypedItem['kind'] = '', at = ''): TypedItem => ({ id: newKey(), kind, words: '', value: '', at });

/** The chart of the old system. Ours is not shown, and the page does not even say how much we have. */
export default function WardPilotType({ sheet: s, ...frame }: CentreFrame & { sheet: Sheet }) {
    const form = useForm<{ day: string; lines: TypedItem[]; all: boolean; key: string }>({ day: s.yesterday, lines: [row('systolic'), row('diastolic'), row('pulse')], all: false, key: newKey() });
    const errors = form.errors as Record<string, string | undefined>;
    const put = (lines: TypedItem[]) => { form.setData('lines', lines); form.clearErrors(); };
    const set = (i: number, more: Partial<TypedItem>) => put(form.data.lines.map((l, n) => (n === i ? { ...l, ...more } : l)));
    // A new line begins with the hour of the one before: most things are measured together.
    const add = (kind: TypedItem['kind']) => put([...form.data.lines, row(kind, kind === 'allergy' ? '' : form.data.lines.at(-1)?.at ?? '')]);
    const used = filled(form.data.lines);
    const send = () => { form.transform((d) => ({ ...d, lines: filled(d.lines).map((l) => ({ kind: l.kind, words: l.words, value: l.value, at: l.at || null })) }) as never); form.post(`/centre/pilot/${s.pilot.id}/people/${s.stay}`, { preserveScroll: true }); };
    const quick: [ChartItem['kind'], string][] = [...measures.filter((m) => !['pain', 'height'].includes(m.key)).map((m) => [m.key, m.title] as [ChartItem['kind'], string]), ['given', 'Medicine'], ['allergy', 'Allergy']];
    return (
        <CentreShell at="beds" title="The old chart" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/pilot/${s.pilot.id}`)}>Back to the pilot</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><p className="font-semibold">{s.pilot.ward}{s.bed && `, bed ${s.bed}`}</p><h2 className="text-3xl break-words">{s.name}</h2><p className="mt-1 text-lg">Born {day(s.born)}. Open this person in {s.pilot.system}, and type what stands there.</p><p className="mt-3 flex items-start gap-2.5"><EyeOff size={22} aria-hidden className="mt-0.5 shrink-0" /><span>Our chart is not shown here. Do not look at it before you are finished, else we only compare you with yourself.</span></p></section>
            <Card area="day" title={`What stands in ${s.pilot.system}?`} className="mt-4">
                <div className="mb-4 max-w-72"><Field label="Which day?" unit="the whole day" htmlFor="t-day" error={errors.day}><input id="t-day" type="date" min={s.first} max={s.today} value={form.data.day} onChange={(e) => { form.setData('day', e.target.value); form.clearErrors('day'); }} /></Field></div>
                <ul className="grid gap-3">{form.data.lines.map((l, i) => { const m = measureOf(l.kind); const n = used.findIndex((x) => x.id === l.id); const title = l.kind === '' ? 'Line' : itemTitle({ kind: l.kind, words: '' }).replace(/: ?$/, '') || 'Medicine'; const err = (k: string) => errors[`lines.${n}.${k}`]; return (
                    <li key={l.id} data-testid="typed-line" className="flex flex-wrap items-end gap-3 rounded-2xl border-[1.5px] border-line p-3.5">
                        {m ? <div className="min-w-44 flex-1"><Field label={m.title} unit={m.unit} htmlFor={`v-${i}`} error={err('value')}><input id={`v-${i}`} inputMode="decimal" maxLength={8} autoComplete="off" className="num" value={l.value} onChange={(e) => set(i, { value: e.target.value })} /></Field></div>
                            : <div className="min-w-44 flex-[2]"><Field label={l.kind === 'given' ? 'Medicine' : 'Allergy'} unit={l.kind === 'given' ? 'name and strength' : 'as it stands there'} htmlFor={`w-${i}`} error={err('words')}><input id={`w-${i}`} maxLength={120} autoComplete="off" value={l.words} onChange={(e) => set(i, { words: e.target.value })} /></Field></div>}
                        {l.kind === 'given' && <div className="min-w-40 flex-1"><Field label="What happened?" htmlFor={`g-${i}`} error={err('value')}><select id={`g-${i}`} value={l.value} onChange={(e) => set(i, { value: e.target.value })}><option value="">Choose</option>{Object.entries(givenWords).map(([k, w]) => <option key={k} value={k}>{w}</option>)}</select></Field></div>}
                        {l.kind !== 'allergy' && <div className="w-40"><Field label="Time" htmlFor={`a-${i}`} error={err('at')}><input id={`a-${i}`} type="time" value={l.at} onChange={(e) => set(i, { at: e.target.value })} /></Field></div>}
                        <Button quiet icon={Trash2} className={small} aria-label={`Take out line ${i + 1}, ${title}`} onClick={() => put(form.data.lines.filter((x) => x.id !== l.id))}>Take out</Button>
                    </li>); })}</ul>
                {wrong(errors.lines)}
                {form.data.lines.length < pilotRules.mostLines && <div className="mt-4"><p className="mb-1.5 font-semibold">One more line</p><div className="flex flex-wrap gap-2">{quick.map(([k, w]) => <Button key={k} quiet icon={Plus} className={small} onClick={() => add(k)}>{w}</Button>)}</div></div>}
                <div className="mt-5"><Tick on={form.data.all} onFlip={() => { form.setData('all', !form.data.all); form.clearErrors('all'); }}>Every measurement, medicine and allergy of this day in {s.pilot.system} stands here.</Tick>{wrong(errors.all)}</div>
                <Button className="mt-4 min-h-14 max-sm:w-full" disabled={form.processing} onClick={send}>Compare now ({used.length} {used.length === 1 ? 'line' : 'lines'})</Button>
            </Card>
        </CentreShell>
    );
}
