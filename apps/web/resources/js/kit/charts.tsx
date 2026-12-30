import { say, t } from '@bwm/domain/words';
import { chart, ink } from '@bwm/design';
import { Table2, TrendingUp } from 'lucide-react';
import { useEffect, useRef, useState, type KeyboardEvent, type PointerEvent, type ReactNode } from 'react';
import { Button, Card } from './ui';

export interface Series { name: string; values: number[] }
interface ChartProps { labels: string[]; series: Series[]; format?: (n: number) => string; label: string; axis?: (n: number) => string }

const H = 220;
const pad = { top: 14, right: 14, bottom: 28, left: 46 };

/** Draws at the real width, so chart text keeps its size on a phone. */
export function useWidth(): [React.RefObject<HTMLDivElement | null>, number] {
    const ref = useRef<HTMLDivElement>(null);
    // Before it is measured it must be smaller than any screen. Otherwise the page of a phone is too wide for a moment.
    const [width, setWidth] = useState(220);
    useEffect(() => {
        const box = ref.current;
        if (!box) return;
        const watch = new ResizeObserver(([e]) => e && setWidth(Math.max(220, Math.round(e.contentRect.width))));
        watch.observe(box);
        return () => watch.disconnect();
    }, []);
    return [ref, width];
}

/** Round numbers for the side of a chart: 0, 20, 40 and never 0, 17, 34. */
export function ticks(max: number, count = 4): number[] {
    if (max <= 0) return [0, 1];
    const raw = max / count;
    const unit = 10 ** Math.floor(Math.log10(raw));
    // Charts here count whole things, so the smallest step is 1.
    const size = Math.max(1, [1, 2, 2.5, 5, 10].map((m) => m * unit).find((s) => s >= raw) ?? raw);
    return Array.from({ length: Math.ceil(max / size) + 1 }, (_, i) => +(i * size).toFixed(6));
}

export function Legend({ names }: { names: string[] }) {
    return (
        <ul className="mb-2 flex flex-wrap gap-x-4 gap-y-1">
            {names.map((n, i) => (
                <li key={n} className="flex items-center gap-2 text-[0.95rem]">
                    <svg width="12" height="12" aria-hidden><rect width="12" height="12" rx="4" fill={chart[i]} /></svg>
                    {n}
                </li>
            ))}
        </ul>
    );
}

function Frame({ labels, series, format = String, axis = format, label, scale, children, target }: ChartProps & { scale: number[]; target?: { value: number; name: string }; children: (g: { x: (i: number) => number; y: (n: number) => number; band: number; at: number | null; w: number }) => ReactNode }) {
    const [ref, w] = useWidth();
    const [at, setAt] = useState<number | null>(null);
    const n = labels.length;
    // Room for the longest number on the axis, such as R12 500.
    const left = Math.max(pad.left, 14 + 8 * Math.max(...scale.map((t) => axis(t).length)));
    const band = (w - left - pad.right) / n;
    const lo = scale[0] ?? 0;
    const top = scale.at(-1) ?? 1;
    const x = (i: number) => left + band * (i + 0.5);
    const y = (v: number) => pad.top + (H - pad.top - pad.bottom) * (1 - (v - lo) / (top - lo));
    const point = (e: PointerEvent<SVGSVGElement>) => {
        const i = Math.floor((e.clientX - e.currentTarget.getBoundingClientRect().left - left) / band);
        setAt(i >= 0 && i < n ? i : null);
    };
    const keys = (e: KeyboardEvent) => {
        if (e.key === 'ArrowRight') setAt((i) => Math.min(n - 1, (i ?? -1) + 1));
        else if (e.key === 'ArrowLeft') setAt((i) => Math.max(0, (i ?? n) - 1));
        else if (e.key === 'Escape') setAt(null);
        else return;
        e.preventDefault();
    };
    // A day with its time needs more room than a day alone.
    const longest = Math.max(0, ...labels.map((l) => l.length));
    const every = Math.ceil(n / Math.max(1, Math.floor((w - left - pad.right) / (longest > 7 ? longest * 7 + 8 : 46))));
    return (
        <div ref={ref} className="relative w-full">
            <svg width={w} height={H} className="block max-w-full" role="img" tabIndex={0} aria-label={t`${label}. Use the left and right arrow keys to read each value.`} onPointerMove={point} onPointerDown={point} onPointerLeave={() => setAt(null)} onBlur={() => setAt(null)} onKeyDown={keys}>
                {scale.map((t) => (
                    <g key={t}>
                        <line x1={left} x2={w - pad.right} y1={y(t)} y2={y(t)} stroke={ink.line} />
                        <text x={left - 8} y={y(t) + 5} textAnchor="end" className="fill-mute text-[13px]">{axis(t)}</text>
                    </g>
                ))}
                {labels.map((l, i) => i % every === 0 && <text key={l} x={x(i)} y={H - 7} textAnchor="middle" className="fill-mute text-[13px]">{l}</text>)}
                {children({ x, y, band, at, w })}
                {target && (
                    <g>
                        <line x1={left} x2={w - pad.right} y1={y(target.value)} y2={y(target.value)} stroke={ink.mute} strokeWidth={1.5} strokeDasharray="6 4" />
                        <text x={left + 6} y={y(target.value) + 17} className="fill-ink text-[13px] font-semibold">{target.name} {format(target.value)}</text>
                    </g>
                )}
            </svg>
            <div aria-live="polite" style={{ left: at === null ? 0 : Math.min(Math.max(x(at), 85), w - 85) }} className={at === null ? 'sr-only' : 'pointer-events-none absolute top-0 z-10 min-w-36 -translate-x-1/2 rounded-2xl bg-ink px-3 py-2 text-[0.95rem] text-white shadow-lg'}>
                {at !== null && (
                    <>
                        <b className="font-head">{labels[at]}</b>
                        {series.map((s, i) => (
                            <span key={s.name} className="flex items-center justify-between gap-3">
                                <span className="flex items-center gap-1.5"><svg width="9" height="9" aria-hidden><circle cx="4.5" cy="4.5" r="4" fill={chart[i]} stroke="#fff" /></svg>{s.name}</span>
                                <b className="tabular-nums">{format(s.values[at] ?? 0)}</b>
                            </span>
                        ))}
                    </>
                )}
            </div>
        </div>
    );
}

/** Change over time. `from` lifts the bottom of the scale; only lines may do that, never bars. */
export function LineChart(props: ChartProps & { target?: { value: number; name: string }; from?: number }) {
    const { series, target, from = 0 } = props;
    const max = Math.max(...series.flatMap((s) => s.values), target?.value ?? 0);
    const scale = ticks(max - from).map((t) => t + from);
    return (
        <Frame {...props} scale={scale}>
            {({ x, y, at }) => (
                <>
                    {at !== null && <line x1={x(at)} x2={x(at)} y1={pad.top} y2={H - pad.bottom} stroke={ink.mute} />}
                    {series.map((s, k) => {
                        const line = s.values.map((v, i) => `${i ? 'L' : 'M'}${x(i)} ${y(v)}`).join('');
                        const last = s.values.length - 1;
                        const lastValue = s.values[last] ?? 0;
                        // Two ends close together: the lower number goes under its line. So does a number that would leave the picture at the top.
                        const under = y(lastValue) < 22 || series.some((o, j) => j !== k && Math.abs(y(o.values[last] ?? 0) - y(lastValue)) < 24 && ((o.values[last] ?? 0) > lastValue || ((o.values[last] ?? 0) === lastValue && j < k)));
                        return (
                            <g key={s.name}>
                                {series.length === 1 && <path d={`${line}L${x(last)} ${y(from)}L${x(0)} ${y(from)}Z`} fill={chart[k]} opacity={0.1} />}
                                <path d={line} fill="none" stroke={chart[k]} strokeWidth={2.5} strokeLinecap="round" strokeLinejoin="round" />
                                {[...new Set([last, at ?? last])].map((i) => <circle key={i} cx={x(i)} cy={y(s.values[i] ?? 0)} r={5.5} fill={chart[k]} stroke="#fff" strokeWidth={2} />)}
                                {at === null && <text x={x(last)} y={y(lastValue) + ((target || under) && y(lastValue) < H - pad.bottom - 26 ? 23 : -12)} textAnchor="middle" className="fill-ink font-head text-[15px] font-bold">{(props.format ?? String)(lastValue)}</text>}
                            </g>
                        );
                    })}
                </>
            )}
        </Frame>
    );
}

/** Amounts. More than one series is stacked with a white gap, or stands `side` by side when they are compared. `now` marks the current column. */
export function ColumnChart(props: ChartProps & { now?: number; side?: boolean }) {
    const { labels, series, now, side } = props;
    const totals = labels.map((_, i) => series.reduce((sum, s) => sum + (s.values[i] ?? 0), 0));
    const scale = ticks(side ? Math.max(...series.flatMap((s) => s.values)) : Math.max(...totals));
    return (
        <Frame {...props} scale={scale}>
            {({ x, y, band, at }) => labels.map((l, i) => {
                const w = Math.min(24, side ? band * 0.7 / series.length : band * 0.62);
                let below = 0;
                return (
                    <g key={l} opacity={at === null || at === i ? 1 : 0.45}>
                        {series.map((s, k) => {
                            const value = s.values[i] ?? 0;
                            const y1 = y(side ? 0 : below);
                            below = side ? value : below + value;
                            const y2 = y(below);
                            const isTop = side || k === series.length - 1;
                            const height = Math.max(0, y1 - y2 - (isTop ? 0 : 2));
                            const r = isTop ? Math.min(4, height) : 0;
                            const left = side ? x(i) + (k - series.length / 2) * (w + 2) + 1 : x(i) - w / 2;
                            const faded = now !== undefined && i > now;
                            return <path key={s.name} fill={chart[k]} opacity={faded ? 0.35 : 1} d={`M${left} ${y1}V${y1 - height + r}Q${left} ${y1 - height} ${left + r} ${y1 - height}H${left + w - r}Q${left + w} ${y1 - height} ${left + w} ${y1 - height + r}V${y1}Z`} />;
                        })}
                        {now === i && at === null && <text x={x(i)} y={y(totals[i] ?? 0) - 7} textAnchor="middle" className="fill-ink font-head text-[14px] font-bold">Now</text>}
                    </g>
                );
            })}
        </Frame>
    );
}

/** Compare a few named things. The value stands beside every bar. */
export function BarList({ rows, max: full, format = String }: { /** What a full bar means. Left out: the biggest row. */ max?: number; rows: { name: string; value: number; note?: string }[]; format?: (n: number) => string }) {
    const max = full ?? Math.max(1, ...rows.map((r) => r.value));
    return (
        <ul className="grid gap-3.5">
            {rows.map((r) => (
                <li key={r.name} className="min-w-0">
                    <div className="mb-1 flex items-baseline justify-between gap-3">
                        <span className="min-w-0 break-words">{r.name}{r.note && <span className="text-mute"> {r.note}</span>}</span>
                        <b className="num whitespace-nowrap text-lg">{format(r.value)}</b>
                    </div>
                    <svg width="100%" height="14" aria-hidden className="block">
                        <rect width="100%" height="14" rx="4" fill={ink.line} opacity="0.55" />
                        <rect width={`${(Math.max(0, r.value) / max) * 100}%`} height="14" rx="4" fill={chart[0]} />
                    </svg>
                </li>
            ))}
        </ul>
    );
}

/** Every chart comes with its table, for people who prefer or need to read numbers. */
export function ChartCard({ title, note, labels, series, format = String, children, first = 'Day', className }: { title: string; note: string; labels: string[]; series: Series[]; format?: (n: number) => string; children: ReactNode; first?: string; className?: string }) {
    const [table, setTable] = useState(false);
    return (
        <Card title={title} note={note} className={className} action={
            <Button quiet icon={table ? TrendingUp : Table2} className="!min-h-11 !px-3 !text-base" onClick={() => setTable(!table)} aria-label={table ? t`${title}: show chart` : t`${title}: show table`}>
                {table ? t`Chart` : t`Table`}
            </Button>
        }>
            {series.length > 1 && !table && <Legend names={series.map((s) => s.name)} />}
            {table ? (
                <table className="w-full tabular-nums">
                    <thead><tr className="border-b-[1.5px] border-line text-left"><th className="py-2 pr-2">{say(first)}</th>{series.map((s) => <th key={s.name} className="py-2 text-right">{s.name}</th>)}</tr></thead>
                    <tbody>{labels.map((l, i) => <tr key={l} className="border-b border-line"><td className="py-1.5 pr-2">{l}</td>{series.map((s) => <td key={s.name} className="text-right">{format(s.values[i] ?? 0)}</td>)}</tr>)}</tbody>
                </table>
            ) : children}
        </Card>
    );
}
