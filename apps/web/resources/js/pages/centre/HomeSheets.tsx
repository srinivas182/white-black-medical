import { type HomeKind, type HomeSheet, type HomeSheets as Page } from '@bwm/domain/going-home';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Languages as Tongue, Pencil, Plus, Signature, X } from 'lucide-react';
import { useState } from 'react';
import { Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { english, Languages, LinesEditor, PageLines, toDraft, toSend, Translate, type Draft } from '@/kit/gohome';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small, taken, wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

const kinds: HomeKind[] = ['why', 'done', 'home', 'now', 'call'];

function Write({ old, onDone }: { old?: HomeSheet; onDone: () => void }) {
    const form = useForm<{ replaces: string | null; name: string; lines: Draft[] }>({ replaces: old?.signed ? old.id : null, name: old?.name ?? '', lines: old?.lines.map(toDraft) ?? [] });
    const errors = form.errors as Record<string, string | undefined>;
    return (
        <Card area="setup" title={old ? `New version: ${old.name}` : 'A sheet for going home'} note="Your hospital writes every word. Nothing comes from us" className="mb-4"><form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, lines: toSend(d.lines) }) as never); form.post('/centre/going-home/sheets', { onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            <Field label="Name" unit="for the staff, for example the illness" htmlFor="s-name" error={errors.name}><input id="s-name" maxLength={120} autoComplete="off" value={form.data.name} onChange={(e) => { form.setData('name', e.target.value); form.clearErrors(); }} /></Field>
            <p>Write only what is true for everybody. Visits, phone numbers and what belongs to one patient come on the page of the patient.</p>
            <LinesEditor lines={form.data.lines} kinds={kinds} errors={errors} onChange={(l) => { form.setData('lines', l); form.clearErrors(); }} />
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save for the signature</Button></div>
        </form></Card>
    );
}

function One({ p, s, onNew, onTranslate }: { p: Page; s: HomeSheet; onNew: () => void; onTranslate: () => void }) {
    const form = useForm({ read: false as boolean });
    const text = english(s.lines);
    return (
        <Card area={s.signed ? 'money' : 'day'} title={s.name} note={`Written by ${s.by}, ${day(s.at.slice(0, 10))}.${s.signed ? ` Signed by ${s.signed.by}, ${day(s.signed.at.slice(0, 10))}` : ' Nobody can use it yet'}`} action={<Pill area={s.signed ? 'money' : 'day'} icon={s.signed ? Signature : undefined}>{s.signed ? 'Signed' : s.replaces ? 'New version, not signed' : 'Not signed'}</Pill>}>
            <PageLines lines={s.lines} text={text} />
            {!s.signed && p.can.sign && (s.byId === p.me ? <p className="mt-3 rounded-2xl bg-[#e8ecff] p-3.5">You wrote it. Another doctor has to read and sign it.</p> : <form noValidate className="mt-3 grid gap-2.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/going-home/sheets/${s.id}/sign`, { preserveScroll: true }); }}><Tick on={form.data.read} onFlip={() => { form.setData('read', !form.data.read); form.clearErrors(); }}>I have read every line, and I agree</Tick>{wrong(form.errors.read)}<Button type="submit" icon={Signature} aria-label={`Sign it: ${s.name}`} disabled={form.processing}>Sign it</Button></form>)}
            <Languages words={s.words} text={text} me={p.me} may={p.can.write} of={s.name} />
            {p.can.write && <div className="mt-4 flex flex-wrap gap-2.5">{s.signed && <Button quiet icon={Pencil} className={small} aria-label={`New version of ${s.name}`} onClick={onNew}>New version</Button>}<Button quiet icon={Tongue} className={small} aria-label={`Another language for ${s.name}`} onClick={onTranslate}>Another language</Button><Button quiet icon={X} className={small} aria-label={`Take away ${s.name}`} onClick={() => router.post(`/centre/going-home/sheets/${s.id}/off`, {}, { preserveScroll: true })}>Take away</Button></div>}
        </Card>
    );
}

/** What the hospital always says, for each illness or operation: written, signed, and in the languages of its patients. */
export default function HomeSheets({ page: p, ...frame }: CentreFrame & { page: Page }) {
    const [does, setDoes] = useState<{ kind: 'write' | 'translate'; sheet?: HomeSheet } | null>(null);
    const begin = (kind: 'write' | 'translate', sheet?: HomeSheet) => { setDoes({ kind, sheet }); window.scrollTo(0, 0); };
    const signed = p.sheets.filter((s) => s.signed).length;
    return (
        <CentreShell at="goingHome" title="Sheets for going home" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/going-home')}>Going home</Button></div>
            {does?.kind === 'write' ? <Write old={does.sheet} onDone={() => setDoes(null)} /> : does?.sheet ? <Translate title={`${does.sheet.name} in another language`} path={`/centre/going-home/sheets/${does.sheet.id}/words`} text={english(does.sheet.lines)} onDone={() => setDoes(null)} /> : <section className="hero mb-4 flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{p.sheets.length === 0 ? 'Nothing is written yet' : `${signed} of ${p.sheets.length} can be used`}</h2><p className="mt-1 text-lg">One person writes, a doctor reads and signs. Another language needs two people who speak it.</p></div>{p.can.write && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => begin('write')}>Write one</Button>}</section>}
            <div className="grid items-start gap-4 lg:grid-cols-2">{p.sheets.map((s) => <One key={s.id} p={p} s={s} onNew={() => begin('write', s)} onTranslate={() => begin('translate', s)} />)}</div>
        </CentreShell>
    );
}
