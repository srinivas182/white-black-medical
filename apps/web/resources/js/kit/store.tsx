import type { Area } from '@bwm/design';
import { returnWords, shopGroups, stockWords, type ShopLine, type ShopProduct } from '@bwm/domain/shop';
import { Accessibility, Bandage, BadgeCheck, Bed, FlaskConical, HeartPulse, PackageCheck, PackageOpen, Refrigerator, RotateCcw, ScanLine, Scissors, ShieldCheck, Siren, SprayCan, Store, Syringe, TestTubes, Truck, Wrench, type LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { day, money } from './money';
import { IconBox, Pill } from './ui';

export const groupIcons: Record<string, LucideIcon> = { gloves: Bandage, needles: Syringe, checks: HeartPulse, tests: TestTubes, tools: Scissors, clean: SprayCan, furniture: Bed, emergency: Siren, pictures: ScanLine, laboratory: FlaskConical, moving: Accessibility, cold: Refrigerator };
export const groupArea = (key: string): Area => (shopGroups[key]?.area ?? 'store') as Area;

export function Photo({ src, alt, className = '', group = '' }: { src: string | null; alt: string; className?: string; group?: string }) {
    if (src) return <img src={src} alt={alt} loading="lazy" className={`bg-white object-contain ${className}`} />;
    const Icon = groupIcons[group] ?? PackageOpen;
    return <span role="img" aria-label={`${alt}, no photo yet`} data-area={groupArea(group)} className={`grid place-items-center bg-k-tint text-k ${className}`}><Icon size={40} aria-hidden /></span>;
}

export const StockPill = ({ p }: { p: Pick<ShopLine, 'stock' | 'days'> }) => <Pill area={p.stock === 'here' ? 'money' : 'day'} icon={p.stock === 'here' ? PackageCheck : Truck}>{stockWords(p)}</Pill>;

/** A product in the list. The whole card is one link. */
export function ProductCard({ p, go }: { p: ShopLine; go: () => void }) {
    return (
        <button type="button" onClick={go} aria-label={`${p.name}, ${money(p.price)}`} className="flex h-full w-full min-w-0 overflow-hidden rounded-3xl border-[1.5px] border-line bg-white text-left hover:border-k-light sm:flex-col">
            <Photo src={p.photo} alt="" group={p.group} className="w-32 shrink-0 self-stretch !object-cover sm:h-44 sm:w-full" />
            <span className="flex min-w-0 flex-1 flex-col gap-1 p-3.5">
                <span className="font-head text-lg leading-tight font-bold break-words">{p.name}</span>
                <span className="text-mute break-words">{[p.brand, p.vendor.name].filter(Boolean).join(', ')}</span>
                <span className="mt-auto pt-1.5"><b className="num text-xl">{money(p.price)}</b> <span className="text-mute">{p.unit}</span></span>
                <span className="mt-1 -ml-0.5 [&>span]:whitespace-normal"><StockPill p={p} /></span>
            </span>
        </button>
    );
}

/** The whole product, as a centre sees it. HQ reads the same before it says yes. */
export function ProductFace({ p }: { p: ShopProduct }) {
    const [at, setAt] = useState(0);
    const rows: [LucideIcon, Area, string, string][] = [
        [Truck, p.stock === 'here' ? 'money' : 'day', stockWords(p), `Sent by ${p.vendor.name}, ${p.town}`],
        [RotateCcw, 'centres', 'Sending it back', returnWords(p)],
        ...(p.setup ? [[Wrench, 'control', 'Needs to be set up', 'The vendor comes to install it and shows your staff how it works.'] as [LucideIcon, Area, string, string]] : []),
        ...(p.warranty ? [[ShieldCheck, 'support', `Guarantee of ${p.warranty} months`, 'From the day it is delivered.'] as [LucideIcon, Area, string, string]] : []),
    ];
    return (
        <div className="grid items-start gap-4 lg:grid-cols-[1.05fr_1fr]">
            <div className="min-w-0">
                <Photo src={p.photos[at] ?? null} alt={`${p.name}, photo ${at + 1}`} group={p.group} className="aspect-[5/4] w-full rounded-3xl border-[1.5px] border-line" />
                {p.photos.length > 1 && <div className="mt-2.5 flex flex-wrap gap-2.5">{p.photos.map((src, i) => <button key={src} type="button" aria-label={`Photo ${i + 1}`} aria-pressed={i === at} onClick={() => setAt(i)} className={`size-16 overflow-hidden rounded-2xl border-2 ${i === at ? 'border-k' : 'border-line'}`}><img src={src} alt="" className="size-full object-cover" /></button>)}</div>}
            </div>
            <div className="min-w-0">
                <p className="text-mute">{[p.brand, p.code && `code ${p.code}`, `number ${p.number}`].filter(Boolean).join(', ')}</p>
                <h2 className="mt-1 text-3xl break-words">{p.name}</h2>
                <p className="mt-2.5"><b className="num text-4xl">{money(p.price)}</b> <span className="text-lg">{p.unit}</span></p>
                <p className="text-mute">{p.vat === null ? 'This vendor charges no VAT.' : `With ${money(p.vat)} VAT inside. You pay the vendor, not us.`}</p>
                <ul className="mt-4 grid gap-3">{rows.map(([icon, area, title, text]) => <li key={title} data-area={area} className="flex items-start gap-3"><IconBox icon={icon} size={36} /><span className="min-w-0"><b className="block">{title}</b><span className="break-words">{text}</span></span></li>)}</ul>
                <div className="mt-4 rounded-3xl bg-[#dcf6ea] p-4">
                    <p className="flex items-center gap-2 font-head text-lg font-bold"><BadgeCheck size={22} aria-hidden className="shrink-0" />{p.kind}</p>
                    {p.licences.length === 0 ? <p className="mt-1">{p.checked ? `We looked at this product on ${day(p.checked)}. It needs no licence.` : 'No licence is needed for this class.'}</p> : p.licences.map((l) => <p key={l.number + l.title} className="mt-1">{l.title}, number {l.number}, good until {day(l.ends)}.</p>)}
                </div>
                <h3 className="mt-5 text-xl">What it is</h3>
                <p className="mt-1.5 break-words whitespace-pre-line">{p.about}</p>
                {p.facts.length > 0 && <dl className="mt-3 grid gap-2">{p.facts.map((f, i) => <div key={i} className="flex flex-wrap justify-between gap-x-4 border-b border-line pb-2"><dt className="text-mute">{f.title}</dt><dd className="font-semibold break-words">{f.value}</dd></div>)}</dl>}
                <p className="mt-4 flex items-start gap-3"><IconBox icon={Store} area="store" size={36} /><span className="min-w-0"><b className="block break-words">{p.vendor.name}</b><span className="break-words">{p.about_vendor || p.town}</span></span></p>
            </div>
        </div>
    );
}
