import { newKey } from '@bwm/domain/bill';
import { allergyText, trayWords } from '@bwm/domain/hospital-day';
import { leftWhy, trayCounts, trayStep, type LeftWhy, type TrayPage, type TrayRow } from '@bwm/domain/hospital-jobs';
import { router, useForm } from '@inertiajs/react';
import { Ban, Check, TriangleAlert, Utensils, UtensilsCrossed } from 'lucide-react';
import { useState } from 'react';
import { FreshLine } from '@/kit/beds';
import { CentreShell } from '@/kit/CentreShell';
import { JobTabs } from '@/kit/jobs';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Tick } from '@/kit/review';
import { Chips, small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';
import { useLive } from '@/kit/useLive';

function One({ r, meal }: { r: TrayRow; meal: string }) {
    const [does, setDoes] = useState<'' | 'left' | 'again'>('');
    const form = useForm({ asked: false as boolean, key: newKey() });
    const step = trayStep(r);
    const send = (more: { brought: boolean; why?: LeftWhy }) => { form.transform((d) => ({ ...d, ...more, meal })); form.post(`/centre/jobs/trays/${r.id}`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) { setDoes(''); form.setData({ asked: false, key: newKey() }); } } }); };
    const over = r.tray !== null && does !== 'again';
    return (
        <li aria-label={`${r.place ?? 'No bed'}, ${r.name}`} data-area={over ? 'money' : step === 'stop' ? 'support' : step === 'ask' ? 'store' : 'centres'} className={`rounded-3xl border-2 p-4 ${over ? 'border-line' : step === 'stop' ? 'border-bad bg-[#fff5f6]' : step === 'none' ? 'border-line' : step === 'ask' ? 'border-[#8a5a00] bg-[#fff8e6]' : 'border-line bg-white'}`}>
            <p className="text-lg font-semibold">{r.place ?? 'No bed yet'}</p><h3 className="text-2xl break-words">{r.name}</h3><p>Born {day(r.born)}</p>
            <p className="mt-2 font-head text-xl font-bold break-words">{r.state === 'dish' ? r.dish : trayWords[r.state]}</p>{r.kind && <p><b>Kind of food:</b> {r.kind}</p>}{r.words && <p className="break-words"><b>From the ward:</b> {r.words}</p>}
            {r.allergies.length > 0 && <p className="mt-2 rounded-xl border-2 border-bad px-2.5 py-1.5 break-words"><b>Allergies:</b> {allergyText(r.allergies)}</p>}
            {over ? <div className="mt-3 flex flex-wrap items-center gap-2.5"><Pill area={r.tray!.kind === 'brought' ? 'money' : 'store'}>{r.tray!.kind === 'brought' ? 'Brought' : `Not brought: ${r.tray!.why}`}</Pill><span className="text-mute">{r.tray!.at.slice(11)}, {r.tray!.by}</span><Button quiet className={small} aria-label={`Change it: ${r.name}`} onClick={() => setDoes('again')}>Change it</Button></div>
                : does === 'left' ? <div className="mt-3 grid gap-3"><Chips label="Why not?" options={Object.entries(leftWhy) as [LeftWhy, string][]} value="" onPick={(why) => send({ brought: false, why })} /><Button quiet className={small} onClick={() => setDoes('')}>Back</Button></div>
                : <div className="mt-3 grid gap-2.5">
                    {step === 'stop' ? <p className="flex items-start gap-2 text-lg font-bold text-bad"><Ban size={24} aria-hidden className="mt-0.5 shrink-0" />Stop. Leave nothing here, also no water.</p> : step === 'none' ? <p>No tray for this person now.</p> : <>
                        {step === 'ask' && <><p className="flex items-start gap-2 font-semibold"><TriangleAlert size={20} aria-hidden className="mt-0.5 shrink-0" />{r.same.length > 0 ? `The word "${r.same.join(', ')}" stands in the dish and in the allergies.` : r.late ? 'Something changed after the kitchen began.' : 'Nobody chose something that fits.'} Ask the ward first.</p><Tick on={form.data.asked} onChange={(v) => form.setData('asked', v)}>I asked the ward, and this tray is right</Tick></>}
                        <Button icon={Check} className="min-h-16 w-full text-xl" disabled={form.processing || (step === 'ask' && !form.data.asked)} aria-label={`Brought: ${r.name}`} onClick={() => send({ brought: true })}>Brought</Button></>}
                    <Button quiet className={small} aria-label={`Not brought: ${r.name}`} onClick={() => setDoes('left')}>Not brought</Button></div>}
        </li>
    );
}

/** Nothing to do any more at this bed. */
const over = (r: TrayRow) => Number(r.tray !== null || trayStep(r) === 'none');

/** At the bed: who gets this tray, and who must not eat now. It reads the list as it is at this moment. */
export default function Trays({ list: k, ...frame }: CentreFrame & { list: TrayPage }) {
    const { stale } = useLive('list', k, 15);
    const wards = [...new Set(k.rows.map((r) => r.ward))];
    const [ward, setWard] = useState(wards[0] ?? '');
    const rows = k.rows.filter((r) => r.ward === ward).sort((a, b) => over(a) - over(b));
    const [c, all] = [trayCounts(rows), trayCounts(k.rows)];
    const meal = k.meals.find((m) => m.id === k.meal);
    return (
        <CentreShell at="jobs" title="Trays" frame={frame}>
            <JobTabs at="trays" can={{ jobs: true, leaving: frame.leaving != null }} />
            {!meal ? <Card title="No meals yet"><p>Your hospital writes its own meals and dishes. None come from us.</p></Card> : <>
                <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{c.open === 0 ? `${ward || meal.name}: every tray is brought` : `${c.open} ${c.open === 1 ? 'tray' : 'trays'} for ${ward}`}</h2><p className="mt-1 text-lg">{meal.name}, today at {meal.at}. Ask for the name before you put it down.</p><FreshLine at={k.at.slice(11)} stale={stale} /></section>
                <div className="mt-4 grid gap-3"><Chips label="Which ward?" options={wards.map((w) => [w, `${w || 'No ward'} (${trayCounts(k.rows.filter((r) => r.ward === w)).open})`] as [string, string])} value={ward} onPick={setWard} />{k.meals.length > 1 && <Chips label="Which meal?" options={k.meals.map((m) => [m.id, `${m.name}, ${m.at}`] as [string, string])} value={k.meal} onPick={(m) => router.visit(`/centre/jobs/trays?meal=${m}`, { preserveScroll: true, preserveState: true })} />}</div>
                <ul className="mt-4 grid items-start gap-4 md:grid-cols-2 xl:grid-cols-3">{rows.map((r) => <One key={r.id} r={r} meal={meal.id} />)}</ul>{k.rows.length === 0 && <p className="mt-4">Nobody has a bed now.</p>}
                <Tiles tiles={[{ area: 'centres', icon: Utensils, value: String(all.open), label: 'Still to bring', note: 'All wards' }, { area: 'money', icon: Check, value: String(all.brought), label: 'Brought' }, { area: 'store', icon: UtensilsCrossed, value: String(all.left), label: 'Not brought' }, { area: 'support', icon: Ban, value: String(all.stop), label: 'Must not eat now' }]} />
                <p className="mt-4 rounded-2xl bg-[#fff1cf] p-3.5"><b>The program compares words, not food.</b> No sign does not mean that a dish is safe. When you are not sure, ask the ward.</p></>}
        </CentreShell>
    );
}
