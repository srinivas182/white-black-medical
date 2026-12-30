import type { PlanQuestion, ReadyLine } from '@bwm/domain/ward-plan';
import { useForm } from '@inertiajs/react';
import { MessageCircleQuestion, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { at } from './calls';
import { small, taken, WordsForm, wrong } from './special';
import { Button, Card, Field, Pill } from './ui';

/** A question is answered once, and every ward reads the answer. */
export function Questions({ rows, answer, title = 'Questions and answers' }: { rows: PlanQuestion[]; answer: boolean; title?: string }) {
    const [open, setOpen] = useState('');
    const [find, setFind] = useState('');
    const [all, setAll] = useState(false);
    const word = find.trim().toLowerCase();
    const shown = rows.filter((q) => !word || `${q.words} ${q.answer?.words ?? ''} ${q.ward}`.toLowerCase().includes(word));
    return (
        <Card area="day" title={title} note="What one ward has learned helps the next one. No names of patients here" className="mt-4">
            {rows.length > 3 && <div className="mb-3"><label htmlFor="q-find" className="mb-1.5 block font-semibold">Find a word</label><input id="q-find" type="search" autoComplete="off" value={find} onChange={(e) => setFind(e.target.value)} /></div>}
            {shown.length === 0 ? <p>{rows.length ? 'No question with this word.' : 'Nobody has asked yet.'}</p> : <ul className="grid items-start gap-2.5 lg:grid-cols-2">{(all || word ? shown : shown.slice(0, 6)).map((q) => <li key={q.id} data-testid="question" className="min-w-0 rounded-2xl border-[1.5px] border-line p-3.5">
                <div className="flex flex-wrap items-start justify-between gap-2"><b className="min-w-0 flex-1 font-head text-lg break-words">{q.words}</b><Pill area={q.answer ? 'money' : 'store'}>{q.answer ? 'Answered' : 'Waits'}</Pill></div>
                <p className="text-mute">{q.ward}, {q.by}, {at(q.at)}</p>
                {q.answer && <div data-area="money" className="mt-2 rounded-xl bg-k-tint p-3"><p className="break-words">{q.answer.words}</p><p className="text-mute">{q.answer.by}, {at(q.answer.at)}</p></div>}
                {!q.answer && answer && (open === q.id ? <WordsForm path={`/centre/ward-plan/questions/${q.id}`} name="words" label="Your answer" button="Send the answer" onDone={() => setOpen('')} /> : <Button quiet icon={MessageCircleQuestion} className={`${small} mt-2`} aria-label={`Answer: ${q.words}`} onClick={() => setOpen(q.id)}>Answer</Button>)}
            </li>)}</ul>}
            {!word && !all && shown.length > 6 && <Button quiet className="mt-3 max-sm:w-full" onClick={() => setAll(true)}>Show all {shown.length}</Button>}
        </Card>
    );
}

/** What has to be ready, in the words of the hospital. We propose nothing. */
export function ReadyForm({ list, path, button, onDone }: { list: ReadyLine[]; path: string; button: string; onDone?: () => void }) {
    const form = useForm<{ lines: { key: string | null; words: string }[] }>({ lines: list.length ? list : [{ key: null, words: '' }] });
    const errors = form.errors as Record<string, string | undefined>;
    const put = (lines: { key: string | null; words: string }[]) => { form.setData('lines', lines); form.clearErrors(); };
    const lines = form.data.lines;
    return (
        <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(path, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone?.(); } }); }}>
            {lines.map((l, i) => <Field key={i} label={`Thing ${i + 1}`} htmlFor={`l-${i}`} error={errors[`lines.${i}.words`]}><div className="flex gap-2"><input id={`l-${i}`} className="min-w-0 flex-1" maxLength={160} autoComplete="off" value={l.words} onChange={(e) => put(lines.map((x, n) => (n === i ? { ...x, words: e.target.value } : x)))} /><Button quiet icon={Trash2} className={small} disabled={lines.length === 1} aria-label={`Take out thing ${i + 1}`} onClick={() => put(lines.filter((_, n) => n !== i))} /></div></Field>)}
            {wrong(errors.lines)}
            <Button quiet icon={Plus} className="justify-self-start" onClick={() => put([...lines, { key: null, words: '' }])}>One more thing</Button>
            <div className="flex flex-wrap gap-2.5">{onDone && <Button quiet onClick={onDone}>Back</Button>}<Button type="submit" disabled={form.processing}>{button}</Button></div>
        </form>
    );
}
