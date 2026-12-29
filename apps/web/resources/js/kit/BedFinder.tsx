import { sortBeds, type Fit, type LiveBed, type Mark } from '@bwm/domain/bed-board';
import { router } from '@inertiajs/react';
import { Check, Hourglass, Star } from 'lucide-react';
import { useState } from 'react';
import { Pill } from './ui';

/** Wishes in the words of the hospital. A tick shows at once. */
export function Wishes({ path, marks, value }: { path: string; marks: Mark[]; value: string[] }) {
    const [on, setOn] = useState(value);
    const flip = (id: string) => { const next = on.includes(id) ? on.filter((x) => x !== id) : [...on, id]; setOn(next); router.post(path, { wishes: next }, { preserveScroll: true, preserveState: true, onError: () => setOn(on) }); };
    if (marks.length === 0) return <p className="text-mute">Your hospital has not written what its beds have. That is done under Wards and shifts.</p>;
    return <div className="flex flex-wrap gap-2" role="group" aria-label="What the bed should have">{marks.map((m) => { const yes = on.includes(m.id); return <button key={m.id} type="button" role="checkbox" aria-checked={yes} onClick={() => flip(m.id)} className={`flex min-h-11 items-center gap-2 rounded-full border-2 px-4 font-semibold ${yes ? 'border-k bg-k text-white' : 'border-line bg-white'}`}>{yes && <Check size={18} aria-hidden />}{m.name}</button>; })}</div>;
}

const heads: Record<Fit, string> = { fits: 'Fits', free: 'Free, but look first', soon: 'Free soon' };

/** Every bed that can be used now or soon, the best first, and what stands against it. */
export function BedPick({ beds, marks, wishes, ward, value, onPick, later = false }: { beds: LiveBed[]; marks: Mark[]; wishes: string[]; ward: string | null; value: string; onPick: (b: LiveBed) => void; /** Beds that are not free yet can be chosen too. */ later?: boolean }) {
    const all = sortBeds(beds, marks, wishes, ward);
    const [more, setMore] = useState(false);
    return (
        <div className="grid gap-4">{(['fits', 'free', 'soon'] as Fit[]).map((f) => {
            const of = all.filter((x) => x.fit === f);
            const shown = more || f === 'fits' ? of : of.slice(0, 6);
            if (of.length === 0) return f === 'fits' ? <p key={f} className="rounded-2xl bg-[#fff1cf] p-3.5"><b>No free bed has everything.</b> Below stands what is missing.</p> : null;
            return (
                <section key={f} data-area={f === 'fits' ? 'money' : f === 'free' ? 'day' : 'control'} aria-label={heads[f]}><h3 className="mb-2 flex items-center gap-2 text-lg">{f === 'fits' ? <Star size={20} aria-hidden /> : f === 'soon' ? <Hourglass size={20} aria-hidden /> : null}{heads[f]} ({of.length})</h3>
                    <ul className="grid gap-2 sm:grid-cols-2">{shown.map(({ bed: b, why }) => {
                        const on = value === b.id;
                        const inside = <><span className="flex flex-wrap items-center justify-between gap-2"><b className="font-head text-lg break-words">{b.ward}, bed {b.name}</b>{on && <Check size={22} aria-hidden />}</span>{why.map((w) => <span key={w} className="block">{w}</span>)}{b.marks.length > 0 && <span className="mt-1.5 flex flex-wrap gap-1">{marks.filter((m) => b.marks.includes(m.id)).map((m) => <Pill key={m.id} area={wishes.includes(m.id) ? 'money' : 'setup'}>{m.name}</Pill>)}</span>}</>;
                        return <li key={b.id}>{f === 'soon' && !later ? <div className="h-full rounded-2xl border-2 border-dashed border-line p-3.5">{inside}</div> : <button type="button" aria-pressed={on} aria-label={`${b.ward}, bed ${b.name}${why.length ? `. ${why.join('. ')}` : ''}`} onClick={() => onPick(b)} className={`h-full min-h-14 w-full rounded-2xl border-2 p-3.5 text-left ${on ? 'border-k bg-k-tint outline-3 outline-offset-2 outline-ink' : 'border-line bg-white'}`}>{inside}</button>}</li>;
                    })}</ul>
                    {shown.length < of.length && <button type="button" className="mt-2 min-h-11 font-semibold underline" onClick={() => setMore(true)}>Show all {of.length}</button>}
                </section>
            );
        })}</div>
    );
}
