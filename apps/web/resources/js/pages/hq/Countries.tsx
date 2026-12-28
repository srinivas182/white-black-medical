import { countrySays, type CountriesBoard, type CountryRow } from '@bwm/domain/country-kit';
import { router, useForm } from '@inertiajs/react';
import { CircleCheck, CircleHelp, Globe, MapPin, Plus, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

function Add({ onDone }: { onDone: () => void }) {
    const form = useForm({ title: '', code: '' });
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/hq/countries', { onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <div className="grid gap-4 sm:grid-cols-[2fr_1fr]"><Field label="Name of the country" htmlFor="c-title" error={form.errors.title}><input id="c-title" autoComplete="off" value={form.data.title} onChange={(e) => { form.setData('title', e.target.value); form.clearErrors('title'); }} /></Field>
                <Field label="Two letters" unit="for Kenya KE" htmlFor="c-code" error={form.errors.code}><input id="c-code" maxLength={2} autoComplete="off" value={form.data.code} onChange={(e) => { form.setData('code', e.target.value.toUpperCase()); form.clearErrors('code'); }} /></Field></div>
            <p>It begins empty. We never take over a rule from another country.</p>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Plus} disabled={form.processing}>Begin to prepare it</Button></div>
        </form>
    );
}

/** Four parts of one bar: checked, not checked, wrong, empty. */
export function ReadyBar({ r }: { r: Pick<CountryRow, 'checked' | 'said' | 'doubt' | 'empty'> }) {
    const parts = [[r.checked, 'bg-good', 'checked'], [r.said, 'bg-[#e0a100]', 'not checked yet'], [r.doubt, 'bg-bad', 'wrong'], [r.empty, 'bg-line', 'without an answer']] as const;
    return (
        <div><div role="img" aria-label={parts.map(([n, , w]) => `${n} ${w}`).join(', ')} className="flex h-3.5 gap-0.5 overflow-hidden rounded-full">{parts.map(([n, c, w]) => n > 0 && <span key={w} className={c} style={{ flex: n }} />)}</div>
            <p className="mt-1.5 flex flex-wrap gap-x-4 gap-y-1 text-mute">{parts.map(([n, c, w]) => n > 0 && <span key={w} className="inline-flex items-center gap-1.5"><span aria-hidden className={`size-2.5 rounded-full border border-mute ${c}`} />{n} {w}</span>)}</p></div>
    );
}

/** Each country with its rules, and what is missing before a centre may open there. */
export default function Countries({ page: p, ...frame }: HqFrame & { page: CountriesBoard }) {
    const [adding, setAdding] = useState(false);
    const real = p.rows.filter((r) => !r.test);
    const here = p.rows.find((r) => r.code === p.here);
    const sum = (k: 'checked' | 'said' | 'doubt' | 'empty') => real.reduce((n, r) => n + r[k], 0);
    const left = here ? p.all - here.checked : 0;
    return (
        <HqShell at="countries" title="Countries" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{here ? (left ? `${here.title}: ${left} of ${p.all} points are not checked` : `${here.title}: all ${p.all} points are checked`) : 'Countries'}</h2><p className="mt-1 text-lg">A person who knows the country checks each point. No country opens from here: the owners decide that.</p></div>
                {!adding && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => setAdding(true)}>Prepare a country</Button>}
            </section>
            {adding && <Card area="setup" title="Prepare a country" className="mt-4"><Add onDone={() => setAdding(false)} /></Card>}
            <Tiles tiles={[{ area: 'centres', icon: Globe, value: String(real.length), label: real.length === 1 ? 'Real country' : 'Real countries', note: p.rows.length > real.length ? 'And one that is made up, for tests' : undefined }, { area: 'money', icon: CircleCheck, value: String(sum('checked')), label: 'Points checked', note: `Of ${real.length * p.all}` }, { area: 'day', icon: CircleHelp, value: String(sum('said') + sum('empty')), label: 'Wait for somebody', note: `${sum('empty')} have no answer yet` }, { area: 'support', icon: TriangleAlert, value: String(sum('doubt')), label: 'Something is wrong' }]} />
            <div className="mt-4 grid items-start gap-4 xl:grid-cols-[1.5fr_1fr]">
                <Card area="centres" title="All countries"><ul className="grid gap-3">{p.rows.map((r) => { const s = countrySays(r); return (
                    <li key={r.code} data-testid="country" className="rounded-2xl border-[1.5px] border-line p-4"><div className="mb-2 flex flex-wrap items-center gap-2"><h3 className="min-w-40 flex-1 text-xl break-words">{r.title}</h3>{r.code === p.here && <Pill area="control">You are here</Pill>}<Pill area={s.area}>{s.words}</Pill></div>
                        {!r.test && <ReadyBar r={r} />}
                        <p className="mt-2 flex items-start gap-2"><MapPin size={18} aria-hidden className="mt-1 shrink-0" /><span className="break-words">{r.cells.length ? r.cells.map((c) => `${c.name}: ${c.place || 'nobody wrote down where the data stands'}, ${c.used} ${c.used === 1 ? 'centre' : 'centres'}`).join('. ') : r.test ? 'Only in our tests' : 'It has no cell of its own yet'}</span></p>
                        <Button quiet className="mt-3" aria-label={`Open ${r.title}`} onClick={() => router.visit(`/hq/countries/${r.code}`)}>Open</Button></li>); })}</ul></Card>
                <div className="grid min-w-0 gap-4">
                    <Card area="day" title="Who has to answer next" note="Points that are not checked, in real countries">{p.works.length ? <BarList rows={p.works} /> : <p>Nobody. All is checked.</p>}</Card>
                    <ChartCard title="Points checked per month" note="All real countries" first="Month" labels={p.months.labels} series={[{ name: 'Checked', values: p.months.checked }]}><ColumnChart label="Points checked per month" labels={p.months.labels} series={[{ name: 'Checked', values: p.months.checked }]} /></ChartCard>
                </div>
            </div>
        </HqShell>
    );
}
