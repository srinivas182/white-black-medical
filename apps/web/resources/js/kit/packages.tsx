import { say as sayIt, t } from '@bwm/domain/words';
import type { Area } from '@bwm/design';
import { newKey } from '@bwm/domain/bill';
import { packagePoints, packageStates, type PackageLine, type PackageOffer, type PackageState } from '@bwm/domain/package';
import { router, useForm } from '@inertiajs/react';
import { Check, CircleCheck, Hourglass, Package, Undo2, type LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { day, money } from './money';
import { Button, Card, Pill } from './ui';

const looks: Record<PackageState, [Area, LucideIcon]> = { unpaid: ['day', Hourglass], open: ['money', CircleCheck], used: ['control', Check], ended: ['store', Undo2] };
export function PackagePill({ state }: { state: PackageState }) { return <Pill area={looks[state][0]} icon={looks[state][1]}>{sayIt(packageStates[state])}</Pill>; }

/** One dot per visit: full means still there. */
export function Dots({ left, visits }: { left: number; visits: number }) {
    return <span role="img" aria-label={t`${left} of ${visits} visits left`} className="flex flex-wrap gap-1.5">{Array.from({ length: visits }, (_, i) => <span key={i} className={`size-5 rounded-full border-2 border-k ${i < left ? 'bg-k' : 'bg-white'}`} />)}</span>;
}

/** What the patient has to know before paying ahead. */
export const Points = () => <ul className="grid gap-2.5">{packagePoints.map((p) => <li key={p.title} className="flex items-start gap-3"><Check aria-hidden className="mt-0.5 shrink-0 text-k" /><span><b>{sayIt(p.title)}.</b> {sayIt(p.text)}</span></li>)}</ul>;

/** In the file of a patient. */
export function PatientPackages({ patient, name, mine, offers, maySell }: { patient: string; name: string; mine: PackageLine[]; offers: PackageOffer[]; maySell: boolean }) {
    const [offer, setOffer] = useState<PackageOffer | null>(null);
    const form = useForm({ key: newKey(), told: false });
    const live = mine.filter((p) => ['open', 'unpaid'].includes(p.state));
    if (mine.length === 0 && (offers.length === 0 || !maySell)) return null;
    const sell = () => { form.transform((d) => ({ ...d, offer: offer!.id, expected: offer!.total }) as never); form.post(`/centre/patients/${patient}/packages`, { preserveScroll: true, preserveState: true }); };
    return (
        <Card area="money" title="Visits paid ahead" className="mt-4">
            {live.length === 0 && <p>None open.</p>}
            <ul className="grid gap-2.5 md:grid-cols-2">{live.map((p) => (
                <li key={p.id} className="grid gap-2 rounded-2xl bg-k-tint p-3.5">
                    <div className="flex flex-wrap items-center justify-between gap-2"><b className="font-head text-lg break-words">{p.name}</b><PackagePill state={p.state} /></div>
                    <Dots left={p.left} visits={p.visits} /><p>{p.service}, {p.left} of {p.visits} left</p>
                    <Button quiet className="!min-h-11 justify-self-start" aria-label={`Open the bill of ${p.name}`} onClick={() => router.visit(`/centre/bills/${p.bill}`)}>{p.toPay > 0 ? `${money(p.toPay)} to pay` : 'Open the bill'}</Button>
                </li>
            ))}</ul>
            {maySell && offers.length > 0 && !offer && <div className="mt-3 flex flex-wrap gap-2.5">{offers.map((o) => <Button key={o.id} quiet icon={Package} className="max-sm:w-full" onClick={() => setOffer(o)}>{`Sell ${o.name}, ${money(o.total ?? 0)}`}</Button>)}</div>}
            {offer && (
                <form noValidate className="mt-4 grid gap-4 rounded-3xl border-[1.5px] border-line p-4" onSubmit={(e) => { e.preventDefault(); sell(); }}>
                    <div><h3 className="text-xl break-words">{offer.name} for {name}</h3><p>{offer.visits} times {offer.service}, {money(offer.price ?? 0)} each. Together <b>{money(offer.total ?? 0)}</b>.</p></div>
                    <Points />
                    <label className="flex min-h-11 items-center gap-3 font-normal"><input type="checkbox" checked={form.data.told} onChange={(e) => { form.setData('told', e.target.checked); form.clearErrors(); }} className="!size-6 shrink-0" /><b>I have told this to the patient</b></label>
                    {form.errors.told && <p role="alert" className="font-semibold text-bad">{form.errors.told}</p>}
                    <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setOffer(null)}>Back</Button><Button type="submit" className="flex-1 sm:flex-none" disabled={form.processing}>Make the bill</Button></div>
                </form>
            )}
            {mine.length > live.length && <p className="mt-3 text-mute">Before: {mine.filter((p) => !live.includes(p)).map((p) => `${p.name} (${sayIt(packageStates[p.state]).toLowerCase()}, ${day(p.bought)})`).join('; ')}</p>}
        </Card>
    );
}
