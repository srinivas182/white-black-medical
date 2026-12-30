import type { PilotTask } from '@bwm/domain/ward-pilot';
import { router } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { useState } from 'react';
import { day } from './money';
import { TaskForm } from './quality';
import { small, WordsForm } from './special';
import { Button, Pill } from './ui';

/** Something that was found: give it to a person, and look at it again when it is done. */
export function Found({ pilot, line, about, task: t, team, may }: { pilot: string; /** Which difference, or which sentence of a talk. */ line: string; about: string; task: (PilotTask & { mayLook?: boolean }) | null; team: { id: string; name: string }[]; may: boolean }) {
    const [open, setOpen] = useState<'' | 'give' | 'no'>('');
    const base = `/centre/pilot/${pilot}`;
    if (!t) return !may ? null : open === 'give' ? <TaskForm team={team} to={`${base}/tasks`} step={line} start={about.slice(0, 300)} onDone={() => setOpen('')} /> : <Button quiet className={`${small} mt-2`} aria-label={`Make a task: ${about}`} onClick={() => setOpen('give')}>Make a task</Button>;
    return (
        <div className="mt-2">
            <p className="flex flex-wrap items-center gap-1.5 break-words"><Pill area={t.state === 'fine' ? 'money' : t.state === 'look' ? 'centres' : t.late ? 'support' : 'setup'}>{t.state === 'fine' ? 'Repaired' : t.state === 'look' ? 'Somebody else looks' : t.late ? 'Late' : 'On its way'}</Pill><span className="min-w-0">{t.title}. {t.who}, until {day(t.due)}</span></p>
            {t.mayLook && (open === 'no' ? <WordsForm path={`${base}/looks`} name="words" more={{ step: line, fine: false }} label="What is still missing?" button="Send it back" onDone={() => setOpen('')} /> : <div className="mt-2 flex flex-wrap gap-2.5"><Button icon={Check} className={small} aria-label={`I have looked, it is fine: ${t.title}`} onClick={() => router.post(`${base}/looks`, { step: line, fine: true }, { preserveScroll: true })}>I have looked, it is fine</Button><Button quiet className={small} aria-label={`Not yet: ${t.title}`} onClick={() => setOpen('no')}>Not yet</Button></div>)}
        </div>
    );
}
