import type { Area } from '@bwm/design';
import { levelWords, stageWords, type IncidentRow, type IncidentStage, type NoticeRow } from '@bwm/domain/safety';
import { router } from '@inertiajs/react';
import { Check, ChevronRight, CircleAlert, Clock, Hourglass, Megaphone, PackageX, ShieldAlert, Wrench, type LucideIcon } from 'lucide-react';
import { IconBox, Pill } from './ui';

const stages: Record<IncidentStage, [Area, LucideIcon]> = { open: ['day', Hourglass], working: ['centres', Wrench], closed: ['money', Check] };
export function IncidentPill({ stage }: { stage: IncidentStage }) { const [area, icon] = stages[stage]; return <Pill area={area} icon={icon}>{stageWords[stage]}</Pill>; }
export function LevelPill({ level }: { level: number }) { return <Pill area={({ 1: 'support', 2: 'store', 3: 'day', 4: 'control' } as Record<number, Area>)[level] ?? 'control'} icon={level < 3 ? CircleAlert : undefined}>{levelWords[level]}</Pill>; }
export const LatePill = ({ i }: { i: Pick<IncidentRow, 'late' | 'open' | 'stage'> }) => i.stage === 'closed' ? null : i.late > 0 ? <Pill area="support" icon={Clock}>{i.late} late</Pill> : <Pill area="setup">{i.open} to do</Pill>;

const kinds: Record<NoticeRow['kind'], [Area, LucideIcon]> = { recall: ['support', PackageX], privacy: ['store', ShieldAlert], news: ['centres', Megaphone] };
/** Notices that need an answer stand first and in colour. */
export function NoticeList({ notices }: { notices: NoticeRow[] }) {
    return (
        <ul className="grid gap-2.5">{notices.map((n) => {
            const [area, icon] = kinds[n.kind];
            return <li key={n.id} data-area={area}><button type="button" onClick={() => router.visit(`/centre/safety/notices/${n.id}`)} className={`flex min-h-16 w-full items-center gap-3 rounded-2xl p-3 text-left ${n.done ? 'border-[1.5px] border-line' : 'bg-k-tint'}`}><IconBox icon={icon} size={36} /><span className="min-w-0 flex-1"><b className="block font-head text-lg leading-tight break-words">{n.title}</b><span className="text-mute break-words">Number {n.number}, {n.from}, {n.at}</span></span>{n.done ? <Pill area="money" icon={Check}>Answered</Pill> : <ChevronRight aria-hidden className="shrink-0 text-k" />}</button></li>;
        })}</ul>
    );
}
