import type { WordsPage, WordsTest } from '@bwm/domain/plain';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { small, taken } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

const states = { none: ['control', 'No words yet'], wait: ['day', 'A doctor has to read it'], good: ['money', 'Patients see it'] } as const;

function Test({ x, check }: { x: WordsTest; check: boolean }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ about: x.about, values: Object.fromEntries(x.parts.map((p) => [p.key, x.values[p.key] ?? ''])) as Record<string, string> });
    const errors = form.errors as Record<string, string | undefined>;
    const [area, words] = states[x.state];
    return (
        <li className="rounded-2xl border-[1.5px] border-line p-4">
            <div className="flex flex-wrap items-start justify-between gap-2"><div className="min-w-0"><b className="font-head text-xl break-words">{x.name}</b><p className="text-mute">{x.lab}</p></div><Pill area={area}>{words}</Pill></div>
            {open ? (
                <form noValidate className="mt-3 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/tests/letters/words/${x.id}`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) setOpen(false); } }); }}>
                    <Field label="What does this test look at?" unit="simple words" htmlFor={`about-${x.id}`} error={errors.about}><textarea id={`about-${x.id}`} rows={3} maxLength={400} value={form.data.about} onChange={(e) => form.setData('about', e.target.value)} /></Field>
                    {x.parts.map((p) => <Field key={p.key} label={`What is ${p.name}?`} unit="if it helps" htmlFor={`v-${p.key}`} error={errors[`values.${p.key}`]}><input id={`v-${p.key}`} maxLength={300} autoComplete="off" value={form.data.values[p.key] ?? ''} onChange={(e) => form.setData('values', { ...form.data.values, [p.key]: e.target.value })} /></Field>)}
                    <p className="text-mute">Say what it is, not what a high or low value means for somebody. That is for the doctor.</p>
                    <div className="flex flex-wrap gap-2.5"><Button type="submit" disabled={form.processing}>Save</Button><Button quiet onClick={() => setOpen(false)}>Back</Button></div>
                </form>
            ) : <>
                {x.about && <p className="mt-2 text-lg break-words">{x.about}</p>}
                {x.parts.some((p) => x.values[p.key]) && <dl className="mt-2 grid gap-1.5">{x.parts.filter((p) => x.values[p.key]).map((p) => <div key={p.key}><dt className="inline font-semibold">{p.name}: </dt><dd className="inline break-words">{x.values[p.key]}</dd></div>)}</dl>}
                {x.by && <p className="mt-2 text-mute">Written by {x.by}{x.checked && `, read by ${x.checked}`}</p>}
                <div className="mt-3 flex flex-wrap gap-2.5">{x.state === 'wait' && check && <Button icon={Check} className={small} aria-label={`I have read the words about ${x.name}`} onClick={() => router.post(`/centre/tests/letters/words/${x.id}/check`, { mark: x.mark }, { preserveScroll: true })}>I have read it, it is right</Button>}<Button quiet icon={Pencil} className={small} aria-label={`${x.about ? 'Change' : 'Write'} the words about ${x.name}`} onClick={() => setOpen(true)}>{x.about ? 'Change' : 'Write'}</Button></div>
            </>}
        </li>
    );
}

/** What each test looks at, for patients. The centre writes it, and a doctor reads it. */
export default function LetterWords({ page: p, ...frame }: CentreFrame & { page: WordsPage }) {
    const form = useForm({ title: '', words: '' });
    const good = p.tests.filter((x) => x.state === 'good').length;
    return (
        <CentreShell at="tests" title="Words for patients" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit(p.may.check ? '/centre/tests/letters' : '/centre/tests')}>Back</Button></div>
            <section className="hero mb-4 rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{p.tests.length === 0 ? 'No test of your own laboratory yet' : `${good} of ${p.tests.length} tests have words`}</h2><p className="mt-1 text-lg">We deliver none. Your centre writes them, and patients see them after a doctor has read them.</p></section>
            <div className="grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                <Card area="money" title="About each test">{p.tests.length ? <ul className="grid gap-2.5">{p.tests.map((x) => <Test key={`${x.id}${x.mark}${x.state}`} x={x} check={p.may.check} />)}</ul> : <p>Describe a test first, under Laboratories and tests.</p>}</Card>
                {p.may.check && <Card area="store" title="Ready sentences" note="One tap puts them under a result">
                    <ul className="grid gap-2">{p.phrases.map((x) => <li key={x.id} className="flex items-start justify-between gap-3 border-b border-line pb-2"><span className="min-w-0 break-words"><b>{x.title}</b><span className="block">{x.words}</span></span><Button quiet icon={Trash2} className={small} aria-label={`Take away ${x.title}`} onClick={() => router.delete(`/centre/tests/letters/sentences/${x.id}`, { preserveScroll: true })}>Away</Button></li>)}</ul>
                    <form noValidate className="mt-3 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post('/centre/tests/letters/sentences', { preserveScroll: true, onSuccess: (x) => { if (taken(x)) form.reset(); } }); }}>
                        <Field label="Short name" htmlFor="s-title" error={form.errors.title}><input id="s-title" maxLength={60} autoComplete="off" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} /></Field>
                        <Field label="The sentence" htmlFor="s-words" error={form.errors.words}><textarea id="s-words" rows={3} maxLength={600} value={form.data.words} onChange={(e) => form.setData('words', e.target.value)} /></Field>
                        <Button type="submit" disabled={form.processing}>Save the sentence</Button>
                    </form>
                </Card>}
            </div>
        </CentreShell>
    );
}
