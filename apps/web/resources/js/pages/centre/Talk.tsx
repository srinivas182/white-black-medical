import { newKey } from '@bwm/domain/bill';
import { endsFor, talkEnds, talkKinds, yesHow, type TalkEnd, type TalkFile } from '@bwm/domain/talk';
import { router, useForm } from '@inertiajs/react';
import { Ban, BadgeCheck, CheckCheck, FileText, ImagePlus, Link2, Send, Signature as Sign, UserPlus, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { noOutside, OutsideFields } from '@/kit/outside';
import type { CentreFrame } from '@/kit/page';
import { shrink } from '@/kit/photo';
import { ShownFacts, TalkLines, TalkPill, when } from '@/kit/talks';
import { Button, Card, Choice, Field, Pill } from '@/kit/ui';
import { Signature } from '@/kit/ways';

function Write({ t, base }: { t: TalkFile; base: string }) {
    const form = useForm({ key: newKey(), words: '', sure: false as boolean, picture: null as File | null });
    const [look, setLook] = useState('');
    const pick = useRef<HTMLInputElement>(null);
    const nameless = t.kind === 'nameless';
    return (
        <form noValidate className="mt-4 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`${base}/lines`, { preserveScroll: true, forceFormData: form.data.picture !== null, onSuccess: () => { form.setData({ key: newKey(), words: '', sure: false, picture: null }); setLook(''); } }); }}>
            {look && <div className="flex items-center gap-3 rounded-2xl bg-k-tint p-2.5"><img src={look} alt="The photo you chose" className="h-20 rounded-xl" /><span className="flex-1">Only what is needed? No face?</span><Button quiet icon={X} className="!min-h-11" onClick={() => { form.setData('picture', null); setLook(''); }}>Take away</Button></div>}
            <Field label="Write" htmlFor="words" error={form.errors.words ?? form.errors.picture}><textarea id="words" rows={2} maxLength={2000} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            {nameless && form.errors.sure && <label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.sure} onChange={(e) => form.setData('sure', e.target.checked)} className="!size-6 !min-h-0 shrink-0" />Nobody can know from it who this is</label>}
            <div className="flex flex-wrap gap-2.5"><Button quiet={t.mayAdvise || t.state === 'advised'} type="submit" icon={Send} disabled={form.processing}>Send</Button>{!nameless && <Button quiet icon={ImagePlus} onClick={() => pick.current?.click()}>Photo</Button>}
                <input ref={pick} type="file" accept="image/*" className="hidden" aria-label="Choose a photo" onChange={(e) => { const f = e.target.files?.[0]; e.target.value = ''; if (f) void shrink(f).then((s) => { if (s) { form.setData('picture', s.file); form.clearErrors(); setLook(s.look); } else form.setError('picture', 'This file is not a picture we can open.'); }); }} /></div>
        </form>
    );
}

function Advise({ base, onDecline }: { base: string; onDecline: (() => void) | null }) {
    const form = useForm({ key: newKey(), words: '' });
    return (
        <Card area="money" title="Your advice" note="Signed with your name. Nobody can change it afterwards." className="mt-4">
            <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`${base}/advice`, { preserveScroll: true, onSuccess: () => form.setData({ key: newKey(), words: '' }) }); }}>
                <Field label="Advice" htmlFor="advice" error={form.errors.words}><textarea id="advice" rows={4} maxLength={4000} value={form.data.words} placeholder="What you would do, and why. What would change your mind." onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field>
                <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={Sign} className="min-h-14" disabled={form.processing}>Sign the advice</Button>{onDecline && <Button quiet className="min-h-14" onClick={onDecline}>I cannot help here</Button>}</div>
            </form>
        </Card>
    );
}

function Finish({ t, base }: { t: TalkFile; base: string }) {
    const advised = t.lines.some((l) => l.kind === 'advice');
    const ends = endsFor(advised);
    const form = useForm({ end: (ends.length === 1 ? ends[0] : '') as TalkEnd | '', words: '' });
    return (
        <Card area={advised ? 'money' : undefined} title="What do you do now?" note="It is your decision. Then it is finished, and nobody from outside gets in any more." className="mt-4">
            <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`${base}/finish`, { onSuccess: () => window.scrollTo(0, 0) }); }}>
                <div className="grid gap-2.5 sm:grid-cols-3">{ends.map((k) => <Choice key={k} on={form.data.end === k} title={talkEnds[k].title} onPick={() => { form.setData('end', k); form.clearErrors(); }} />)}</div>{form.errors.end && <p role="alert" className="font-semibold text-bad">{form.errors.end}</p>}
                <Field label="In your words" unit={form.data.end === 'yes' ? 'if you want' : 'what, and why'} htmlFor="end-words" error={form.errors.words}><textarea id="end-words" rows={2} maxLength={1000} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
                <Button type="submit" quiet={!advised} icon={CheckCheck} className="min-h-14 sm:justify-self-start" disabled={form.processing}>Finish it</Button>
            </form>
        </Card>
    );
}

function More({ t, team, base, onDone }: { t: TalkFile; team: { id: string; name: string }[]; base: string; onDone: () => void }) {
    const form = useForm({ person: '', agreed: false as boolean, ...noOutside });
    const left = team.filter((m) => !t.guests.some((g) => g.name === m.name && !g.outside));
    return (
        <form noValidate className="mt-3 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`${base}/doctors`, { onSuccess: onDone }); }}>
            {t.kind === 'team' ? <Field label="Colleague" htmlFor="more" error={form.errors.person}><select id="more" value={form.data.person} onChange={(e) => { form.setData('person', e.target.value); form.clearErrors(); }}><option value="">Choose</option>{left.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</select></Field> : <>{t.kind === 'named' && <div className="rounded-2xl bg-[#fff1cf] p-3.5"><p><b>Ask the patient again.</b> The yes was for the first doctor.</p><label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.agreed} onChange={(e) => { form.setData('agreed', e.target.checked); form.clearErrors('agreed'); }} className="!size-6 !min-h-0 shrink-0" />The patient says yes to this doctor too</label>{form.errors.agreed && <p role="alert" className="font-semibold text-bad">{form.errors.agreed}</p>}</div>}<OutsideFields t={form.data} errors={form.errors} onChange={(k, v) => { form.setData((d) => ({ ...d, [k]: v })); form.clearErrors(k); }} /></>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="flex-1 sm:flex-none" disabled={form.processing}>Ask too</Button></div>
        </form>
    );
}

export default function Talk({ talk: t, team, ...frame }: CentreFrame & { talk: TalkFile; team: { id: string; name: string }[] }) {
    const base = `/centre/talks/${t.id}`;
    const [more, setMore] = useState(false);
    const over = t.state === 'over';
    // Somebody may write now. Looks by itself, also when nobody touches the page.
    useEffect(() => { if (over) return; const timer = setInterval(() => { if (!document.hidden) router.reload({ only: ['talk'] }); }, 15_000); return () => clearInterval(timer); }, [over]);
    const waiting = t.guests.filter((g) => g.state === 'asked').map((g) => g.name);
    const head = over ? 'It is finished' : t.state === 'advised' ? (t.mine ? 'Advice is here' : 'You gave advice') : t.mayAdvise ? `${t.by} asks you` : t.state === 'nobody' ? 'Nobody can help. Ask somebody else' : `Waits for ${waiting.join(', ')}`;
    return (
        <CentreShell at="talks" title="Ask others" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7">
                <h2 className="text-3xl break-words">{head}</h2><p className="mt-1 text-lg break-words">About {t.patient}. Asked by {t.by}, {when(t.at)}</p>
                <p className="mt-2 flex flex-wrap gap-1.5"><TalkPill state={t.state} /><Pill area={talkKinds[t.kind].area}>{talkKinds[t.kind].title}</Pill></p>
            </section>
            {t.late && <p className="mt-4 rounded-3xl bg-[#fff1cf] p-4 sm:p-5"><b>Nobody has answered yet.</b> Call, or ask one more doctor. Do not let the patient wait for this.</p>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                <div className="min-w-0">
                    <Card title="The question"><p className="mb-4 text-lg break-words whitespace-pre-line">{t.question}</p><TalkLines lines={t.lines} photoAt={`${base}/photos`} empty="Nobody has written yet." />{t.mayWrite && <Write key={t.lines.length} t={t} base={base} />}</Card>
                    {t.mayAdvise && <Advise base={base} onDecline={t.guests.some((g) => g.me && g.state === 'asked') ? () => router.post(`${base}/decline`, {}, { preserveScroll: true }) : null} />}
                    {t.mayEnd && <Finish key={String(t.lines.some((l) => l.kind === 'advice'))} t={t} base={base} />}
                    {t.end && <Card area={talkEnds[t.end.kind].area} title={talkEnds[t.end.kind].title} className="mt-4">{t.end.words && <p className="break-words whitespace-pre-line">{t.end.words}</p>}<p className="mt-1 text-mute">{t.end.by}{t.end.at && `, ${when(t.end.at)}`}</p></Card>}
                </div>
                <div className="grid min-w-0 gap-4">
                    <Card title="Who is asked">
                        <ul className="grid gap-3">{t.guests.map((g) => (
                            <li key={g.id} aria-label={g.name} className="grid gap-1.5 border-b border-line pb-3 last:border-0 last:pb-0">
                                <span className="flex flex-wrap items-center gap-2"><b className="font-head text-lg break-words">{g.name}</b><Pill area={g.state === 'advised' ? 'money' : g.state === 'asked' ? 'day' : 'control'} icon={g.state === 'advised' ? BadgeCheck : undefined}>{g.state === 'advised' ? 'Gave advice' : g.state === 'declined' ? 'Cannot help' : g.state === 'stopped' ? 'Stopped' : g.outside && !g.opened ? 'Not opened yet' : 'Asked'}</Pill></span>
                                {g.outside && <span className="break-words text-mute">{g.field}, {g.number}. {g.known}. {g.opened ? `First opened ${when(g.opened)}.` : ''} {g.state !== 'stopped' && !over && g.until && (g.over ? 'The link has ended.' : `Open until ${when(g.until)}.`)}</span>}
                                {g.outside && t.mine && !over && g.state !== 'stopped' && <span className="flex flex-wrap gap-2"><Button quiet icon={Link2} className="!min-h-11 !px-3.5 !text-base" aria-label={`New link for ${g.name}`} onClick={() => router.post(`${base}/doctors/${g.id}/again`, {}, { preserveScroll: true })}>New link</Button><Button quiet icon={Ban} className="!min-h-11 !px-3.5 !text-base" aria-label={`Stop ${g.name}`} onClick={() => router.post(`${base}/doctors/${g.id}/stop`, {}, { preserveScroll: true })}>Stop</Button></span>}
                            </li>
                        ))}</ul>
                        {t.mine && !over && t.guests.length < 4 && (more ? <More t={t} team={team} base={base} onDone={() => setMore(false)} /> : <Button quiet icon={UserPlus} className="mt-3" onClick={() => setMore(true)}>Ask one more</Button>)}
                    </Card>
                    {t.kind !== 'team' && <Card title="What they can read" note="Copied when you asked. It does not change."><ShownFacts s={t.shown} /></Card>}
                    {t.yes && <Card title="The yes of the patient"><p className="break-words"><b>{t.yes.name}</b> ({t.yes.by.toLowerCase()}), {when(t.yes.at)}</p><p className="text-mute">{t.yes.how === 'signed' ? 'Signed on the screen' : yesHow.said}</p>{t.yes.lines && <div className="mt-2"><Signature lines={t.yes.lines} name={t.yes.name} /></div>}</Card>}
                    <Button quiet icon={FileText} onClick={() => router.visit(`/centre/patients/${t.patientId}/story`)}>Story of the patient</Button>
                </div>
            </div>
        </CentreShell>
    );
}
