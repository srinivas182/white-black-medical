import { router, useForm } from '@inertiajs/react';
import { ArrowRight, MessageCircleWarning, Send, ThumbsUp, Undo2 } from 'lucide-react';
import { useState } from 'react';
import { Button, Card, Field, Pill } from './ui';

export interface News { key: string; title: string; words: string; where: string | null; /** Taken back in the last days. */ gone: boolean; said: 'good' | 'wrong' | null }

/** A new function on My day: what it does, try it, and say if it works. */
export function NewCard({ n }: { n: News }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ good: false, words: '' });
    const path = `/centre/updates/${n.key}`;
    if (n.gone) return <Card area="control" title={`${n.title} is taken back`} note={`${n.words} We repair it and tell you when it comes again.`} action={<Pill area="control" icon={Undo2}>For now</Pill>} className="mt-4"><p>You have to do nothing.</p></Card>;
    return (
        <Card area="money" title={`New: ${n.title}`} note={n.words} className="mt-4">
            {open ? (
                <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(path, { preserveScroll: true, onSuccess: () => setOpen(false) }); }}>
                    <Field label="What is wrong?" unit="never the name of a patient" htmlFor={`wrong-${n.key}`} error={form.errors.words}><input id={`wrong-${n.key}`} autoComplete="off" maxLength={300} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field>
                    <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={Send} disabled={form.processing}>Tell HQ</Button><Button quiet onClick={() => setOpen(false)}>Back</Button></div>
                </form>
            ) : (
                <div className="flex flex-wrap gap-2.5 max-sm:*:w-full">
                    {n.where && <Button icon={ArrowRight} onClick={() => router.visit(n.where!)}>Try it</Button>}
                    <Button quiet icon={ThumbsUp} aria-pressed={n.said === 'good'} onClick={() => router.post(path, { good: true }, { preserveScroll: true })}>{n.said === 'good' ? 'You said: it works' : 'It works'}</Button>
                    <Button quiet icon={MessageCircleWarning} onClick={() => setOpen(true)}>{n.said === 'wrong' ? 'You said: something is wrong' : 'Something is wrong'}</Button>
                </div>
            )}
        </Card>
    );
}
