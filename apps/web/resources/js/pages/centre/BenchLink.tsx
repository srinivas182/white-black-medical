import { fileColumns, linkSays, samplePlaces, settingsText, talkWays, type CodeLine, type ControlLine, type LinkPage, type TalkWay } from '@bwm/domain/lab-machines';
import { rangeWords } from '@bwm/domain/lab-results';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Copy, KeyRound, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { NothingYet, when } from '@/kit/lab';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

type Errors = Record<string, string | undefined>;

function Way({ p }: { p: LinkPage }) {
    const form = useForm({ way: p.way, sample_at: p.sampleAt || 'OBR-3', columns: { sample: '', code: '', value: '', unit: '', flag: '', ...p.columns } as Record<string, string>, plain: p.way ? p.plain : 'N', quiet_hours: p.quietHours === null ? '' : String(p.quietHours) });
    const errors = form.errors as Errors;
    return (
        <Card area="setup" title="1. How it talks" note="It stands in the manual of the machine, under host interface or LIS">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/bench/machines/${p.id}/link/way`, { preserveScroll: true }); }}>
                <Chips label="Its language" options={Object.entries(talkWays) as [TalkWay, string][]} value={form.data.way} onPick={(k) => { form.setData('way', k); form.clearErrors(); }} error={errors.way} />
                {form.data.way === 'hl7' && <Chips label="Where does the number of the tube stand?" options={samplePlaces.map((s) => [s, s])} value={form.data.sample_at} onPick={(k) => form.setData('sample_at', k)} error={errors.sample_at} />}
                {form.data.way === 'file' && <fieldset><legend className="mb-1.5 font-semibold">Headings in the file, letter by letter</legend><div className="grid gap-3 sm:grid-cols-2">{(Object.entries(fileColumns)).map(([k, label]) => <Field key={k} label={label} unit={k === 'unit' || k === 'flag' ? 'if there is one' : undefined} htmlFor={`col-${k}`} error={errors[`columns.${k}`]}><input id={`col-${k}`} maxLength={60} autoComplete="off" value={form.data.columns[k] ?? ''} onChange={(e) => { form.setData('columns', { ...form.data.columns, [k]: e.target.value }); form.clearErrors(); }} /></Field>)}</div>{wrong(errors.columns)}</fieldset>}
                <div className="grid gap-3 sm:grid-cols-2"><Field label="Signs that need no second look" unit="with commas. Your laboratory decides" htmlFor="plain" error={errors.plain}><input id="plain" maxLength={60} autoComplete="off" value={form.data.plain} onChange={(e) => form.setData('plain', e.target.value)} /></Field>
                    <Field label="Tell us when nothing has come for" unit="hours. Empty: never" htmlFor="quiet" error={errors.quiet_hours}><input id="quiet" inputMode="numeric" maxLength={3} autoComplete="off" value={form.data.quiet_hours} onChange={(e) => form.setData('quiet_hours', e.target.value.replace(/\D/g, ''))} /></Field></div>
                <Button type="submit" className="justify-self-start max-sm:w-full" disabled={form.processing}>Save how it talks</Button>
            </form>
        </Card>
    );
}

/** Which of our values a code means. Two parts of one choice, so that nothing can be half chosen. */
const slot = (l: CodeLine) => (l.test ? `${l.test} ${l.part}` : l.part === 'none' ? 'none' : '');

function Codes({ p }: { p: LinkPage }) {
    const known: CodeLine[] = p.codes.map(({ code, test, part, unit }) => ({ code, test, part: test ? part : 'none', unit }));
    const form = useForm({ codes: [...known, ...p.seenCodes.map((c) => ({ code: c.code, unit: c.unit, test: '', part: '' }))] as CodeLine[], controls: [...p.controls, ...p.seenControls.map((c) => ({ ...c, level: '' }))] as ControlLine[], compared: false as boolean });
    const errors = form.errors as Errors;
    const [half, setHalf] = useState(false);
    const setCode = (i: number, more: Partial<CodeLine>) => { form.setData('codes', form.data.codes.map((l, k) => (k === i ? { ...l, ...more } : l))); form.clearErrors(); setHalf(false); };
    const setControl = (i: number, more: Partial<ControlLine>) => { form.setData('controls', form.data.controls.map((l, k) => (k === i ? { ...l, ...more } : l))); form.clearErrors(); setHalf(false); };
    const ours = (l: CodeLine) => p.tests.find((t) => t.id === l.test)?.parts.find((x) => x.key === l.part);
    const send = () => {
        if (form.data.codes.some((l) => slot(l) === '') || form.data.controls.some((l) => l.level === '')) { setHalf(true); return; }
        form.transform((d) => ({ ...d, codes: d.codes.map((l) => (l.test ? l : { ...l, part: '' })) }));
        form.post(`/centre/bench/machines/${p.id}/link/codes`, { preserveScroll: true });
    };
    const line = 'grid gap-2.5 rounded-2xl bg-k-tint p-3 sm:items-end';
    return (
        <Card area="setup" title="3. What its codes mean here" note="Codes that came in stand here already. A person chooses, we never guess">
            <form noValidate className="grid gap-5" onSubmit={(e) => { e.preventDefault(); send(); }}>
                <fieldset className="grid gap-3"><legend className="mb-1.5 font-semibold">Tests</legend>
                    {form.data.codes.length === 0 && <NothingYet>No code has come in yet. Measure one tube, or add the codes from the manual.</NothingYet>}
                    {form.data.codes.map((l, i) => <div key={i} className={`${line} sm:grid-cols-[1fr_2fr_1fr_auto]`}>
                        <Field label="Code of the machine" htmlFor={`c-c-${i}`}><input id={`c-c-${i}`} maxLength={60} autoComplete="off" value={l.code} onChange={(e) => setCode(i, { code: e.target.value })} /></Field>
                        <Field label="Means here" htmlFor={`c-t-${i}`}><select id={`c-t-${i}`} value={slot(l)} onChange={(e) => { const [test = '', part = ''] = e.target.value.split(' '); setCode(i, test === 'none' ? { test: '', part: 'none' } : { test, part }); }}><option value="">Choose</option>{p.tests.map((t) => <optgroup key={t.id} label={t.name}>{t.parts.map((x) => <option key={x.key} value={`${t.id} ${x.key}`}>{t.name}: {x.name}</option>)}</optgroup>)}<option value="none">Not used here</option></select></Field>
                        {l.test ? <Field label="Its unit" unit={ours(l)?.unit ? `ours: ${ours(l)!.unit}` : 'ours: none'} htmlFor={`c-u-${i}`}><input id={`c-u-${i}`} maxLength={30} autoComplete="off" value={l.unit} onChange={(e) => setCode(i, { unit: e.target.value })} /></Field> : <span />}
                        <Button quiet icon={Trash2} aria-label={`Leave out code ${l.code || i + 1}`} onClick={() => { form.setData('codes', form.data.codes.filter((_, k) => k !== i)); form.clearErrors(); }}>Out</Button>
                        <div className="sm:col-span-4">{wrong(errors[`codes.${i}`] ?? errors[`codes.${i}.code`] ?? errors[`codes.${i}.unit`])}</div></div>)}
                    <Button quiet icon={Plus} className={`${small} justify-self-start`} onClick={() => form.setData('codes', [...form.data.codes, { code: '', test: '', part: '', unit: '' }])}>One more code</Button></fieldset>
                <fieldset className="grid gap-3"><legend className="mb-1.5 font-semibold">Controls</legend>
                    {form.data.controls.map((l, i) => <div key={i} className={`${line} sm:grid-cols-2`}>
                        <Field label="Number of the control" htmlFor={`k-s-${i}`}><input id={`k-s-${i}`} maxLength={60} autoComplete="off" value={l.sample} onChange={(e) => setControl(i, { sample: e.target.value })} /></Field><Field label="Code" htmlFor={`k-c-${i}`}><input id={`k-c-${i}`} maxLength={60} autoComplete="off" value={l.code} onChange={(e) => setControl(i, { code: e.target.value })} /></Field>
                        <Field label="Which one" htmlFor={`k-l-${i}`}><select id={`k-l-${i}`} value={l.level} onChange={(e) => setControl(i, { level: e.target.value })}><option value="">Choose</option>{p.levels.map((x) => <option key={x.key} value={x.key}>{x.name}, {rangeWords(x)} {x.unit}</option>)}</select></Field><Field label="Its unit" htmlFor={`k-u-${i}`}><input id={`k-u-${i}`} maxLength={30} autoComplete="off" value={l.unit} onChange={(e) => setControl(i, { unit: e.target.value })} /></Field>
                        <Button quiet icon={Trash2} aria-label={`Leave out control ${l.sample || i + 1}`} onClick={() => { form.setData('controls', form.data.controls.filter((_, k) => k !== i)); form.clearErrors(); }}>Out</Button>
                        <div className="sm:col-span-2">{wrong(errors[`controls.${i}`] ?? errors[`controls.${i}.sample`] ?? errors[`controls.${i}.code`])}</div></div>)}
                    <Button quiet icon={Plus} className={`${small} justify-self-start`} onClick={() => form.setData('controls', [...form.data.controls, { sample: '', code: '', level: '', unit: '' }])}>One more control</Button></fieldset>
                <div><label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.compared} onChange={(e) => { form.setData('compared', e.target.checked); form.clearErrors('compared'); }} className="!size-6 !min-h-0 shrink-0" />I compared each line with the manual and the screen of the machine. The units are the same</label>{wrong(errors.compared)}</div>
                {half && wrong('Choose for each line what it means, or leave the line out.')}
                <Button type="submit" className="justify-self-start max-sm:w-full" disabled={form.processing}>Save the codes</Button>
            </form>
        </Card>
    );
}

function Key({ p, newKey }: { p: LinkPage; newKey: string | null }) {
    const [sure, setSure] = useState<'' | 'key' | 'stop'>('');
    const [copied, setCopied] = useState(false);
    const text = newKey ? settingsText(p, newKey) : '';
    const on = p.keyAt !== null && p.state !== 'stopped' && p.state !== 'off';
    const post = (what: string) => router.post(`/centre/bench/machines/${p.id}/link/${what}`, {}, { preserveScroll: true, onSuccess: () => setSure('') });
    return (
        <Card area="setup" title="2. The key" note="Each machine has its own. It can only put messages in, never read">
            {newKey && <section aria-label="The settings" className="mb-3 rounded-2xl bg-[#fff1cf] p-4"><p><b>You see this once.</b> Save it as settings.json beside the program. Change the number or the folder to the one of your machine.</p><pre data-testid="machine-settings" className="my-3 overflow-x-auto rounded-2xl bg-white p-3.5 text-base whitespace-pre-wrap break-all">{text}</pre><Button quiet icon={Copy} onClick={() => { void navigator.clipboard.writeText(text).then(() => setCopied(true)); }}>{copied ? 'Copied' : 'Copy the settings'}</Button></section>}
            {on && <p className="mb-3">Made {when(p.keyAt!)}.</p>}
            {p.way === '' ? <p>Save first how it talks.</p> : sure ? <div className="grid gap-3"><p>{sure === 'key' ? 'The old key stops at once. The program needs the new settings.' : 'Nothing comes in any more. What waits on the computer there stays there.'}</p><div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setSure('')}>Back</Button><Button onClick={() => post(sure)}>{sure === 'key' ? 'Make a new key now' : 'End it now'}</Button></div></div>
                : <div className="flex flex-wrap gap-2.5"><Button icon={KeyRound} quiet={on} onClick={() => (on ? setSure('key') : post('key'))}>{on ? 'New key' : 'Make the key'}</Button>{on && <Button quiet onClick={() => setSure('stop')}>End the key</Button>}</div>}
        </Card>
    );
}

export default function BenchLink({ page: p, newKey, ...frame }: CentreFrame & { page: LinkPage; newKey: string | null }) {
    const s = linkSays(p, when);
    return (
        <CentreShell at="bench" title="How it sends" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/bench/machines')}>Machines</Button></div>
            <section className="hero mb-4 rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{p.name}</h2><p className="mt-1 text-lg break-words">{s.words}.</p><div className="mt-3"><Pill area={s.area}>{s.pill}</Pill></div></section>
            <div className="grid items-start gap-4 lg:grid-cols-[1.6fr_1fr]">
                <div className="grid min-w-0 gap-4"><Way p={p} /><Key p={p} newKey={newKey} />{p.way !== '' && <Codes key={JSON.stringify([p.codes, p.controls, p.seenCodes, p.seenControls])} p={p} />}</div>
                <div className="grid min-w-0 gap-4">
                    <Card title="Before it counts" note="Your laboratory does it, with its own list"><ol className="grid list-decimal gap-1.5 pl-5"><li>Start the program on the computer beside the machine.</li><li>Measure tubes without patients.</li><li>Compare each value, unit and sign with the screen of the machine.</li><li>Write down who compared, and when.</li></ol></Card>
                    <Card title="Last messages" note="As they came. Nobody can change or delete them">{p.messages.length ? <ul className="grid gap-2">{p.messages.map((m) => <li key={m.id} className="border-b border-line pb-2 last:border-0"><details><summary className="min-h-11 cursor-pointer py-2 font-semibold">{when(m.at)}, {m.size} letters{m.cut && ', broke off'}</summary>{m.text === null ? <p>Only the laboratory can read it.</p> : <pre tabIndex={0} aria-label={`Message of ${when(m.at)}`} className="max-h-72 overflow-auto rounded-2xl bg-k-tint p-3 text-sm whitespace-pre-wrap break-all">{m.text}</pre>}</details></li>)}</ul> : <NothingYet>Nothing has come in yet.</NothingYet>}</Card></div>
            </div>
        </CentreShell>
    );
}
