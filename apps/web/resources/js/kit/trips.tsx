import type { Area } from '@bwm/design';
import { handoverOf, lineWords, type TripLine, type TripRow } from '@bwm/domain/trips';
import { Ban, Bandage, CircleCheck, Clock, CreditCard, Eye, Gauge, MessageSquareText, Siren, TriangleAlert, type LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { Card, Pill } from './ui';

const states: Record<TripRow['state'], [Area, LucideIcon, string]> = { on: ['store', Siren, 'On now'], handed: ['money', CircleCheck, 'Handed over'], off: ['setup', Ban, 'Ended'] };
export function TripPill({ t }: { t: Pick<TripRow, 'state' | 'toUs' | 'due' | 'ended'> }) {
    const [area, icon, word] = states[t.state];
    const due = t.due && (t.due.minutes > 0 ? `, in about ${t.due.minutes} min` : ', should be here');
    return <Pill area={area} icon={icon}>{t.state === 'on' && t.toUs ? `Comes to us${due ?? ''}` : (t.ended ?? word)}</Pill>;
}

function Part({ icon: Icon, title, children }: { icon: LucideIcon; title: string; children: ReactNode }) {
    return <section className="rounded-2xl border-[1.5px] border-line p-4"><h3 className="mb-2 flex items-center gap-2 text-lg"><Icon size={20} aria-hidden />{title}</h3>{children}</section>;
}
const Rows = ({ rows }: { rows: { clock: string; text: string }[] }) => <ul className="grid gap-1.5">{rows.map((r, i) => <li key={i} className="flex gap-3"><b className="shrink-0 tabular-nums">{r.clock}</b><span className="min-w-0 break-words whitespace-pre-line">{r.text}</span></li>)}</ul>;

/** What the next person needs first, on one page. The same for our own team, for a hospital, and on paper. */
export function HandoverSheet({ lines }: { lines: TripLine[] }) {
    const h = handoverOf(lines);
    const late = lines.filter((l) => l.late && !l.gone);
    return (
        <div className="grid gap-4">
            {late.length > 0 && <p role="alert" className="flex items-start gap-3 rounded-2xl bg-[#fff1cf] p-4"><TriangleAlert aria-hidden className="shrink-0" /><span><b>{late.length === 1 ? 'One line came' : `${late.length} lines came`} after the handover,</b> because the crew had no internet. Whoever took over may not have read: {late.map(lineWords).join('; ')}.</span></p>}
            {h.card.length > 0 && <Part icon={CreditCard} title="From the card of the patient">{h.card.map((c, i) => <p key={i} className="break-words whitespace-pre-line">{c}</p>)}</Part>}
            <div className="grid items-start gap-4 md:grid-cols-2">
                <Part icon={Bandage} title="What was done">{h.did.length ? <Rows rows={h.did} /> : <p>Nothing is written down.</p>}</Part>
                <Part icon={Gauge} title="Measured, the newest">{h.measured.length ? <dl className="grid gap-1.5">{h.measured.map((m) => <div key={m.title} className="flex flex-wrap justify-between gap-x-4 border-b border-line pb-1.5"><dt>{m.title}</dt><dd className="text-right"><b className="tabular-nums">{m.now}</b> <span className="text-mute">at {m.clock}{m.before && `, before ${m.before}`}</span></dd></div>)}</dl> : <p>Nothing is written down.</p>}</Part>
                <Part icon={Eye} title="What the crew saw">{h.saw.length ? <Rows rows={h.saw} /> : <p>Nothing is written down.</p>}</Part>
                <Part icon={Clock} title="When">{h.times.length ? <Rows rows={h.times} /> : <p>No times are written down.</p>}</Part>
            </div>
            {h.said.length > 0 && <Part icon={MessageSquareText} title="In the words of the crew"><Rows rows={h.said} /></Part>}
        </div>
    );
}

/** Every tap in its order, also what was taken back. */
export const TripLines = ({ lines, onUndo }: { lines: TripLine[]; onUndo?: (key: string) => ReactNode }) => (
    <ol className="grid gap-2" aria-label="Every tap">{[...lines].reverse().map((l) => <li key={l.key} className="flex items-start gap-3 border-b border-line pb-2"><b className="shrink-0 tabular-nums">{l.clock}</b><span className={`min-w-0 flex-1 break-words whitespace-pre-line ${l.gone ? 'text-mute line-through' : ''}`}>{lineWords(l)}{l.gone && <span className="sr-only"> taken back</span>}</span>{l.late && <Pill area="day">Later</Pill>}{!l.gone && onUndo?.(l.key)}</li>)}</ol>
);

export function TakenBy({ t }: { t: TripRow }) {
    return t.taken && <Card area="money" title={`${t.taken.name} has taken over`} note={`${t.taken.at.slice(11)}, ${t.taken.job}, ${t.taken.place}. ${t.taken.way}`}>{null}</Card>;
}
