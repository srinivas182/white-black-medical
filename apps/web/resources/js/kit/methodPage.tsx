import type { PolicyPage, PolicyVersion } from '@bwm/domain/checks';
import type { MethodPage, MethodVersion } from '@bwm/domain/lab-quality';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, BadgeCheck, Check, FileDown, PenLine } from 'lucide-react';
import { useState } from 'react';
import { when } from './lab';
import { MethodForm, sayings, type MethodKind } from './labMethod';
import { day } from './money';
import { small } from './special';
import { Button, Card, Field, Pill } from './ui';

const box = 'mt-0.5 !size-6 !min-h-0 shrink-0';

/** The words as they were written, and the file. */
function Words({ v, kind }: { v: MethodVersion; kind: MethodKind }) {
    return <>{v.changed && <p className="mb-3 rounded-2xl bg-[#fff1cf] p-3.5 break-words"><b>New:</b> {v.changed}</p>}{v.words && <p className="text-lg break-words whitespace-pre-line">{v.words}</p>}{v.pdf !== null && <a href={`${sayings[kind].base}/versions/${v.id}/file`} className="mt-3 inline-flex min-h-12 items-center gap-2 rounded-2xl border-[1.5px] border-line px-5 font-head font-bold"><FileDown size={21} aria-hidden />Get the PDF, {v.pdf} kB</a>}</>;
}

function Read({ v, kind }: { v: MethodVersion; kind: MethodKind }) {
    const form = useForm({ understood: false });
    return (
        <form noValidate className="mt-4 grid gap-3 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post(`${sayings[kind].base}/versions/${v.id}/read`); }}>
            <label className="flex min-h-11 items-start gap-3"><input type="checkbox" className={box} checked={form.data.understood} onChange={(e) => { form.setData('understood', e.target.checked); form.clearErrors(); }} /><span>I have read all of it, and I understand it</span></label>
            {form.errors.understood && <p role="alert" className="font-semibold text-bad">{form.errors.understood}</p>}
            <Button type="submit" icon={Check} className="min-h-14 sm:justify-self-start" disabled={form.processing}>I have read it</Button>
        </form>
    );
}

function Approve({ v, today, kind, alone }: { v: MethodVersion; today: string; kind: MethodKind; /** Nobody else is there: then it needs a reason. */ alone: boolean }) {
    const form = useForm({ seen: v.print, until: '', looked: false, alone: '' });
    return (
        <form noValidate className="mt-4 grid gap-3 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post(`${sayings[kind].base}/versions/${v.id}/approve`); }}>
            <Field label="Counts until" unit="then somebody looks again" htmlFor="a-until" error={form.errors.until}><input id="a-until" type="date" min={today} value={form.data.until} onChange={(e) => { form.setData('until', e.target.value); form.clearErrors('until'); }} /></Field>
            {alone && <Field label="Why does nobody else read it?" htmlFor="a-alone" error={form.errors.alone}><input id="a-alone" maxLength={200} autoComplete="off" placeholder="For example: I work alone here" value={form.data.alone} onChange={(e) => { form.setData('alone', e.target.value); form.clearErrors('alone'); }} /></Field>}
            <label className="flex min-h-11 items-start gap-3"><input type="checkbox" className={box} checked={form.data.looked} onChange={(e) => { form.setData('looked', e.target.checked); form.clearErrors('looked'); }} /><span>I have read all of it, and it is how we work</span></label>
            {form.errors.looked && <p role="alert" className="font-semibold text-bad">{form.errors.looked}</p>}
            <Button type="submit" icon={BadgeCheck} className="min-h-14 sm:justify-self-start" disabled={form.processing}>Approve it</Button>
        </form>
    );
}

/** One method: what counts now, the version that waits, and who has read it. */
export function MethodView({ page: m, kind }: { page: MethodPage | PolicyPage; kind: MethodKind }) {
    const say = sayings[kind];
    const alone = 'alone' in m && m.alone;
    const why = (v: MethodVersion | PolicyVersion) => ('alone' in v && v.alone ? ` Nobody else has read it first: ${v.alone}` : '');
    const [edit, setEdit] = useState(false);
    const [stop, setStop] = useState(false);
    const c = m.current;
    const over = c?.until != null && c.until < m.today;
    const from = m.draft ?? c;
    const left = m.people?.filter((p) => !p.at).length ?? 0;
    return (
        <>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`${say.base}/${say.path}`)}>{say.all}</Button></div>
            <section className="hero flex flex-wrap items-center justify-between gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-0"><h2 className="text-3xl break-words">{m.name}</h2><p className="mt-1 text-lg break-words">{m.tests.length ? m.tests.join(', ') : say.whole}</p></div><Pill area={!m.active ? 'control' : !c ? 'store' : over ? 'support' : 'money'}>{!m.active ? 'Not used any more' : !c ? 'Not approved yet' : over ? 'Its last day has passed' : `Version ${c.number} counts`}</Pill></section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                <div className="grid min-w-0 gap-4">
                    {edit && from !== undefined ? <Card area="setup" title={m.draft ? `Change version ${m.draft.number}` : 'Next version'} note="What counts now stays until somebody has approved the new one"><MethodForm kind={kind} start={{ id: m.id, name: m.name, tests: m.testIds, words: from?.words ?? '', pdf: from?.pdf ?? null, next: c !== null, changed: m.draft?.changed ?? '' }} tests={m.allTests} onDone={() => setEdit(false)} /></Card>
                        : m.draft && m.active && <Card area="centres" title={`Version ${m.draft.number} waits for approval`} note={`Written by ${m.draft.by}`}><Words v={m.draft} kind={kind} />{m.draft.mine && !alone ? <p className="mt-4 rounded-2xl bg-k-tint p-3.5">You wrote it. Somebody else has to read and approve it.</p> : <Approve key={m.draft.print} v={m.draft} today={m.today} kind={kind} alone={alone && m.draft.mine} />}</Card>}
                    {c && <Card area={over ? 'support' : 'money'} title={`Version ${c.number}`} note={c.approved ? `Approved by ${c.approved.by}, ${when(c.approved.at)}. ${over ? 'It counted' : 'Counts'} until ${day(c.until!)}.${why(c)}` : undefined}><Words v={c} kind={kind} />
                        {m.active && (m.read ? <p className="mt-4 flex items-center gap-2 font-semibold"><Check aria-hidden className="shrink-0" />You read it, {when(m.read)}</p> : <Read v={c} kind={kind} />)}</Card>}
                    {m.before.length > 0 && <Card title="Versions before" note="They stay, for whoever asks how it was done then">{m.before.map((v) => <details key={v.id} className="border-b border-line py-2 last:border-0"><summary className="flex min-h-11 cursor-pointer items-center font-semibold">Version {v.number}, {v.approved ? `approved ${when(v.approved.at)} by ${v.approved.by}` : ''}</summary><div className="pb-3"><Words v={v} kind={kind} /></div></details>)}</Card>}
                </div>
                <div className="grid min-w-0 gap-4">
                    {m.people && c && <Card title={left ? `${left} ${left === 1 ? 'has' : 'have'} not read it` : 'Everybody has read it'} note={say.who}><ul className="grid gap-2">{[...m.people].sort((a, b) => Number(!!a.at) - Number(!!b.at)).map((p) => <li key={p.id} className="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-2 last:border-0"><span className="min-w-0 break-words"><b>{p.name}</b>{p.at && <span className="block text-mute">{when(p.at)}</span>}</span><Pill area={p.at ? 'money' : 'day'}>{p.at ? 'Read' : 'Not yet'}</Pill></li>)}</ul></Card>}
                    {m.keep && m.active && !edit && <Card title="More"><div className="flex flex-wrap gap-2.5"><Button quiet icon={PenLine} onClick={() => setEdit(true)}>{m.draft ? 'Change the new version' : 'Write the next version'}</Button>{!stop && <Button quiet className={small} onClick={() => setStop(true)}>Not used any more</Button>}</div>
                        {stop && <div className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5"><p>It goes off the list. Old versions stay.</p><div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setStop(false)}>Back</Button><Button onClick={() => router.post(`${say.base}/${say.path}/${m.id}/stop`)}>Take it off the list</Button></div></div>}</Card>}
                </div>
            </div>
        </>
    );
}
