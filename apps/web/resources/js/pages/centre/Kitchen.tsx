import { allergyText, byWard, fromWords, kitchenCounts, trayWords, type KitchenList, type Tray } from '@bwm/domain/hospital-day';
import { router } from '@inertiajs/react';
import { Ban, PhoneCall, Printer, Settings2, TriangleAlert, Utensils } from 'lucide-react';
import { useState } from 'react';
import { BedTabs } from '@/kit/beds';
import { at } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { BarList } from '@/kit/charts';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card } from '@/kit/ui';
import { useLive } from '@/kit/useLive';
import { cssText } from '@bwm/domain/ward-paper';
import { usePageCss } from '@/kit/wardpaper';

const tone: Record<Tray['state'], string> = { dish: 'border-line', no: 'border-line', nothing: 'border-bad bg-[#fff5f6]', unfit: 'border-bad bg-[#fff5f6]', open: 'border-[#8a5a00] bg-[#fff8e6]' };

/** One tray. The name and the birth date, because the next bed is only one step away. */
function One({ r }: { r: Tray }) {
    return (
        <li className={`grid break-inside-avoid content-start gap-1.5 rounded-2xl border-2 p-3.5 ${tone[r.state]}`}>
            <p className="text-mute">{r.place ?? 'No bed yet'}</p>
            <h3 className="text-xl break-words">{r.name}</h3><p>Born {day(r.born)}</p>
            <p className="font-head text-xl font-bold break-words">{r.state === 'dish' ? r.dish : trayWords[r.state]}</p>
            {r.state === 'unfit' && <p>Was chosen: {r.dish}</p>}
            {r.kind && <p><b>Kind of food:</b> {r.kind}</p>}{r.words && <p className="break-words"><b>From the ward:</b> {r.words}</p>}
            <p className={`rounded-xl border-2 px-2.5 py-1.5 break-words ${r.allergies.length ? 'border-bad' : 'border-line'}`}><b>Allergies:</b> {allergyText(r.allergies)}{r.allergies.length > 0 && <span className="text-mute"> ({[...new Set(r.allergies.map((a) => fromWords[a.from]))].join(', ')})</span>}</p>
            {r.same.length > 0 && <p className="flex items-start gap-2 font-semibold text-bad"><TriangleAlert size={20} aria-hidden className="mt-0.5 shrink-0" />The word "{r.same.join(', ')}" stands in both. Call the ward before it goes out.</p>}
            {r.late && <p className="font-semibold">Changed after the choice had ended. Look twice.</p>}
        </li>
    );
}

/** Who eats what at one meal. */
export default function Kitchen({ list: k, ...frame }: CentreFrame & { list: KitchenList }) {
    const { stale } = useLive('list', k, 30);
    const c = kitchenCounts(k.rows);
    const meal = k.meals.find((m) => m.id === k.meal);
    // Two quick taps on a slow line: the second one still knows the first.
    const [want, setWant] = useState({ day: k.day, meal: k.meal });
    const go = (d: string, m: string | null) => { setWant({ day: d, meal: m }); router.visit(`/centre/beds/kitchen?day=${d}${m ? `&meal=${m}` : ''}`, { preserveScroll: true, preserveState: true }); };
    usePageCss(`@page { size: A4; margin: 12mm 12mm 16mm; @bottom-left { content: ${cssText(`${meal?.name ?? 'Meals'}, ${day(k.day)}, as it was at ${k.at.slice(11)}. Names of patients: not into the normal bin`)}; font: 9pt sans-serif; } @bottom-right { content: "Page " counter(page) " of " counter(pages); font: 9pt sans-serif; } }`);
    const nothing = k.rows.filter((r) => r.state === 'nothing').length;
    return (
        <CentreShell at="beds" title="Meals" frame={frame}>
            <div className="print:hidden"><BedTabs at="kitchen" can={{ ask: false, setup: false }} day={!!frame.can.patientDay} shift={!!frame.can.wardShift} /></div>
            {meal ? <>
                <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{meal.name}, {k.day === k.days[0] ? 'today' : 'tomorrow'} at {meal.at}</h2><p className="mt-1 text-lg">{k.over ? 'The choice has ended.' : `Patients choose until ${at(k.ends!)}. The list still changes.`}</p>{stale ? <p role="alert" className="mt-2 font-semibold text-bad">Nothing new comes in. This list is from {k.at.slice(11)}. Look at your internet.</p> : <p className="mt-2 text-mute">Fresh at {k.at.slice(11)}</p>}</div><Button icon={Printer} className="min-h-14 max-sm:w-full print:hidden" onClick={() => window.print()}>Print the list</Button></section>
                <div className="mt-4 grid gap-3 print:hidden"><Chips label="Which day?" options={k.days.map((d, i) => [d, i === 0 ? 'Today' : 'Tomorrow'] as [string, string])} value={want.day} onPick={(d) => go(d, want.meal)} /><Chips label="Which meal?" options={k.meals.map((m) => [m.id, `${m.name}, ${m.at}`] as [string, string])} value={want.meal} onPick={(m) => go(want.day, m)} /></div>
                <Tiles tiles={[{ area: 'money', icon: Utensils, value: String(c.trays), label: 'To cook' }, { area: 'day', icon: PhoneCall, value: String(c.calls), label: 'Call the ward', note: 'Nobody chose, or it does not fit' }, { area: 'store', icon: Ban, value: String(nothing), label: 'Nothing to eat or drink' }, { area: 'control', icon: TriangleAlert, value: String(c.allergies), label: 'With an allergy' }]} />
                <p className="mt-4 rounded-2xl bg-[#fff1cf] p-3.5"><b>The program compares words, not food.</b> No sign does not mean that a dish is safe. Look at each allergy yourself. Where nobody wrote anything down, the ward asks the patient.</p>
                {c.dishes.length > 0 && <Card area="money" title="How many of each" className="mt-4"><BarList rows={c.dishes.map((d) => ({ name: d.name, value: d.many }))} /></Card>}
                {byWard(k.rows).map(([ward, rows]) => <section key={ward} aria-label={ward} className="mt-5"><h2 className="mb-2.5 text-2xl">{ward} <span className="font-body text-lg font-normal text-mute">{kitchenCounts(rows).trays} of {rows.length}</span></h2><ul className="grid gap-3 md:grid-cols-2 xl:grid-cols-3 print:grid-cols-2">{rows.map((r) => <One key={r.id} r={r} />)}</ul></section>)}
                {k.rows.length === 0 && <p className="mt-4">Nobody has a bed now.</p>}
            </> : <Card title="No meals yet"><p>Your hospital writes its own meals and dishes. None come from us.</p></Card>}
            {k.can.menu && <Button quiet icon={Settings2} className="mt-5 max-sm:w-full print:hidden" onClick={() => router.visit('/centre/beds/menu')}>{meal ? 'Change the menu' : 'Write the menu'}</Button>}
        </CentreShell>
    );
}
