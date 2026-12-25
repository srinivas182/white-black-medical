import type { Area } from '@bwm/design';
import { dueWords, jobWords, loanWords, stateTitle, type Door, type DoorNote, type JobStage, type LoanFile, type MachineRow, type MachineStage } from '@bwm/domain/machines';
import { BadgeCheck, CalendarDays, Check, CircleAlert, CircleOff, Clock, Hourglass, Image, Truck, Wrench, X, type LucideIcon } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Code } from './delivery';
import { day, money } from './money';
import { Button, Card, Field, Pill } from './ui';

const stages: Record<MachineStage, [Area, LucideIcon, string]> = { use: ['money', Check, 'In use'], out: ['support', CircleOff, 'Do not use it'], away: ['control', Truck, 'In the workshop'], gone: ['setup', X, 'Not here any more'] };
export function MachinePill({ m }: { m: Pick<MachineRow, 'stage'> }) { const [area, icon, words] = stages[m.stage]; return <Pill area={area} icon={icon}>{words}</Pill>; }
export const DuePill = ({ m }: { m: Pick<MachineRow, 'due' | 'days'> }) => (m.due === null ? <span className="text-mute">No day set</span> : <Pill area={m.due === 'late' ? 'support' : m.due === 'soon' ? 'day' : 'centres'} icon={Clock}>{dueWords(m.days)}</Pill>);

const icons: Record<JobStage, LucideIcon> = { asked: Hourglass, priced: CircleAlert, agreed: CalendarDays, planned: CalendarDays, unsafe: CircleOff, away: Wrench, done: BadgeCheck, refused: X, cancelled: X };
export const JobPill = ({ stage, side }: { stage: JobStage; side: 'centre' | 'vendor' }) => <Pill area={jobWords[stage].area} icon={icons[stage]}>{jobWords[stage][side]}</Pill>;

/** Names and values. */
export const Pairs = ({ rows }: { rows: [string, ReactNode][] }) => <dl className="grid gap-3 sm:grid-cols-2">{rows.filter(([, v]) => v !== null && v !== '' && v !== undefined).map(([k, v]) => <div key={k} className="min-w-0"><dt className="text-mute">{k}</dt><dd className="font-semibold break-words whitespace-pre-line">{v}</dd></div>)}</dl>;
export const Warn = ({ children }: { children: ReactNode }) => <p className="flex items-start gap-2.5 rounded-2xl bg-[#fff1cf] p-3.5 break-words"><CircleAlert size={22} aria-hidden className="mt-0.5 shrink-0" /><span className="min-w-0">{children}</span></p>;

/** A photo opens only when somebody wants to see it. */
export function LatePhoto({ src, alt, button }: { src: string; alt: string; button: string }) {
    const [open, setOpen] = useState(false);
    return open ? <img src={src} alt={alt} className="max-h-[30rem] w-full rounded-2xl border border-line object-contain" /> : <Button quiet icon={Image} className="max-sm:w-full" onClick={() => setOpen(true)}>{button}</Button>;
}

const proofs = { code: 'with the code of the centre', wait: 'the centre has not signed yet', centre: 'signed by the centre' } as const;
const Handed = ({ title, n, src }: { title: string; n: DoorNote; src: string }) => (
    <div className="grid gap-2 rounded-2xl bg-k-tint p-3.5"><p className="break-words"><b>{title}: {stateTitle(n.state)}</b><span className="block">{n.at}. {n.by} and {n.signer}, {proofs[n.proof]}</span>{n.words && <span className="block">{n.words}</span>}</p><LatePhoto src={src} alt={`The machine: ${title.toLowerCase()}`} button={`Photo: ${title.toLowerCase()}`} /></div>
);

/** A machine of the vendor in the centre. Both sides read the same words. */
export function LoanCard({ l, side, path, children }: { l: LoanFile; side: 'centre' | 'vendor'; /** Where its photos are. */ path: string; children?: ReactNode }) {
    const w = loanWords[l.stage];
    return (
        <Card area="centres" title={`Loan machine: ${l.name}`} note={`Number ${l.serial}, loan ${l.number}`} action={<Pill area={l.late ? 'support' : w.area} icon={l.late ? Clock : Truck}>{l.late ? 'Too late' : w.title}</Pill>} className="mt-4">
            <div className="grid gap-4">
                {l.code && <Code code={l.code} words={`Your code for ${l.who ?? 'the vendor'}`} when={l.stage === 'out' ? 'when you both looked at it and it goes' : 'when it is here and you both looked at it'} />}
                <Pairs rows={[['Goes back until', day(l.due)], ['Value', `${money(l.value)}, never more`], [l.stage === 'out' ? 'Somebody fetches it' : 'It comes', l.day && ['agreed', 'out'].includes(l.stage) ? `${day(l.day)}${l.who ? `, ${l.who}` : ''}` : null]]} />
                {l.data && l.stage === 'out' && <Warn><b>Names or pictures of patients can be inside.</b> {side === 'centre' ? 'Delete them before it goes back.' : 'It stays there until the centre has deleted them.'}</Warn>}
                {l.out && <Handed title="When it came" n={l.out} src={`${path}/${l.id}/out/photo`} />}
                {l.back && <Handed title="When it went back" n={l.back} src={`${path}/${l.id}/back/photo`} />}
                <details className="rounded-2xl border-[1.5px] border-line p-3.5" open={l.stage === 'offered' && side === 'centre'}><summary className="min-h-7 cursor-pointer font-semibold">What counts for a loan</summary><p className="mt-2">{l.terms}</p></details>
                {children}
            </div>
        </Card>
    );
}

interface DoorForm { data: Door; errors: Partial<Record<string, string>>; set: (key: keyof Door, value: string) => void }
/** Where somebody comes, and who opens. */
export const DoorFields = ({ data, errors, set }: DoorForm) => (
    <div className="grid gap-4 sm:grid-cols-2">
        <Field label="Where is it?" htmlFor="address" error={errors.address}><textarea id="address" rows={2} maxLength={300} value={data.address} placeholder="Street, number, town" onChange={(e) => set('address', e.target.value)} /></Field>
        <Field label="Note for the driver" unit="if needed" htmlFor="note" error={errors.note}><textarea id="note" rows={2} maxLength={200} value={data.note} onChange={(e) => set('note', e.target.value)} /></Field>
        <Field label="Who is there?" htmlFor="person" error={errors.person}><input id="person" autoComplete="off" maxLength={120} value={data.person} onChange={(e) => set('person', e.target.value)} /></Field>
        <Field label="Phone" htmlFor="phone" error={errors.phone}><input id="phone" type="tel" autoComplete="off" maxLength={30} value={data.phone} onChange={(e) => set('phone', e.target.value)} /></Field>
    </div>
);

/** A tick with words. */
export const Tick = ({ on, onTurn, children, error }: { on: boolean; onTurn: (on: boolean) => void; children: ReactNode; error?: string }) => <div><label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={on} onChange={(e) => onTurn(e.target.checked)} className="!size-6 !min-h-0 shrink-0" /><span className="min-w-0">{children}</span></label>{error && <p role="alert" className="font-semibold text-bad">{error}</p>}</div>;
