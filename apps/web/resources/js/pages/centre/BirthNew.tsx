import { newKey } from '@bwm/domain/bill';
import { birthPlaces, birthWays } from '@bwm/domain/people-care';
import type { SpecialPatient } from '@bwm/domain/specialists';
import { useForm } from '@inertiajs/react';
import { Check, Plus, Trash2 } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { Chips, PatientHero, wrong } from '@/kit/special';
import { Button, Card, Field } from '@/kit/ui';

const fresh = () => ({ name: '', sex: '', weight: '', length: '', head: '', apgar: ['', '', ''], words: '', died: false });
type One = ReturnType<typeof fresh>;

export default function BirthNew({ patient: p, today, ...frame }: CentreFrame & { patient: SpecialPatient; today: string }) {
    const form = useForm({ key: newKey(), day: today, time: '', place: '', way: '', weeks: '', loss: '', words: '', babies: [fresh()] });
    const errors = form.errors as Record<string, string>;
    const set = (k: 'day' | 'time' | 'place' | 'way' | 'weeks' | 'loss' | 'words', v: string) => { form.setData(k, v); form.clearErrors(); };
    const baby = (i: number, change: Partial<One>) => { form.setData('babies', form.data.babies.map((b, j) => (j === i ? { ...b, ...change } : b))); form.clearErrors(); };
    const number = (i: number, k: 'weight' | 'length' | 'head', label: string, unit: string) => <Field label={label} unit={unit} htmlFor={`${k}-${i}`} error={errors[`babies.${i}.${k}`]}><input id={`${k}-${i}`} inputMode="numeric" autoComplete="off" value={form.data.babies[i]![k]} onChange={(e) => baby(i, { [k]: e.target.value })} /></Field>;
    return (
        <CentreShell at="births" title="Write down a birth" frame={frame}>
            <PatientHero p={p} text="She is the mother." />
            <form noValidate className="mt-4 grid items-start gap-4 lg:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/births/new/${p.id}`); }}>
                <Card title="The birth">
                    <div className="grid gap-4">
                        <div className="grid grid-cols-2 gap-4"><Field label="Day" htmlFor="day" error={errors.day}><input id="day" type="date" max={today} value={form.data.day} onChange={(e) => set('day', e.target.value)} /></Field><Field label="Time" htmlFor="time" error={errors.time}><input id="time" type="time" value={form.data.time} onChange={(e) => set('time', e.target.value)} /></Field></div>
                        <Chips label="Where?" options={Object.entries(birthPlaces)} value={form.data.place} onPick={(k) => set('place', k)} error={errors.place} />
                        <Chips label="How?" options={Object.entries(birthWays)} value={form.data.way} onPick={(k) => set('way', k)} error={errors.way} />
                        <div className="grid grid-cols-2 items-end gap-4"><Field label="Weeks of the pregnancy" htmlFor="weeks" error={errors.weeks}><input id="weeks" inputMode="numeric" value={form.data.weeks} onChange={(e) => set('weeks', e.target.value)} /></Field><Field label="Blood lost" unit="ml, if known" htmlFor="loss" error={errors.loss}><input id="loss" inputMode="numeric" value={form.data.loss} onChange={(e) => set('loss', e.target.value)} /></Field></div>
                        <Field label="What else is good to know?" htmlFor="words"><textarea id="words" rows={3} maxLength={3000} value={form.data.words} onChange={(e) => set('words', e.target.value)} /></Field>
                    </div>
                </Card>
                <div className="grid gap-4">
                    {form.data.babies.map((b, i) => (
                        <Card key={i} title={form.data.babies.length > 1 ? `Baby ${i + 1}` : 'The baby'} action={form.data.babies.length > 1 && <Button quiet icon={Trash2} className="!min-h-11" aria-label={`Take out baby ${i + 1}`} onClick={() => form.setData('babies', form.data.babies.filter((_, j) => j !== i))}>{''}</Button>}>
                            <div className="grid gap-4">
                                <Field label="First name" unit="if there is one already" htmlFor={`name-${i}`} error={errors[`babies.${i}.name`]}><input id={`name-${i}`} maxLength={60} autoComplete="off" value={b.name} onChange={(e) => baby(i, { name: e.target.value })} /></Field>
                                <Chips label="Is it" options={[['female', 'A girl'], ['male', 'A boy'], ['other', 'Not clear yet']]} value={b.sex} onPick={(k) => baby(i, { sex: k })} error={errors[`babies.${i}.sex`]} />
                                <div className="grid grid-cols-1 items-end gap-4 sm:grid-cols-3">{number(i, 'weight', 'Weight', 'grams')}{number(i, 'length', 'Length', 'cm')}{number(i, 'head', 'Head', 'cm')}</div>
                                <fieldset><legend className="mb-1.5 font-semibold">Apgar points <span className="font-normal text-mute">(0 to 10, if known)</span></legend><div className="grid grid-cols-3 gap-2.5">{[1, 5, 10].map((m, j) => <label key={m}><span className="text-mute">{m} min</span><input aria-label={`Apgar after ${m} minutes`} inputMode="numeric" maxLength={2} value={b.apgar[j]} onChange={(e) => baby(i, { apgar: b.apgar.map((x, k) => (k === j ? e.target.value : x)) })} /></label>)}</div>{wrong([0, 1, 2].map((j) => errors[`babies.${i}.apgar.${j}`]).find(Boolean))}</fieldset>
                                <Field label="About the baby" htmlFor={`words-${i}`}><textarea id={`words-${i}`} rows={2} maxLength={1000} value={b.words} onChange={(e) => baby(i, { words: e.target.value })} /></Field>
                                <label className="flex min-h-11 items-center gap-3"><input type="checkbox" className="size-6 shrink-0" checked={b.died} onChange={(e) => baby(i, { died: e.target.checked })} /><span>This baby has died</span></label>
                            </div>
                        </Card>
                    ))}
                    {form.data.babies.length < 4 && <Button quiet icon={Plus} onClick={() => form.setData('babies', [...form.data.babies, fresh()])}>Another baby</Button>}
                    <Button type="submit" icon={Check} className="min-h-14" disabled={form.processing}>Write it down</Button>
                </div>
            </form>
        </CentreShell>
    );
}
