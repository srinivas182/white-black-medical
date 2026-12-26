import { t as tr } from '@bwm/domain/words';
import type { Area } from '@bwm/design';
import { soundsIll, waited, type HelpLine, type HelpPage, type HelpThread } from '@bwm/domain/help';
import { router, useForm } from '@inertiajs/react';
import { CheckCheck, Clock, MailOpen, Send, Siren, type LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { EmergencyNumbers } from './AskMe';
import { Button, Card, Choice, Field, Pill } from './ui';

const stages: Record<HelpLine['stage'], [Area, LucideIcon, string]> = { open: ['day', Clock, 'Waits for HQ'], answered: ['support', MailOpen, 'Answered'], done: ['money', CheckCheck, 'Finished'] };
export function HelpPill({ r }: { r: Pick<HelpLine, 'stage' | 'urgent'> }) {
    const [area, icon, words] = stages[r.stage];
    return <span className="flex flex-wrap gap-1.5">{r.urgent && r.stage === 'open' && <Pill area="store" icon={Siren}>{tr`Stops the work`}</Pill>}<Pill area={area} icon={icon}>{words}</Pill></span>;
}

/** Both sides read the same words. */
export function Words({ thread, hq = false }: { thread: HelpThread; hq?: boolean }) {
    return (
        <ol className="grid gap-3" aria-label={tr`Messages`}>
            {thread.messages.map((m) => (
                <li key={m.id} className={`max-w-[92%] rounded-3xl p-4 ${m.hq === hq ? 'justify-self-end bg-k-tint' : 'justify-self-start border-[1.5px] border-line'}`}>
                    <p className="mb-1 text-mute"><b className="text-ink">{m.by}{m.hq ? tr`, HQ` : ''}</b>, {m.at}</p><p className="break-words whitespace-pre-line">{m.words}</p>
                </li>
            ))}
        </ol>
    );
}

function Ask({ kind, topics, at }: { kind: HelpPage['kind']; topics: Record<string, string>; at: string }) {
    const form = useForm({ topic: '', words: '', urgent: false, page: new URLSearchParams(window.location.search).get('page') ?? '' });
    return (
        <Card title={tr`Ask a person`} note={kind === 'me' ? tr`For questions about this app. For your health, ask your centre.` : tr`We need no names and no ID numbers of patients.`}>
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(at); }}>
                <Field label={tr`What is it about?`} htmlFor="topic" error={form.errors.topic}><select id="topic" value={form.data.topic} onChange={(e) => { form.setData('topic', e.target.value); form.clearErrors('topic'); }}><option value="">{tr`Choose`}</option>{Object.entries(topics).map(([k, t]) => <option key={k} value={k}>{t}</option>)}</select></Field>
                <Field label={tr`Your question`} htmlFor="words" error={form.errors.words}><textarea id="words" rows={5} maxLength={2000} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} placeholder={tr`What did you do, and what happened?`} /></Field>
                {kind === 'me' && soundsIll(form.data.words) && <EmergencyNumbers />}
                {kind !== 'me' && <Choice on={form.data.urgent} onPick={() => form.setData('urgent', !form.data.urgent)} icon={Siren} area="store" title={tr`We cannot work`} note={tr`It goes to the top of the list`} />}
                <Button type="submit" icon={Send} className="min-h-14" disabled={form.processing}>{tr`Send`}</Button>
            </form>
        </Card>
    );
}

function Thread({ thread: t, at }: { thread: HelpThread; at: string }) {
    const form = useForm({ words: '' });
    return (
        <Card title={tr`Question ${t.number}: ${t.topic}`} action={<HelpPill r={t} />}>
            <Words thread={t} />
            <form noValidate className="mt-5 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`${at}/${t.id}`, { onSuccess: () => form.reset() }); }}>
                <Field label={t.stage === 'done' ? tr`It came back? Write again` : tr`Write more`} htmlFor="reply" error={form.errors.words}><textarea id="reply" rows={3} maxLength={2000} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field>
                <div className="flex flex-wrap gap-2.5">{t.stage !== 'done' && <Button quiet icon={CheckCheck} onClick={() => router.post(`${at}/${t.id}/done`)}>{tr`It is solved`}</Button>}<Button type="submit" icon={Send} className="flex-1" disabled={form.processing}>{tr`Send`}</Button></div>
            </form>
        </Card>
    );
}

/** The help page of centres, vendors and patients. */
export function HelpDesk({ kind, topics, requests, thread, at }: HelpPage & { at: string }) {
    const [ask, setAsk] = useState(!thread);
    return (
        <div className="grid items-start gap-4 lg:grid-cols-[1.3fr_1fr]">
            <div className="grid min-w-0 gap-4">{thread && !ask ? <Thread key={thread.id} thread={thread} at={at} /> : <Ask kind={kind} topics={topics} at={at} />}{thread && !ask && <Button quiet onClick={() => setAsk(true)}>{tr`Ask something else`}</Button>}</div>
            <Card title={tr`Your questions`}>
                {requests.length === 0 && <p>{tr`None yet. A person of our team answers here, and you get a message.`}</p>}
                <ul className="grid gap-2.5">{requests.map((r) => (
                    <li key={r.id}><button type="button" aria-current={r.id === thread?.id && !ask ? 'true' : undefined} aria-label={tr`Open question ${r.number}`} onClick={() => router.visit(`${at}/${r.id}`, { onSuccess: () => setAsk(false) })} className="grid w-full gap-2 rounded-2xl border-[1.5px] border-line p-3.5 text-left hover:bg-k-tint aria-[current]:border-k">
                        <span><b className="font-head text-lg">{r.topic}</b>{r.unread && r.mine !== false && <span className="ml-2 rounded-full bg-bad px-2.5 py-0.5 text-sm font-semibold text-white">{tr`New answer`}</span>}<span className="block text-mute">{tr`Number ${r.number}, ${r.at}`}</span></span><HelpPill r={r} />
                        {r.waiting !== null && <span className="text-mute">{tr`Sent ${waited(r.waiting)} ago`}</span>}
                    </button></li>
                ))}</ul>
            </Card>
        </div>
    );
}
