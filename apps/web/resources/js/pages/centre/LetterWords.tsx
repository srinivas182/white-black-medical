import type { WordsPage, WordsTest } from '@bwm/domain/plain';
import type { ReadyText } from '@bwm/domain/test-words';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, BookOpenCheck, Check, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { small, taken } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

const states = { none: ['control', 'No words yet'], wait: ['day', 'A doctor has to read it'], good: ['money', 'Patients see it'] } as const;

function Test({ x, check, ready }: { x: WordsTest; check: boolean; ready: ReadyText[] | null }) {
    const [open, setOpen] = useState(false);
    const [choose, setChoose] = useState(false);
    const of = (key?: string) => ready?.find((y) => y.key === key);
    const main = of(x.textKey);
    const about = main ? `${main.about} ${main.why}` : x.about;
    const value = (key: string) => of(x.partKeys[key])?.about ?? x.values[key];
    const some = !!main || x.parts.some((p) => of(x.partKeys[p.key]));
    const proposal = !!of(x.suggest.test) || Object.keys(x.suggest.parts).length > 0;
    const form = useForm({ about: x.about, values: Object.fromEntries(x.parts.map((p) => [p.key, x.values[p.key] ?? ''])) as Record<string, string> });
    const errors = form.errors as Record<string, string | undefined>;
    const [area, words] = states[x.state];
    return (
        <li className="rounded-2xl border-[1.5px] border-line p-4">
            <div className="flex flex-wrap items-start justify-between gap-2"><div className="min-w-0"><b className="font-head text-xl break-words">{x.name}</b><p className="text-mute">{x.lab}</p></div>{some ? <Pill area="money" icon={BookOpenCheck}>Ready words</Pill> : <Pill area={area}>{words}</Pill>}</div>
            {choose && ready ? <Choose x={x} ready={ready} onDone={() => setChoose(false)} /> : open ? (
                <form noValidate className="mt-3 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/tests/letters/words/${x.id}`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) setOpen(false); } }); }}>
                    <Field label="What does this test look at?" unit="simple words" htmlFor={`about-${x.id}`} error={errors.about}><textarea id={`about-${x.id}`} rows={3} maxLength={400} value={form.data.about} onChange={(e) => form.setData('about', e.target.value)} /></Field>
                    {x.parts.map((p) => <Field key={p.key} label={`What is ${p.name}?`} unit="if it helps" htmlFor={`v-${p.key}`} error={errors[`values.${p.key}`]}><input id={`v-${p.key}`} maxLength={300} autoComplete="off" value={form.data.values[p.key] ?? ''} onChange={(e) => form.setData('values', { ...form.data.values, [p.key]: e.target.value })} /></Field>)}
                    <p className="text-mute">Say what it is, not what a high or low value means for somebody. That is for the doctor.</p>
                    <div className="flex flex-wrap gap-2.5"><Button type="submit" disabled={form.processing}>Save</Button><Button quiet onClick={() => setOpen(false)}>Back</Button></div>
                </form>
            ) : <>
                {about && <p className="mt-2 text-lg break-words">{about}</p>}
                {x.parts.some((p) => value(p.key)) && <dl className="mt-2 grid gap-1.5">{x.parts.filter((p) => value(p.key)).map((p) => <div key={p.key}><dt className="inline font-semibold">{p.name}: </dt><dd className="inline break-words">{value(p.key)}</dd></div>)}</dl>}
                {!some && x.by && x.about && <p className="mt-2 text-mute">Written by {x.by}{x.checked && `, read by ${x.checked}`}</p>}
                <div className="mt-3 flex flex-wrap gap-2.5">{check && ready && ready.length > 0 && <Button quiet={some || !proposal} icon={BookOpenCheck} className={small} aria-label={`Ready words for ${x.name}`} onClick={() => setChoose(true)}>{some ? 'Other ready words' : 'Ready words'}</Button>}{!some && x.state === 'wait' && check && <Button icon={Check} className={small} aria-label={`I have read the words about ${x.name}`} onClick={() => router.post(`/centre/tests/letters/words/${x.id}/check`, { mark: x.mark }, { preserveScroll: true })}>I have read it, it is right</Button>}<Button quiet icon={Pencil} className={small} aria-label={`${some ? 'Write own' : x.about ? 'Change' : 'Write'} the words about ${x.name}`} onClick={() => setOpen(true)}>{some ? 'Write own words' : x.about ? 'Change' : 'Write'}</Button></div>
            </>}
        </li>
    );
}

/** Ready words for this test and each of its values. The same name is a proposal, and a doctor says yes. */
function Choose({ x, ready, onDone }: { x: WordsTest; ready: ReadyText[]; onDone: () => void }) {
    const fresh = x.textKey === '' && Object.keys(x.partKeys).length === 0;
    const form = useForm({ text: fresh ? x.suggest.test : x.textKey, parts: (fresh ? x.suggest.parts : x.partKeys) as Record<string, string> });
    const pick = (id: string, label: string, value: string, onPick: (k: string) => void) => {
        const r = ready.find((y) => y.key === value);
        return <div key={id}><Field label={label} htmlFor={id}><select id={id} value={value} onChange={(e) => onPick(e.target.value)}><option value="">None of these</option>{ready.map((y) => <option key={y.key} value={y.key}>{y.title}</option>)}</select></Field>{r && <p className="mt-1.5 break-words">{r.about}{id.startsWith('r-') && ` ${r.why}`}</p>}</div>;
    };
    return (
        <form noValidate className="mt-3 grid gap-4 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/tests/letters/words/${x.id}/ready`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            {pick(`r-${x.id}`, `Words about ${x.name}`, form.data.text, (k) => form.setData('text', k))}
            {x.parts.map((p) => pick(`p-${x.id}-${p.key}`, `Words about the value ${p.name}`, form.data.parts[p.key] ?? '', (k) => form.setData('parts', { ...form.data.parts, [p.key]: k })))}
            <p className="text-mute">Is it the same test? Read before you say yes. Where you choose none, your own words stay.</p>
            <div className="flex flex-wrap gap-2.5"><Button type="submit" icon={Check} disabled={form.processing}>Use these words</Button><Button quiet onClick={onDone}>Back</Button></div>
        </form>
    );
}

/** What each test looks at, for patients. The centre writes it, and a doctor reads it. */
export default function LetterWords({ page: p, ...frame }: CentreFrame & { page: WordsPage }) {
    const form = useForm({ title: '', words: '' });
    const good = p.tests.filter((x) => x.state === 'good' || x.textKey !== '' || Object.keys(x.partKeys).length > 0).length;
    return (
        <CentreShell at="tests" title="Words for patients" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit(p.may.check ? '/centre/tests/letters' : '/centre/tests')}>Back</Button></div>
            <section className="hero mb-4 rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{p.tests.length === 0 ? 'No test of your own laboratory yet' : `${good} of ${p.tests.length} tests have words`}</h2><p className="mt-1 text-lg">{p.ready ? `${p.ready.length} ready texts are here to choose from. A doctor of your centre says which one belongs to which test. You can always write your own.` : 'We deliver none. Your centre writes them, and patients see them after a doctor has read them.'}</p></section>
            <div className="grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                <Card area="money" title="About each test">{p.tests.length ? <ul className="grid gap-2.5">{p.tests.map((x) => <Test key={`${x.id}${x.mark}${x.state}${x.textKey}${Object.values(x.partKeys).join()}`} x={x} check={p.may.check} ready={p.ready} />)}</ul> : <p>Describe a test first, under Laboratories and tests.</p>}</Card>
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
