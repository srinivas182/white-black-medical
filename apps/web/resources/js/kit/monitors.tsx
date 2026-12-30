import { chart, ink } from '@bwm/design';
import { clockAfter, clockTicks, minutesFrom, numberTable, shownTime, spanWords, type NumbersFile, type SignLine } from '@bwm/domain/monitors';
import { Table2, TrendingUp } from 'lucide-react';
import { useState, type KeyboardEvent, type PointerEvent } from 'react';
import { useWidth } from './charts';
import { Button, Card } from './ui';

const H = 92;
/** From the top of one picture to the next: its title needs room above the highest number. */
const STEP = H + 42;
const LEFT = 44;
const RIGHT = 10;

/** Upper, middle and lower pressure belong into one picture. Everything else has its own. */
function groups(lines: SignLine[]): { title: string; unit: string; lines: SignLine[] }[] {
    const press = lines.filter((s) => s.key === 'upper' || s.key === 'lower' || s.key === 'middle');
    return lines.flatMap((s) => (press.includes(s) ? (s === press[0] ? [{ title: 'Blood pressure', unit: s.unit, lines: press }] : []) : [{ title: s.title, unit: s.unit, lines: [s] }]));
}

const lookOf = (typed: boolean, crossed: boolean) => (crossed ? ', crossed out' : typed ? ', typed' : '');

/** Dots, one for each minute. No line goes from dot to dot: between them nobody knows. */
export function Strips({ f }: { f: NumbersFile }) {
    const [ref, w] = useWidth();
    const [at, setAt] = useState<number | null>(null);
    const [table, setTable] = useState(false);
    const { from, minutes } = shownTime(f);
    const x = (m: number) => LEFT + ((w - LEFT - RIGHT) * m) / minutes;
    const xOf = (t: string) => x(minutesFrom(from, t));
    const ticks = clockTicks(from, minutes, Math.max(2, Math.floor((w - LEFT) / 62)));
    const all = groups(f.signs);
    const times = [...new Set(f.signs.flatMap((s) => s.points.map((p) => minutesFrom(from, p[0]))))].sort((a, b) => a - b);
    const near = (m: number) => times.reduce<number | null>((best, t) => (best === null || Math.abs(t - m) < Math.abs(best - m) ? t : best), null);
    const point = (e: PointerEvent<SVGSVGElement>) => { const m = ((e.clientX - e.currentTarget.getBoundingClientRect().left - LEFT) / (w - LEFT - RIGHT)) * minutes; const n = near(m); setAt(n !== null && Math.abs(n - m) <= Math.max(2, minutes / 40) ? n : null); };
    const keys = (e: KeyboardEvent) => {
        const i = at === null ? -1 : times.indexOf(at);
        if (e.key === 'ArrowRight') setAt(times[Math.min(times.length - 1, i + 1)] ?? null);
        else if (e.key === 'ArrowLeft') setAt(times[i < 0 ? times.length - 1 : Math.max(0, i - 1)] ?? null);
        else if (e.key === 'Escape') setAt(null);
        else return;
        e.preventDefault();
    };
    const here = at === null ? [] : f.signs.flatMap((s) => { return s.points.filter((q) => minutesFrom(from, q[0]) === at).map((p) => `${s.title} ${p[1]} ${s.unit}${lookOf(p[2] === 'typed', p[3])}`); });
    const rows = table ? numberTable(f.signs) : [];
    return (
        <Card title="Over time" note="One dot for each minute, as it came. Grey: nothing came" action={<Button quiet icon={table ? TrendingUp : Table2} className="!min-h-11 !px-3 !text-base" onClick={() => setTable(!table)} aria-label={table ? 'Over time: show chart' : 'Over time: show table'}>{table ? 'Chart' : 'Table'}</Button>}>
            {f.signs.length === 0 && <p>No number yet.</p>}
            {table ? <div className="max-h-[32rem] overflow-auto" tabIndex={0} role="region" aria-label="All numbers"><table className="w-full tabular-nums"><thead><tr className="border-b-[1.5px] border-line text-left"><th className="py-2 pr-3">Time</th>{f.signs.map((s) => <th key={`${s.key}${s.unit}`} className="min-w-24 py-2 pr-3 text-right align-bottom">{s.title}<span className="block font-normal text-mute">{s.unit}</span></th>)}</tr></thead><tbody>{rows.map((r) => <tr key={r.at} className="border-b border-line"><td className="py-1.5 pr-3">{r.at.slice(11)}</td>{r.cells.map((c, i) => <td key={i} className="pr-3 text-right">{c.length === 0 ? <span className="text-mute">–<span className="sr-only">nothing</span></span> : c.map((p) => <span key={p[2]} className={`block ${p[3] ? 'line-through' : ''}`}>{p[1]}{p[2] === 'typed' && ' (typed)'}{p[3] && <span className="sr-only">, crossed out</span>}</span>)}</td>)}</tr>)}</tbody></table></div>
                : f.signs.length > 0 && <div ref={ref} className="relative w-full">
                    <p aria-live="polite" className="mb-1 min-h-12 rounded-2xl bg-k-tint px-3 py-2">{at === null ? 'Touch the picture to read a minute.' : <><b className="num">{clockAfter(from, at)}</b> {here.join('; ')}</>}</p>
                    <svg width={w} height={all.length * STEP + 20} className="block max-w-full touch-pan-y" role="img" tabIndex={0} aria-label="Numbers over time. Use the left and right arrow keys to read each minute." onPointerMove={point} onPointerDown={point} onKeyDown={keys}>
                        {all.map((g, i) => <Strip key={g.title + g.unit} g={g} top={i * STEP + 30} x={xOf} f={f} at={at === null ? null : x(at)} right={w - RIGHT} />)}
                        {ticks.map((t) => <text key={t.at} x={Math.min(x(t.at), w - 20)} y={all.length * STEP + 12} textAnchor="middle" className="fill-mute text-[13px]">{t.words}</text>)}
                    </svg>
                    <ul className="mt-2 flex flex-wrap gap-x-4 gap-y-1"><li className="flex items-center gap-2"><svg width="12" height="12" aria-hidden><circle cx="6" cy="6" r="4" fill={chart[0]} /></svg>From the monitor</li>{f.typed.length > 0 && <li className="flex items-center gap-2"><svg width="14" height="14" aria-hidden><rect x="2" y="2" width="10" height="10" fill="#fff" stroke={chart[0]} strokeWidth="2.5" /></svg>Typed</li>}{f.marks.some((m) => !m.undone) && <li className="flex items-center gap-2"><svg width="12" height="12" aria-hidden><path d="M2 2L10 10M10 2L2 10" stroke={ink.mute} strokeWidth="2" /></svg>Crossed out. Far away ones stand at the edge</li>}</ul>
                </div>}
        </Card>
    );
}

function Strip({ g, top, x, f, at, right }: { g: { title: string; unit: string; lines: SignLine[] }; top: number; x: (t: string) => number; f: NumbersFile; at: number | null; right: number }) {
    // What was crossed out does not decide how high the picture is. It is drawn at the edge then.
    const good = g.lines.flatMap((s) => s.points.filter((p) => !p[3]).map((p) => p[1]));
    const [low, high] = good.length ? [Math.min(...good), Math.max(...good)] : [0, 1];
    const step = [1, 2, 5, 10, 20, 50, 100].find((s) => (high - low + 2 * s) / s <= 4) ?? 100;
    const [lo, hi] = [Math.floor((low - step / 4) / step) * step, Math.ceil((high + step / 4) / step) * step];
    const y = (v: number) => top + H - (H * (Math.min(hi, Math.max(lo, v)) - lo)) / (hi - lo || 1);
    const scale = Array.from({ length: Math.round((hi - lo) / step) + 1 }, (_, i) => lo + i * step);
    const upper = g.lines.find((s) => s.key === 'upper');
    const lower = g.lines.find((s) => s.key === 'lower');
    return (
        <g>
            <text x={0} y={top - 14} className="fill-ink text-[14px] font-semibold">{g.title}, {g.unit}</text>
            {f.gaps.map((p) => <rect key={p.from + p.monitor} x={x(p.from)} y={top} width={Math.max(2, x(p.till) - x(p.from))} height={H} fill={ink.line}><title>{`Nothing for ${spanWords(p.minutes)}`}</title></rect>)}
            {scale.map((v) => <g key={v}><line x1={LEFT} x2={right} y1={y(v)} y2={y(v)} stroke={ink.line} /><text x={LEFT - 7} y={y(v) + 4} textAnchor="end" className="fill-mute text-[12px]">{v}</text></g>)}
            {at !== null && <line x1={at} x2={at} y1={top} y2={top + H} stroke={ink.mute} />}
            {upper && lower && upper.points.map((p) => { const q = lower.points.find((o) => o[0] === p[0] && o[2] === p[2]); return q && !p[3] && !q[3] ? <line key={p[0] + p[2]} x1={x(p[0])} x2={x(p[0])} y1={y(p[1])} y2={y(q[1])} stroke={chart[0]} strokeWidth={1.5} opacity={0.5} /> : null; })}
            {g.lines.map((s) => s.points.map((p) => { const [a, b] = [x(p[0]), y(p[1])]; return p[3] ? <path key={s.key + p[0] + p[2]} d={`M${a - 3} ${b - 3}l6 6m0 -6l-6 6`} stroke={ink.mute} strokeWidth={1.5} /> : p[2] === 'typed' ? <rect key={s.key + p[0] + p[2]} x={a - 4} y={b - 4} width={8} height={8} fill="#fff" stroke={chart[0]} strokeWidth={2.5} /> : <circle key={s.key + p[0] + p[2]} cx={a} cy={b} r={2.4} fill={chart[0]} />; }))}
        </g>
    );
}
