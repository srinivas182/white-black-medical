import { land } from '@bwm/domain/place';
import { lensWords, otherForm, power, type EyeSaid, type GlassesPaper } from '@bwm/domain/specialists';
import { day } from './money';

const cell = 'border border-line px-2 py-2 text-center tabular-nums';
/** Both eyes, always with + or −. Right stands first, as everywhere in the world. */
export function LensTable({ right, left }: { right: EyeSaid; left: EyeSaid }) {
    const near = !!(right.add || left.add);
    const rows: [string, EyeSaid][] = [['Right', right], ['Left', left]];
    return (
        <div className="@container">
            <table className="hidden w-full border-collapse text-lg @min-[30rem]:table print:table"><thead><tr>{['Eye', 'Sphere', 'Cylinder', 'Axis', ...(near ? ['For near'] : [])].map((h) => <th key={h} scope="col" className="border border-line bg-k-tint px-2 py-1.5 text-base">{h}</th>)}</tr></thead><tbody>{rows.map(([n, e]) => <tr key={n}><th scope="row" className="border border-line px-2 py-2">{n}</th><td className={cell}>{power(e.sphere) || '–'}</td><td className={cell}>{power(e.cylinder) || '–'}</td><td className={cell}>{e.axis ? `${e.axis}°` : '–'}</td>{near && <td className={cell}>{power(e.add) || '–'}</td>}</tr>)}</tbody></table>
            <div className="grid grid-cols-2 gap-2 @min-[30rem]:hidden print:hidden">{rows.map(([n, e]) => <dl key={n} className="rounded-2xl bg-k-tint p-3"><dt className="font-head text-lg font-bold">{n} eye</dt>{([['Sphere', power(e.sphere)], ['Cylinder', power(e.cylinder)], ['Axis', e.axis && `${e.axis}°`], ['For near', power(e.add)]] as const).filter(([, v]) => v).map(([k, v]) => <dd key={k} className="flex justify-between gap-2"><span>{k}</span><b className="tabular-nums">{v}</b></dd>)}</dl>)}</div>
        </div>
    );
}

/** What Board Notice 373 of 2022 asks for, and nothing about health that a laboratory does not need. */
export function GlassesArticle({ p, number, signed, stopped }: { p: GlassesPaper; number: number | null; signed: 'paper' | 'service' | 'practice'; stopped?: string }) {
    const [r, l] = [otherForm(p.right), otherForm(p.left)];
    const heights = p.right.height || p.left.height;
    return (
        <article aria-label="Prescription for glasses" className="rounded-3xl border-[1.5px] border-line bg-white p-4 sm:p-7 print:rounded-none print:border-0 print:p-0">
            {signed === 'practice' && <p className="mb-4 border-2 border-ink p-2 text-center font-bold">PRACTICE ONLY. NOT A REAL PRESCRIPTION.</p>}
            {stopped && <p className="mb-4 border-2 border-bad p-2 text-center font-bold text-bad">STOPPED. DO NOT USE. {stopped}</p>}
            <header className="flex flex-wrap justify-between gap-4 border-b-2 border-ink pb-4"><div className="min-w-0"><p className="font-head text-2xl font-bold break-words">{p.centre}</p><p className="whitespace-pre-line">{p.address}</p>{p.phone && <p>Phone {p.phone}</p>}</div><div className="sm:text-right"><p className="font-head text-2xl font-bold">Glasses{number !== null && ` ${number}`}</p><p>Eyes tested on {day(p.tested)}</p><p><b>Good until {day(p.until)}</b></p></div></header>
            <div className="grid gap-4 py-4 sm:grid-cols-2 print:grid-cols-2"><div><p className="text-mute">Patient</p><p className="text-lg font-bold break-words">{p.patient.name}</p><p>Born {day(p.patient.birthDate)}</p></div><div><p className="text-mute">Optometrist</p><p className="text-lg font-bold break-words">{p.prescriber.name}</p><p>{p.prescriber.qualification}, {land().offices.council.name} {p.prescriber.registration}</p></div></div>
            <LensTable right={p.right} left={p.left} />
            {(r || l) && <p className="mt-2 text-mute">The same lens in the other form: {[r && `right ${power(r.sphere)} / ${power(r.cylinder)} × ${r.axis}°`, l && `left ${power(l.sphere)} / ${power(l.cylinder)} × ${l.axis}°`].filter(Boolean).join('; ')}.</p>}
            <dl className="mt-4 grid gap-x-6 gap-y-2 sm:grid-cols-2 print:grid-cols-2">
                {([['Middle of the nose to the pupil', `Right ${p.right.half} mm, left ${p.left.half} mm`], ...(heights ? [['Height of the lower part', `Right ${p.right.height || '–'} mm, left ${p.left.height || '–'} mm`]] : []), ['Kind', lensWords[p.kind] ?? ''], ['Lens', p.lens], ...(p.extras ? [['Extras', p.extras]] : []), ...(p.advice ? [['How to wear them', p.advice]] : [])] as [string, string][]).map(([k, v]) => <div key={k}><dt className="text-mute">{k}</dt><dd className="font-semibold break-words">{v}</dd></div>)}
            </dl>
            <p className="mt-4">Only for glasses. Contact lenses need another test and another prescription.</p>
            {signed === 'paper' ? <p className="mt-16 max-w-sm border-t-2 border-ink pt-2">Signature of {p.prescriber.name}, by hand. Signed on {day(p.day)}</p> : <p className="mt-5"><b>Signed electronically</b> by {p.prescriber.name} on {day(p.day)}. A print is only a copy.</p>}
        </article>
    );
}
