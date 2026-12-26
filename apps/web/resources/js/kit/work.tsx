import type { Area } from '@bwm/design';
import { leaveKinds, paperAfterDays, workDays, type LeaveKind, type LeaveRow, type LeaveState, type Left } from '@bwm/domain/people-work';
import { newKey } from '@bwm/domain/bill';
import { useForm } from '@inertiajs/react';
import { BadgeCheck, Check, CircleAlert, Clock, Palmtree } from 'lucide-react';
import { day } from './money';
import { Chips, taken } from './special';
import { Button, Field, Pill } from './ui';

export const states: Record<LeaveState, [Area, string]> = { asked: ['day', 'Waits for an answer'], yes: ['money', 'Yes'], no: ['store', 'No'], back: ['setup', 'Taken back'] };
export const span = (first: string, last: string) => (first === last ? day(first) : `${day(first)} to ${day(last)}`);
export const daysWord = (n: number) => `${n} working ${n === 1 ? 'day' : 'days'}`;
export const GoodPill = ({ state, words }: { state: 'good' | 'soon' | 'ended'; words: string }) => <Pill area={({ good: 'money', soon: 'day', ended: 'support' } as const)[state]} icon={state === 'good' ? BadgeCheck : state === 'soon' ? Clock : CircleAlert}>{words}</Pill>;

/** Ask for days off, or write them down for somebody. */
export function LeaveForm({ team, today, onDone }: { team?: { id: string; name: string }[]; today: string; onDone: () => void }) {
    const form = useForm({ key: newKey(), person: '', kind: '' as LeaveKind | '', first: today, last: today, words: '' });
    const e = form.errors;
    const set = (change: Partial<typeof form.data>) => { form.setData((d) => ({ ...d, ...change })); form.clearErrors(); };
    const n = form.data.last >= form.data.first ? workDays(form.data.first, form.data.last) : 0;
    return (
        <form noValidate className="grid gap-4" onSubmit={(ev) => { ev.preventDefault(); form.transform((d) => ({ ...d, person: team ? d.person || 'none' : undefined }) as unknown as typeof d); form.post('/centre/work/leaves', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            {team && <Field label="Who is away?" htmlFor="leave-person" error={e.person}><select id="leave-person" value={form.data.person} onChange={(ev) => set({ person: ev.target.value })}><option value="">Choose</option>{team.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</select></Field>}
            <Chips label="What is it?" options={Object.entries(leaveKinds) as [LeaveKind, string][]} value={form.data.kind} onPick={(k) => set({ kind: k })} error={e.kind} />
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="First day" htmlFor="leave-first" error={e.first}><input id="leave-first" type="date" value={form.data.first} onChange={(ev) => set({ first: ev.target.value, ...(form.data.last < ev.target.value && { last: ev.target.value }) })} /></Field>
                <Field label="Last day" htmlFor="leave-last" error={e.last}><input id="leave-last" type="date" min={form.data.first} value={form.data.last} onChange={(ev) => set({ last: ev.target.value })} /></Field>
            </div>
            <p>{daysWord(n)}, if you work Monday to Friday. A person can correct it for a public holiday.</p>
            {form.data.kind === 'sick' ? <p className="rounded-2xl bg-k-tint p-3.5">Nobody has to say what they have. Colleagues see only that somebody is away.{n > paperAfterDays && ' For more than 2 days a paper from a doctor can be asked for.'}</p>
                : <Field label="A few words" unit="if you want" htmlFor="leave-words" error={e.words}><input id="leave-words" maxLength={200} autoComplete="off" value={form.data.words} onChange={(ev) => set({ words: ev.target.value })} /></Field>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={team ? Check : Palmtree} className="flex-1 sm:flex-none" disabled={form.processing}>{team ? 'Write it down' : 'Ask for these days'}</Button></div>
        </form>
    );
}

export function LeftBars({ left }: { left: Left }) {
    const bar = (title: string, of: number, used: number, note: string) => (
        <div><p className="flex flex-wrap justify-between gap-x-3"><b>{title}</b><span className="num">{Math.max(of - used, 0)} of {of} days left</span></p>
            <div className="mt-1.5 h-3 overflow-hidden rounded-full bg-k-tint" aria-hidden><div className={`h-full rounded-full ${used > of ? 'bg-bad' : 'bg-k'}`} style={{ width: `${Math.min(100, of ? (100 * used) / of : 0)}%` }} /></div>
            <p className="mt-1 text-mute">{used} used {note}</p></div>
    );
    return <div className="grid gap-4">{bar('Yearly leave', left.yearly.of, left.yearly.used, `since ${day(left.from)}`)}{bar('Sick days', left.sick.of, left.sick.used, 'in three years of work')}<p className="text-mute">This is a help to count, not a promise. Your contract counts.</p></div>;
}

export const kindWords = (l: LeaveRow) => `${leaveKinds[l.kind]}, ${daysWord(l.days)}`;
