import { say } from '@bwm/domain/words';
import type { Area } from '@bwm/design';
import { stateWords, type ScriptQuestion, type ScriptState } from '@bwm/domain/script';
import { Ban, CheckCheck, Clock, Hourglass, PieChart, Send, type LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { ask } from './ask';
import { day } from './money';
import { Button, Field, Pill, type Message } from './ui';

const looks: Record<ScriptState, [Area, LucideIcon]> = { open: ['day', Hourglass], part: ['centres', PieChart], given: ['money', CheckCheck], stopped: ['store', Ban], ended: ['setup', Clock] };
export function StatePill({ state }: { state: ScriptState }) { return <Pill area={looks[state][0]} icon={looks[state][1]}>{say(stateWords[state])}</Pill>; }

/** A question of a pharmacist, and the box for the answer. */
export function Answer({ q, mayWrite, onDone }: { q: ScriptQuestion; mayWrite: boolean; onDone: (m: Message) => void }) {
    const [words, setWords] = useState('');
    const [error, setError] = useState('');
    const send = async () => { const got = await ask<{ message: Message }>('POST', `/centre/scripts/questions/${q.id}`, { words }); if (got.ok) onDone(got.data.message); else setError(got.errors.words ?? got.message.text); };
    return (
        <div>
            <p className="text-lg break-words">“{q.words}”</p>
            <p className="text-mute break-words">{q.pharmacist}, {q.pharmacy}, {day(q.at.slice(0, 10))}, {q.at.slice(11)}. <a href={`tel:${q.phone}`} className="inline-flex min-h-11 items-center font-bold text-ink underline underline-offset-4">{q.phone}</a></p>
            {q.answer ? <p className="mt-2 rounded-2xl bg-k-tint p-3 break-words"><b>{q.answeredBy || 'Answer'}:</b> {q.answer}</p>
                : mayWrite && <div className="mt-2 grid gap-2.5"><Field label="Your answer" htmlFor={`answer-${q.id}`} error={error}><textarea id={`answer-${q.id}`} rows={2} maxLength={500} value={words} onChange={(e) => { setWords(e.target.value); setError(''); }} /></Field><Button icon={Send} className="justify-self-start max-sm:w-full" onClick={() => void send()}>Send the answer</Button></div>}
        </div>
    );
}
