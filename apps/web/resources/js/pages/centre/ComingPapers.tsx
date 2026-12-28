import type { StayPapersPage } from '@bwm/domain/stay-ahead';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Plus } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small, taken } from '@/kit/special';
import { Button, Card, Field } from '@/kit/ui';

type Paper = StayPapersPage['papers'][number];

function Write({ p, onDone }: { p?: Paper; onDone: () => void }) {
    const form = useForm({ id: p?.id ?? null, title: p?.title ?? '', body: p?.body ?? '', no: p?.no ?? '' });
    return (
        <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post('/centre/beds/papers', { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            <Field label="Name of the paper" htmlFor="paper-title" error={form.errors.title}><input id="paper-title" maxLength={100} autoComplete="off" value={form.data.title} onChange={(e) => { form.setData('title', e.target.value); form.clearErrors('title'); }} /></Field>
            <Field label="The words" unit="simple and short" htmlFor="paper-body" error={form.errors.body}><textarea id="paper-body" rows={8} maxLength={6000} value={form.data.body} onChange={(e) => { form.setData('body', e.target.value); form.clearErrors('body'); }} /></Field>
            <Field label="What happens when somebody says no?" unit="the patient reads it too" htmlFor="paper-no" error={form.errors.no}><input id="paper-no" maxLength={300} autoComplete="off" value={form.data.no} onChange={(e) => { form.setData('no', e.target.value); form.clearErrors('no'); }} /></Field>
            {p && <p>New words are a new paper. Whoever still comes is asked again. Old answers stay with the old words.</p>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save the paper</Button></div>
        </form>
    );
}

/** The own papers of the hospital, and its list of what to bring. */
export default function ComingPapers({ page: p, ...frame }: CentreFrame & { page: StayPapersPage }) {
    const [at, setAt] = useState('');
    const thing = useForm({ words: '' });
    return (
        <CentreShell at="beds" title="Papers and list" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/beds/coming')}>Who comes</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">What patients read before they come</h2><p className="mt-1 text-lg">Your own words. We put none in. Let your lawyer read the papers first.</p></section>
            <p className="mt-4 rounded-2xl bg-[#fff1cf] p-4"><b>Never ask here for a yes to an operation or a treatment.</b> That needs a talk with the doctor, not a tap at home.</p>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card title="Papers with yes or no" note="For example the rules of the house">
                    {p.papers.length === 0 && at !== 'new' && <p>No papers yet.</p>}
                    <ul className="grid gap-3">{p.papers.map((x) => <li key={x.id} className="rounded-2xl border-[1.5px] border-line p-3.5">{at === x.id ? <Write p={x} onDone={() => setAt('')} /> : <><b className="font-head text-lg break-words">{x.title}</b><p className="line-clamp-3 break-words whitespace-pre-wrap">{x.body}</p><p className="mt-1 break-words text-mute">If no: {x.no} Since {day(x.since.slice(0, 10))}.</p><div className="mt-2 flex flex-wrap gap-2.5"><Button quiet className={small} aria-label={`New words: ${x.title}`} onClick={() => setAt(x.id)}>New words</Button><Button quiet className={small} aria-label={`Do not ask any more: ${x.title}`} onClick={() => router.post(`/centre/beds/papers/${x.id}/off`, {}, { preserveScroll: true })}>Do not ask any more</Button></div></>}</li>)}</ul>
                    <div className="mt-3">{at === 'new' ? <Write onDone={() => setAt('')} /> : <Button quiet icon={Plus} onClick={() => setAt('new')}>Write a paper</Button>}</div>
                </Card>
                <Card title="What to bring" note="Patients can tick it at home">
                    {p.things.length === 0 ? <p>Nothing on the list yet.</p> : <ul className="grid gap-2">{p.things.map((x) => <li key={x.id} className="flex flex-wrap items-center gap-3 rounded-xl bg-[#f4f6fb] px-3 py-1.5"><span className="min-w-32 flex-1 break-words">{x.words}</span><Button quiet className={small} aria-label={`Take off: ${x.words}`} onClick={() => router.post(`/centre/beds/things/${x.id}/off`, {}, { preserveScroll: true })}>Take off</Button></li>)}</ul>}
                    <form noValidate className="mt-3 flex flex-wrap items-end gap-2.5" onSubmit={(e) => { e.preventDefault(); thing.post('/centre/beds/things', { preserveScroll: true, onSuccess: (x) => { if (taken(x)) thing.reset(); } }); }}><div className="min-w-44 flex-1"><Field label="Add something" htmlFor="thing-words" error={thing.errors.words}><input id="thing-words" maxLength={120} autoComplete="off" value={thing.data.words} onChange={(e) => { thing.setData('words', e.target.value); thing.clearErrors(); }} /></Field></div><Button type="submit" quiet icon={Plus} disabled={thing.processing}>Add</Button></form>
                </Card>
            </div>
        </CentreShell>
    );
}
