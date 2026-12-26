import { cornerTeeth, setFor, toothWords, type Surface, type ToothNow } from '@bwm/domain/specialists';
import { useState } from 'react';
import { chip } from './passport';

type Teeth = Record<string, ToothNow[]>;
const paint = { problem: '#c81c37', work: '#3d55e0', gone: '#56607a' } as const;
const signs = { problem: '!', work: '✓', gone: '×' } as const;

/** Which of the four sides of the drawing is this one? The side to the middle points to the middle of the mouth. */
function sideOf(tooth: number, s: Surface): 'top' | 'bottom' | 'left' | 'right' | 'middle' {
    const corner = Math.floor(tooth / 10) % 4 || 4;
    const [upper, leftOfPage] = [corner <= 2, corner === 1 || corner === 4];
    if (s === 'O') return 'middle';
    if (s === 'B') return upper ? 'top' : 'bottom';
    if (s === 'L') return upper ? 'bottom' : 'top';
    return (s === 'M') === leftOfPage ? 'right' : 'left';
}
const shapes = { top: '2,2 42,2 31,13 13,13', bottom: '2,42 42,42 31,31 13,31', left: '2,2 13,13 13,31 2,42', right: '42,2 31,13 31,31 42,42', middle: '13,13 31,13 31,31 13,31' } as const;

/** A tooth from above: the biting side in the middle, the four other sides around it. */
export function ToothPicture({ tooth, now, size = 40 }: { tooth: number; now: ToothNow[]; size?: number }) {
    const gone = now.some((n) => n.look === 'gone');
    const whole = now.filter((n) => n.look !== 'gone' && !n.surfaces.length).at(-1);
    const fill = (k: keyof typeof shapes) => { const n = now.filter((x) => x.surfaces.some((s) => sideOf(tooth, s) === k)); const worst = n.find((x) => x.look === 'problem') ?? n[0]; return worst ? paint[worst.look] : '#fff'; };
    return (
        <svg viewBox="0 0 44 44" width={size} height={size} aria-hidden className="shrink-0" opacity={gone ? 0.45 : 1}>
            {(Object.keys(shapes) as (keyof typeof shapes)[]).map((k) => <polygon key={k} points={shapes[k]} fill={fill(k)} stroke="#56607a" strokeWidth="1.4" />)}
            {whole && <rect x="2" y="2" width="40" height="40" rx="5" fill="none" stroke={paint[whole.look]} strokeWidth="4.5" />}
            {gone && <path d="M4 4L40 40M40 4L4 40" stroke="#16203a" strokeWidth="3.5" />}
        </svg>
    );
}

/** The mouth, as you look at the patient. On a phone one corner at a time, so each tooth is big enough for a finger. */
export function Mouth({ teeth, planned, age, at, onPick }: { teeth: Teeth; planned: Set<number>; age: number; at: number | null; onPick: (n: number) => void }) {
    const [milk, setMilk] = useState(setFor(age) === 'milk');
    const [corner, setCorner] = useState(1);
    const worst = (n: number) => { const now = teeth[n] ?? []; return now.find((x) => x.look === 'problem') ?? now.at(-1); };
    const button = (n: number) => {
        const now = teeth[n] ?? [];
        const w = worst(n);
        return (
            <button key={n} type="button" aria-pressed={at === n} aria-label={`Tooth ${n}, ${toothWords(n)}. ${now.length ? now.map((x) => x.title).join(', ') : 'Nothing written down'}${planned.has(n) ? '. In a plan' : ''}`} onClick={() => onPick(n)}
                className={`grid min-h-20 min-w-11 justify-items-center gap-0.5 rounded-xl border-2 px-0.5 py-1.5 ${at === n ? 'border-k bg-k-tint' : planned.has(n) ? 'border-dashed border-k-light bg-white' : 'border-transparent hover:bg-k-tint'}`}>
                <span className="font-head font-bold">{n}</span><ToothPicture tooth={n} now={now} size={36} /><span className="h-5 text-sm leading-5 font-bold" style={{ color: w ? paint[w.look] : undefined }}>{w ? signs[w.look] : ''}</span>
            </button>
        );
    };
    const names = ['', 'Upper right', 'Upper left', 'Lower left', 'Lower right'];
    const count = (q: number) => cornerTeeth(q, milk).filter((n) => (teeth[n] ?? []).some((x) => x.look === 'problem')).length;
    return (
        <div className="@container">
            <div className="mb-3 flex flex-wrap items-center gap-2" role="group" aria-label="Which teeth"><button type="button" aria-pressed={!milk} className={chip(!milk)} onClick={() => setMilk(false)}>Adult teeth</button><button type="button" aria-pressed={milk} className={chip(milk)} onClick={() => setMilk(true)}>Milk teeth</button></div>
            <div className="hidden @min-[50rem]:block">
                <div className="flex justify-between text-mute"><span>Right side of the patient</span><span>Left side of the patient</span></div>
                {[[1, 2], [4, 3]].map(([a, b]) => <div key={a} className="grid grid-cols-2 border-line py-2 first:border-b-2 [&+&]:border-t-2">{[a!, b!].map((q, i) => <div key={q} className={`grid ${milk ? 'grid-cols-5' : 'grid-cols-8'} ${i ? 'border-l-2 border-line pl-2' : 'pr-2'}`}>{cornerTeeth(q, milk).map(button)}</div>)}</div>)}
            </div>
            <div className="@min-[50rem]:hidden">
                <div role="group" aria-label="Which corner" className="mb-3 grid grid-cols-2 gap-2">{[1, 2, 4, 3].map((q) => <button key={q} type="button" aria-pressed={corner === q} onClick={() => setCorner(q)} className={`min-h-14 rounded-2xl border-2 px-2 text-center font-semibold ${corner === q ? 'border-k bg-k-tint' : 'border-line'}`}>{names[q]}<span className="block text-mute">{count(q) ? `${count(q)} with a problem` : 'No problem'}</span></button>)}</div>
                <div className={`grid ${milk ? 'grid-cols-3' : 'grid-cols-4'} gap-1.5`}>{cornerTeeth(corner, milk).map(button)}</div>
            </div>
            <ul className="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-[0.95rem]">{([['problem', 'Needs something'], ['work', 'Work that is there'], ['gone', 'Missing or not through']] as const).map(([k, t]) => <li key={k} className="flex items-center gap-1.5"><b style={{ color: paint[k] }}>{signs[k]}</b>{t}</li>)}<li className="flex items-center gap-1.5"><span className="inline-block size-4 rounded border-2 border-dashed border-k-light" />In a plan</li></ul>
        </div>
    );
}
