import { minutesOf, type TeachCard } from '@bwm/domain/teach';
import { answerWords, moodWords, trainingKinds, type Answer, type FirstWeeks, type Mood, type Repaired } from '@bwm/domain/training';
import { router } from '@inertiajs/react';
import { Frown, GraduationCap, Hammer, Meh, Smile } from 'lucide-react';
import { useState } from 'react';
import { day } from './money';
import { Button, Card, IconBox, Pill } from './ui';

const faces = { good: Smile, ok: Meh, bad: Frown } as const;

/** On My day in the first weeks: who comes, can you work alone, how was today. One tap each. */
export function FirstWeeksCards({ w }: { w: FirstWeeks }) {
    const [busy, setBusy] = useState(false);
    const send = (to: string, data: Record<string, string>) => router.post(to, data, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    return (
        <>
            {w.next && (
                <Card area="centres" title={`Training on ${day(w.next.day)}, ${w.next.time} to ${w.next.until}`} note={`${trainingKinds[w.next.kind]}, with ${w.next.trainer}`} className="mt-4">
                    <div className="flex flex-wrap items-start gap-3"><IconBox icon={GraduationCap} /><ul className="min-w-48 flex-1 list-disc pl-5">{w.next.topics.map((t) => <li key={t}>{t}</li>)}</ul></div>
                    <p className="mt-3 text-mute">Book fewer patients for this time. Each person needs the own phone or a computer. Does the time not fit? Tell us in Help.</p>
                </Card>
            )}
            {w.rate && (
                <Card area="money" title="Can you work alone now?" note={`After the training on ${day(w.rate.day)}. We see how many say what, not who`} className="mt-4">
                    <div className="grid gap-2.5 sm:grid-cols-3">{(Object.entries(answerWords) as [Answer, string][]).map(([k, t]) => <Button key={k} quiet disabled={busy} onClick={() => send(`/centre/help/training/${w.rate!.id}`, { answer: k })}>{t}</Button>)}</div>
                </Card>
            )}
            {w.ask && (
                <Card area="day" title="How did today go with the program?" note="One tap. We see how many say what, not who" className="mt-4">
                    <div className="grid grid-cols-3 gap-2.5">{(Object.entries(moodWords) as [Mood, string][]).map(([k, t]) => { const Face = faces[k]; return <button key={k} type="button" disabled={busy} onClick={() => send('/centre/help/day', { mood: k })} className="grid min-h-20 place-items-center gap-1 rounded-2xl border-2 border-line p-2 font-head text-lg font-bold hover:bg-k-tint"><Face size={30} aria-hidden />{t}</button>; })}</div>
                </Card>
            )}
        </>
    );
}

export function RepairedCard({ list }: { list: Repaired[] }) {
    return (
        <Card title="You told us, we repaired it" note="Of the last 60 days" className="mt-4">
            <ul className="grid gap-3 lg:grid-cols-2">{list.map((r) => <li key={r.id} className="rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-center gap-2"><b className="min-w-40 flex-1 font-head text-lg break-words">{r.title}</b>{r.yours && <Pill area="money" icon={Hammer}>Your centre asked</Pill>}</div><p className="break-words">{r.words}</p><p className="text-mute">{day(r.day)}</p></li>)}</ul>
        </Card>
    );
}

/** On My day: lessons that are left, or the question to be the champion. */
export function TeachHint({ t }: { t: TeachCard }) {
    return (
        <Card area="support" title={t.asked ? 'Do you want to be the champion?' : 'Orders and results in small steps'} note={t.asked ? 'A colleague asks you to help the others with the program' : `${t.left} ${t.left === 1 ? 'step' : 'steps'} left, ${minutesOf(t.minutes)} together`} className="mt-4">
            <div className="flex flex-wrap items-center gap-3"><IconBox icon={GraduationCap} /><p className="min-w-48 flex-1">{t.asked ? 'You decide. Read first what it means.' : 'Do one now, and the next one another day.'}</p><Button quiet className="max-sm:w-full" onClick={() => router.visit('/centre/help/learn')}>{t.asked ? 'Read and answer' : 'Open the lessons'}</Button></div>
        </Card>
    );
}
