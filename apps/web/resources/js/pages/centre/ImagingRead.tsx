import { land } from '@bwm/domain/place';
import { examWords, readPlaces, type OlderPicture, type PictureReport, type ReadOn, type ReadRow, type ReportWords } from '@bwm/domain/imaging';
import type { HelpOffer } from '@bwm/domain/ai-note';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, ExternalLink, EyeOff, FileSignature, Save, Siren, ZoomIn, ZoomOut } from 'lucide-react';
import { useEffect, useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { Doubts, when } from '@/kit/imaging';
import { NoteHelper } from '@/kit/NoteHelp';
import type { CentreFrame } from '@/kit/page';
import { ReportText } from '@/kit/reading';
import { Chips, small, wrong } from '@/kit/special';
import { Button, Card, Choice, Field, Pill } from '@/kit/ui';

interface Desk extends ReadRow {
    reason: string; from: string; askedBy: string; note: string; sex: string; files: string[]; draft: ReportWords | null; registration: string; older: OlderPicture[]; report: PictureReport | null; viewer: { practice: boolean } | null; mostCompared: number; help: HelpOffer | null;
}

/** One pane. No tool to measure, no change of light: this is not a viewer for a diagnosis, and it says so on each picture. */
function Pane({ title, order, files, big }: { title: string; order: string; files: string[]; big: boolean }) {
    const [at, setAt] = useState(0);
    const file = files[at] ?? files[0];
    return (
        <figure className="m-0 min-w-0"><figcaption className="mb-1.5 font-semibold break-words">{title}</figcaption>
            {file ? <div tabIndex={big ? 0 : undefined} role={big ? 'region' : undefined} aria-label={big ? `${title}, larger. Scroll to move` : undefined} className={`relative h-80 rounded-2xl bg-black lg:h-96 ${big ? 'overflow-auto' : 'overflow-hidden'}`}><img src={`/centre/imaging/orders/${order}/files/${file}`} alt={title} className={big ? 'w-[200%] max-w-none' : 'size-full object-contain'} />
                {!big && <span className="absolute inset-x-0 bottom-0 bg-black/75 px-3 py-1.5 text-center font-semibold text-white">Not for a diagnosis</span>}</div>
                : <p className="grid h-40 place-items-center rounded-2xl border-[1.5px] border-dashed border-line p-4 text-center">No picture is kept here. Look in the archive.</p>}
            {files.length > 1 && <div role="group" aria-label={`Pictures of ${title}`} className="mt-2 flex flex-wrap gap-2">{files.map((f, i) => <button key={f} type="button" aria-pressed={i === at} onClick={() => setAt(i)} className={`min-h-11 min-w-11 rounded-xl border-[1.5px] px-3 font-semibold ${i === at ? 'border-k bg-k-tint' : 'border-line'}`}>{i + 1}</button>)}</div>}
        </figure>
    );
}

function Compare({ d }: { d: Desk }) {
    const [with_, setWith] = useState(d.older.find((o) => o.same && o.files.length)?.id ?? d.older.find((o) => o.files.length)?.id ?? d.older[0]?.id ?? '');
    const [big, setBig] = useState(false);
    const other = d.older.find((o) => o.id === with_);
    if (!d.files.length && !d.older.length) return <Card area="control" title="Pictures"><p>No picture is kept here, and no older one is known. Look in the archive.</p></Card>;
    return (
        <Card area="control" title="Now and before">
            <p className="mb-3 flex items-start gap-2.5 rounded-2xl bg-[#fff1cf] p-3.5"><EyeOff size={22} aria-hidden className="mt-0.5 shrink-0" /><span><b>Only to look at, not for a diagnosis.</b> The pictures are smaller here than the real ones. Read them in a licensed viewer.</span></p>
            {d.older.length > 0 && <Field label="Compare with" htmlFor="with"><select id="with" value={with_} onChange={(e) => setWith(e.target.value)}>{d.older.map((o) => <option key={o.id} value={o.id}>{o.words}{o.files.length ? '' : ' (no picture here)'}</option>)}</select></Field>}
            <div className={`mt-3 grid gap-3 ${other ? 'sm:grid-cols-2' : ''}`}><Pane title={`Now: ${examWords(d)}`} order={d.id} files={d.files} big={big} />{other && <Pane key={other.id} title={`Before: ${other.words}`} order={other.id} files={other.files} big={big} />}</div>
            <div className="mt-3 flex flex-wrap items-center gap-2.5">{(d.files.length > 0 || !!other?.files.length) && <Button quiet icon={big ? ZoomOut : ZoomIn} className={small} aria-pressed={big} onClick={() => setBig(!big)}>{big ? 'Whole picture' : 'Larger'}</Button>}
                {d.viewer && <a href={`/centre/imaging/orders/${d.id}/viewer`} target="_blank" rel="noreferrer" className="inline-flex min-h-11 items-center gap-2 rounded-2xl bg-k px-4 font-semibold text-white"><ExternalLink size={18} aria-hidden />Open in the licensed viewer</a>}</div>
            {other?.conclusion && <p className="mt-3 rounded-2xl bg-k-tint p-3.5 break-words"><b>What the report said then:</b> {other.conclusion}</p>}
        </Card>
    );
}

export default function ImagingRead({ desk: d, doubts, ...frame }: CentreFrame & { desk: Desk; doubts: string[] }) {
    const old = d.report;
    const form = useForm({
        seen: d.draft?.seen ?? old?.seen ?? '', conclusion: d.draft?.conclusion ?? old?.conclusion ?? '', limits: d.draft?.limits ?? old?.limits ?? '', compared: old?.compared.map((c) => c.id) ?? ([] as string[]), urgent: null as boolean | null, readOn: '' as ReadOn | '', registration: d.registration, why: '', help: null as string | null, version: old?.version ?? 0, sure: false as boolean,
    });
    const x = form.data;
    const e = form.errors as Record<string, string | undefined>;
    const [kept, setKept] = useState(`${x.seen}|${x.conclusion}|${x.limits}`);
    const now = `${x.seen}|${x.conclusion}|${x.limits}`;
    const set = <K extends keyof typeof x>(k: K, v: (typeof x)[K]) => { form.setData(k as never, v as never); form.clearErrors(k as never); };
    const [leave, setLeave] = useState(false);
    const written = now !== kept || d.draft !== null;
    // The browser asks before words get lost.
    useEffect(() => { const stay = (ev: BeforeUnloadEvent) => { if (now !== kept) ev.preventDefault(); }; window.addEventListener('beforeunload', stay); return () => window.removeEventListener('beforeunload', stay); }, [now, kept]);
    const base = `/centre/imaging/orders/${d.id}`;
    const keep = () => router.post(`${base}/keep`, { seen: x.seen, conclusion: x.conclusion, limits: x.limits }, { preserveScroll: true, preserveState: true, onSuccess: () => setKept(now) });
    const sign = (sure: boolean) => { form.transform((y) => ({ ...y, sure })); form.post(`${base}/report`, { preserveScroll: true, preserveState: true }); };
    return (
        <CentreShell at="imaging" title="Report" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/imaging/reading')}>The list</Button><Button quiet disabled={form.processing} onClick={() => (written && !leave ? setLeave(true) : router.post(`${base}/leave`))}>Put it back</Button></div>
            {leave && <div role="alert" className="mb-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#fff1cf] p-4"><p className="min-w-60 flex-1"><b>Your words are lost then.</b> To keep them, tap “Keep it, sign later”.</p><Button quiet onClick={() => setLeave(false)}>Go on writing</Button><Button onClick={() => { setKept(now); router.post(`${base}/leave`); }}>Throw the words away</Button></div>}
            <section className="hero rounded-3xl p-5 lg:p-7">{d.urgent && <p className="mb-2"><Pill area="support" icon={Siren}>Urgent</Pill></p>}<h2 className="text-3xl break-words">{d.patient}, {d.age}</h2><p className="mt-1 text-xl font-semibold break-words">{examWords(d)}</p><p className="mt-1 text-lg break-words"><b>Question:</b> {d.reason}</p>
                <p className="mt-1 text-mute break-words">Order {d.number}, made on {when(d.at)}. Asked by {d.from || d.askedBy}.{d.note && ` Note: ${d.note}`}</p></section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <div className="grid min-w-0 gap-4"><Compare d={d} />{old && <Card title={`Signed now: version ${old.version}`}><ReportText r={old} /></Card>}</div>
                <Card area="money" title={old ? 'Correct the report' : 'Write the report'} note={old ? 'It becomes a new version. The old one stays' : undefined}>
                    {d.help && <div className="mb-4"><NoteHelper picture base={base} offer={d.help} template="" onTake={(b, id) => form.setData((y) => ({ ...y, help: id, seen: [y.seen.trim(), b.found].filter(Boolean).join('\n'), conclusion: [y.conclusion.trim(), b.think].filter(Boolean).join('\n') }))} /></div>}
                    <form noValidate className="grid gap-4" onSubmit={(ev) => { ev.preventDefault(); sign(false); }}>
                        {old && <Field label="What was wrong, or what is new?" htmlFor="why" error={e.why}><input id="why" maxLength={300} autoComplete="off" value={x.why} onChange={(ev) => set('why', ev.target.value)} /></Field>}
                        <Field label="What was seen" htmlFor="seen" error={e.seen}><textarea id="seen" rows={7} maxLength={6000} value={x.seen} onChange={(ev) => set('seen', ev.target.value)} /></Field>
                        <Field label="Conclusion" unit="the answer to the question" htmlFor="conclusion" error={e.conclusion}><textarea id="conclusion" rows={3} maxLength={2000} value={x.conclusion} onChange={(ev) => set('conclusion', ev.target.value)} /></Field>
                        <Field label="What limits it" unit="if something does" htmlFor="limits" error={e.limits}><input id="limits" maxLength={500} autoComplete="off" placeholder="For example: could not lie still" value={x.limits} onChange={(ev) => set('limits', ev.target.value)} /></Field>
                        {d.older.length > 0 && <fieldset><legend className="mb-1.5 font-semibold">Compared with</legend><div className="grid gap-1">{d.older.slice(0, 8).map((o) => <label key={o.id} className="flex min-h-11 items-center gap-3"><input type="checkbox" checked={x.compared.includes(o.id)} disabled={!x.compared.includes(o.id) && x.compared.length >= d.mostCompared} onChange={(ev) => set('compared', ev.target.checked ? [...x.compared, o.id] : x.compared.filter((i) => i !== o.id))} className="!size-6 !min-h-0 shrink-0" /><span className="min-w-0 break-words">{o.words}</span></label>)}</div>{wrong(e.compared)}</fieldset>}
                        <fieldset className="grid gap-2.5"><legend className="mb-1.5 font-semibold">Can it wait?</legend>
                            <Choice on={x.urgent === false} onPick={() => set('urgent', false)} title="It can wait" note="The doctor who asked finds it on the list" icon={Check} area="money" />
                            <Choice on={x.urgent === true} onPick={() => set('urgent', true)} title="It cannot wait" note="One doctor gets it now, by name, then the next one, until somebody confirms it" icon={Siren} area="support" />{wrong(e.urgent)}</fieldset>
                        <Chips label="Where did you read it?" options={readPlaces(d.kind)} value={x.readOn} onPick={(k) => set('readOn', k)} error={e.readOn} />
                        <Field label={`Your ${land().offices.council.name} number`} htmlFor="registration" error={e.registration}><input id="registration" maxLength={14} autoComplete="off" value={x.registration} onChange={(ev) => set('registration', ev.target.value)} /></Field>
                        {doubts.length > 0 && <div role="alert" className="rounded-2xl bg-[#fff1cf] p-4"><Doubts doubts={doubts} /><Button className="mt-3" disabled={form.processing} onClick={() => sign(true)}>It is right, sign it</Button></div>}
                        <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={FileSignature} className="min-h-14" disabled={form.processing}>Sign the report</Button><Button quiet icon={Save} disabled={form.processing || now === kept} onClick={keep}>Keep it, sign later</Button></div>
                        <p className="text-mute">Signed with your name, number and the time. After that it can only be corrected with a new version.</p>
                    </form>
                </Card>
            </div>
        </CentreShell>
    );
}
