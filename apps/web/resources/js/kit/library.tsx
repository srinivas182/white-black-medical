import { answersSay, goodShare, kinds, type Answers, type Item, type Kind, type Line } from '@bwm/domain/library';
import { ChartColumn, Footprints, Lightbulb, ListChecks, Stethoscope, type LucideIcon } from 'lucide-react';
import { day } from './money';
import { Pill } from './ui';

export const kindIcons: Record<Kind, LucideIcon> = { way: Footprints, list: ListChecks, report: ChartColumn, lesson: Lightbulb };

/** Every word of it. Whoever sends, allows or takes it reads the same. */
export function Lines({ lines, title }: { lines: Line[]; title: string }) {
    return <ol aria-label={`Every line of ${title}`} tabIndex={0} className="grid max-h-96 gap-1.5 overflow-y-auto rounded-2xl bg-k-tint p-3.5">{lines.map((l, i) => <li key={i} className="flex gap-2.5 border-b border-line pb-1.5 last:border-0 last:pb-0"><span className="num w-6 shrink-0 text-right font-bold">{i + 1}</span><span className="min-w-0 break-words"><b>{l.text}</b>{l.note && <span className="block text-mute">{l.note}</span>}</span></li>)}</ol>;
}

export const KindPill = ({ kind }: { kind: Kind }) => <Pill area={kinds[kind].area} icon={kindIcons[kind]}>{kinds[kind].one}</Pill>;

export function DoctorLine({ i }: { i: Pick<Item, 'medical' | 'doctor'> }) {
    return i.medical && i.doctor ? <p className="flex items-start gap-2 break-words"><Stethoscope size={20} aria-hidden className="mt-0.5 shrink-0" />About care. Read by {i.doctor.name}, registered doctor, {day(i.doctor.on)}</p> : null;
}

/** How many say that it helps. The bar says the same as the sentence. */
export function Helps({ a, least }: { a: Answers; least: number }) {
    const share = goodShare(a);
    return <div><p className="break-words">{answersSay(a, least)}</p>{share !== null && <span aria-hidden className="mt-1 block h-2 rounded-full bg-line"><span className="block h-2 rounded-full bg-k" style={{ width: `${share}%` }} /></span>}</div>;
}
