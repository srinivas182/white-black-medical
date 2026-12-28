import { whatIsNew, isShorter, testWordRules, type DoctorItem, type ReaderPage, type SpeakerItem } from '@bwm/domain/test-words';
import { cutBlanks, sameBlanks, share } from '@bwm/domain/words';
import { Head, router, useForm } from '@inertiajs/react';
import { Check, ExternalLink, KeyRound, LogOut, Pencil, ShieldCheck, SkipForward, X } from 'lucide-react';
import { useState } from 'react';
import { MiniFlower } from '@/kit/Flower';
import { day } from '@/kit/money';
import { useMessage } from '@/kit/page';
import { small, WordsForm } from '@/kit/special';
import { Button, Card, Field, Notice, Pill } from '@/kit/ui';

function Door() {
    const form = useForm({ code: '' });
    return (
        <main data-area="money" className="mx-auto min-h-dvh w-full max-w-xl px-4 py-6 sm:px-8"><Head title="For readers" />
            <header className="mb-4 flex items-center gap-3"><MiniFlower /><div><p className="font-head text-xl font-bold">Black and White Medicals</p><p className="text-mute">For readers</p></div></header>
            <Notice message={useMessage()} />
            <section className="hero rounded-3xl p-6 sm:p-8"><h1 className="text-4xl">Thank you for reading</h1><p className="mt-2 text-lg">First open the link that you got. Then type the code that we told you.</p>
                <form noValidate className="mt-6 grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/reader/open'); }}>
                    <Field label="Code" htmlFor="code" error={form.errors.code}><input id="code" autoComplete="off" autoCapitalize="characters" spellCheck={false} maxLength={14} placeholder="K7M2P-4XQ9R" className="font-head !text-2xl !font-bold tracking-wider uppercase" value={form.data.code} onChange={(e) => { form.setData('code', e.target.value); form.clearErrors(); }} /></Field>
                    <Button type="submit" icon={KeyRound} className="min-h-14 text-xl" disabled={form.processing}>Open it</Button>
                </form></section>
            <p className="mt-5 flex items-start gap-3"><ShieldCheck aria-hidden className="mt-0.5 shrink-0 text-k" /><span>Only texts are here. Nothing about a patient.</span></p>
        </main>
    );
}

/** What is new is marked, and said with words for a screen reader. */
const Marked = ({ old, now }: { old: string | null; now: string }) => old === null ? <>{now}</> : <>{whatIsNew(old, now).map((p, i) => <span key={i}>{i > 0 && ' '}{p.fresh ? <ins className="rounded-md bg-[#ffe9a8] px-1 no-underline"><span className="sr-only">New: </span>{p.text}</ins> : p.text}</span>)}</>;

function ForDoctor({ x, name, number, onSkip }: { x: DoctorItem; name: string; number: string; onSkip: () => void }) {
    const [open, setOpen] = useState<'write' | 'no' | null>(null);
    const form = useForm({ about: x.about, why: x.why });
    const changed = form.data.about.trim() !== x.about || form.data.why.trim() !== x.why;
    const [busy, setBusy] = useState(false);
    const yes = () => { setBusy(true); router.post('/reader/yes', { key: x.key, mark: x.mark }, { onFinish: () => setBusy(false) }); };
    return (
        <Card title={x.title} note={x.also.length ? `Also called ${x.also.join(', ')}` : x.group}>
            {x.old && <div className="mb-3"><Pill area="day">Changed since a doctor signed it</Pill>{(isShorter(x.old.about, x.about) || isShorter(x.old.why, x.why)) && <p className="mt-2 text-mute">Before: {x.old.about} {x.old.why}</p>}</div>}
            {x.asked && <p className="mb-3 rounded-xl bg-[#fdecef] p-3 break-words"><b>Another doctor asked: </b>{x.asked}</p>}
            {open === 'write' ? (
                <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, key: x.key, mark: x.mark })); form.post('/reader/yes'); }}>
                    {([['about', 'What does it look at?'], ['why', 'What is it for?']] as const).map(([k, label]) => <Field key={k} label={label} htmlFor={k} error={form.errors[k]}><textarea id={k} rows={4} maxLength={testWordRules.most} value={form.data[k]} onChange={(e) => { form.setData(k, e.target.value); form.clearErrors(k); }} /></Field>)}
                    <p className="text-mute">Short words. No range and no advice, because everybody with this test reads the same.</p>
                    <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={Check} className="min-h-14" disabled={form.processing || !changed}>Sign my words</Button><Button quiet className="min-h-14" onClick={() => setOpen(null)}>Back</Button></div>
                </form>
            ) : <>
                <div className="grid gap-3 text-xl"><p className="break-words"><Marked old={x.old?.about ?? null} now={x.about} /></p><p className="break-words"><Marked old={x.old?.why ?? null} now={x.why} /></p></div>
                <p className="mt-3 text-mute">We read <a href={x.source} target="_blank" rel="noreferrer" className="inline-flex min-h-11 items-center gap-1 font-semibold underline underline-offset-4">this page<ExternalLink size={16} aria-hidden /></a> of {x.sourceName} on {day(x.readOn)}, and wrote it in our own words.</p>
                {open === 'no' ? <WordsForm path="/reader/no" name="words" label="What is wrong?" button="Send" more={{ key: x.key, mark: x.mark }} onDone={() => setOpen(null)} /> : <>
                    <div className="mt-4 grid gap-2.5 sm:grid-cols-3"><Button icon={Check} className="min-h-14 text-lg" disabled={busy} onClick={yes}>Yes, I sign it</Button><Button quiet icon={Pencil} className="min-h-14" onClick={() => setOpen('write')}>Change it</Button><Button quiet icon={X} className="min-h-14" onClick={() => setOpen('no')}>No</Button></div>
                    <div className="mt-3 flex flex-wrap items-center justify-between gap-2"><p className="text-mute">You sign as {name}, {number}.</p><Button quiet icon={SkipForward} className={small} onClick={onSkip}>Later</Button></div>
                </>}
            </>}
        </Card>
    );
}

const Blanks = ({ text }: { text: string }) => <>{cutBlanks(text).map((p, i) => (p.blank ? <span key={i} className="num rounded-md bg-[#e8ecff] px-1">{p.text}</span> : <span key={i}>{p.text}</span>))}</>;

function ForSpeaker({ x, lang, langName, onSkip }: { x: SpeakerItem; lang: string; langName: string; onSkip: () => void }) {
    const [write, setWrite] = useState(x.text === '');
    const form = useForm({ text: x.text });
    const [busy, setBusy] = useState(false);
    const fits = form.data.text.trim() === '' || sameBlanks(x.en, form.data.text);
    return (
        <Card title={x.place} note={x.two ? 'Two people read this one' : 'One reader is enough'}>
            <p className="font-semibold">English</p><p className="mt-1 text-xl break-words"><Blanks text={x.en} /></p>
            {write ? (
                <form noValidate className="mt-4 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, id: x.id, version: x.version })); form.post('/reader/word'); }}>
                    <Field label={langName} htmlFor="text" error={form.errors.text}><textarea id="text" lang={lang} rows={4} maxLength={1200} value={form.data.text} onChange={(e) => { form.setData('text', e.target.value); form.clearErrors(); }} /></Field>
                    <p className={fits ? 'text-mute' : 'font-semibold'}>{fits ? 'As you would say it to your grandmother, not word for word.' : 'Keep each blank such as {0} as it is. A name, a day or a number comes there.'}</p>
                    <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={Check} className="min-h-14" disabled={form.processing || !fits || form.data.text.trim() === ''}>This is right</Button>{x.text !== '' && <Button quiet className="min-h-14" onClick={() => setWrite(false)}>Back</Button>}<Button quiet icon={SkipForward} className="min-h-14" onClick={onSkip}>Later</Button></div>
                </form>
            ) : <><p className="mt-4 font-semibold">{langName}</p><p lang={lang} className="mt-1 text-xl break-words"><Blanks text={x.text} /></p>
                <div className="mt-4 grid gap-2.5 sm:grid-cols-3"><Button icon={Check} className="min-h-14 text-lg" disabled={busy} onClick={() => { setBusy(true); router.post('/reader/word', { id: x.id, version: x.version }, { onFinish: () => setBusy(false) }); }}>It is right</Button><Button quiet icon={Pencil} className="min-h-14" onClick={() => setWrite(true)}>Say it better</Button><Button quiet icon={SkipForward} className="min-h-14" onClick={onSkip}>Later</Button></div></>}
        </Card>
    );
}

/** One text at a time, so that a doctor or a native speaker can do a few on a phone. */
export default function Reader({ page: p }: { page: ReaderPage | null }) {
    const message = useMessage();
    const [later, setLater] = useState<string[]>([]);
    if (!p) return <Door />;
    const id = (x: DoctorItem | SpeakerItem) => ('key' in x ? `${x.key} ${x.mark}` : `${x.id} ${x.version}`);
    const first = <T extends DoctorItem | SpeakerItem>(items: T[]) => items.find((x) => !later.includes(id(x)));
    const now = p.kind === 'doctor' ? first(p.items) : first(p.items);
    const all = p.left + p.done;
    return (
        <main data-area="money" className="mx-auto min-h-dvh w-full max-w-3xl px-4 py-6 sm:px-8"><Head title="Texts to read" />
            <header className="mb-4 flex flex-wrap items-center justify-between gap-3"><div className="flex min-w-0 items-center gap-3"><MiniFlower /><b className="font-head text-xl break-words">{p.name}</b></div><Button quiet icon={LogOut} onClick={() => router.post('/reader/close')}>Close</Button></header>
            <Notice message={message} />
            <section className="hero mb-4 rounded-3xl p-5 lg:p-7"><h1 className="text-3xl">{p.left === 0 ? 'You have read them all. Thank you' : `${p.left} ${p.left === 1 ? 'text' : 'texts'} to read`}</h1>
                <p className="mt-1 text-lg">{p.kind === 'doctor' ? 'Patients read these words next to a test, all of them the same. Is each one true, and easy to understand?' : `Patients who speak ${p.langName} read these words. Do they sound right to you?`}</p>
                <div role="progressbar" aria-label="Read so far" aria-valuemin={0} aria-valuemax={all} aria-valuenow={p.done} className="mt-4 h-3 overflow-hidden rounded-full bg-white/70"><div className="h-full rounded-full bg-k" style={{ width: `${share(p.done, all)}%` }} /></div><p className="mt-1.5">{p.done} read by you</p></section>
            {p.test && <p className="mb-4 font-semibold">This is a test system. What you say here does not count for real patients.</p>}
            {p.kind === 'doctor' && now && 'key' in now && <ForDoctor key={id(now)} x={now} name={p.name} number={p.number} onSkip={() => setLater([...later, id(now)])} />}
            {p.kind === 'speaker' && now && 'id' in now && <ForSpeaker key={id(now)} x={now} lang={p.lang} langName={p.langName} onSkip={() => setLater([...later, id(now)])} />}
            {!now && p.left > 0 && <Card title="The rest is for later"><Button onClick={() => setLater([])}>Show them again</Button></Card>}
            <p className="mt-5 flex items-start gap-3"><ShieldCheck aria-hidden className="mt-0.5 shrink-0 text-k" /><span>The page is open until {day(p.until)}. It closes by itself after {testWordRules.openMinutes} minutes, and the same code opens it again.</span></p>
        </main>
    );
}
