import type { SortColour } from '@bwm/design';
import { colourWords, sortKeys, type BoardSetup as Page, type SignedForm } from '@bwm/domain/emergency-board';
import { router, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowLeft, ArrowUp, Pencil, Plus, Signature, X } from 'lucide-react';
import { useState } from 'react';
import { Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { Colour } from '@/kit/emergency';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken, wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

interface Line { colour: SortColour | ''; name: string; help: string; minutes: string; again: string }
const empty = (): Line => ({ colour: '', name: '', help: '', minutes: '', again: '' });

function Write({ p, old, onDone }: { p: Page; old?: SignedForm; onDone: () => void }) {
    const form = useForm<{ lines: Line[] }>({ lines: old?.lines.map((l) => ({ colour: l.colour, name: l.name, help: l.help, minutes: l.minutes === null ? '' : String(l.minutes), again: l.again === null ? '' : String(l.again) })) ?? [empty(), empty()] });
    const lines = form.data.lines;
    const errors = form.errors as Record<string, string | undefined>;
    const put = (all: Line[]) => { form.setData('lines', all); form.clearErrors(); };
    const change = (i: number, more: Partial<Line>) => put(lines.map((l, j) => (j === i ? { ...l, ...more } : l)));
    const swap = (i: number, j: number) => { const all = [...lines]; [all[i], all[j]] = [all[j]!, all[i]!]; put(all); };
    return (
        <Card area="setup" title="Write the colours" note="Nothing comes from us" className="mb-4"><form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.transform((x) => ({ lines: x.lines.map((l) => ({ ...l, minutes: l.minutes === '' ? null : l.minutes, again: l.again === '' ? null : l.again })) }) as never); form.post('/centre/emergency-board/setup', { onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>The first one is the most urgent.</b> Use the sorting system of your hospital, and only if you have the right to use it. Leave the minutes empty if nothing has to be late.</p>
            {lines.map((l, i) => <fieldset key={i} className="grid gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><legend className="px-1 font-semibold">Place {i + 1}{i === 0 && ', the most urgent'}</legend>
                <Chips label="Colour" about={`Place ${i + 1}`} options={sortKeys.map((k) => [k, colourWords[k]])} value={l.colour} onPick={(v) => change(i, { colour: v })} error={errors[`lines.${i}.colour`]} />
                <Field label="Name" unit="as your hospital says it" htmlFor={`name-${i}`} error={errors[`lines.${i}.name`]}><input id={`name-${i}`} maxLength={30} autoComplete="off" value={l.name} onChange={(e) => change(i, { name: e.target.value })} /></Field>
                <Field label="What it means" unit="can stay empty" htmlFor={`help-${i}`} error={errors[`lines.${i}.help`]}><input id={`help-${i}`} maxLength={200} autoComplete="off" value={l.help} onChange={(e) => change(i, { help: e.target.value })} /></Field>
                <div className="grid gap-3 sm:grid-cols-2"><Field label="A doctor at the latest, minutes" unit="0 is at once" htmlFor={`minutes-${i}`} error={errors[`lines.${i}.minutes`]}><input id={`minutes-${i}`} inputMode="numeric" maxLength={4} autoComplete="off" className="num" value={l.minutes} onChange={(e) => change(i, { minutes: e.target.value })} /></Field>
                    <Field label="Look again each, minutes" unit="until a doctor is there" htmlFor={`again-${i}`} error={errors[`lines.${i}.again`]}><input id={`again-${i}`} inputMode="numeric" maxLength={4} autoComplete="off" className="num" value={l.again} onChange={(e) => change(i, { again: e.target.value })} /></Field></div>
                <div className="flex flex-wrap gap-2">{i > 0 && <Button quiet icon={ArrowUp} className={small} aria-label={`Up: place ${i + 1}`} onClick={() => swap(i, i - 1)}>Up</Button>}{i < lines.length - 1 && <Button quiet icon={ArrowDown} className={small} aria-label={`Down: place ${i + 1}`} onClick={() => swap(i, i + 1)}>Down</Button>}{lines.length > 2 && <Button quiet icon={X} className={small} aria-label={`Take away: place ${i + 1}`} onClick={() => put(lines.filter((_, j) => j !== i))}>Take away</Button>}</div>
            </fieldset>)}
            {wrong(errors.lines)}
            {lines.length < p.most.colours && <Button quiet icon={Plus} className="justify-self-start" onClick={() => put([...lines, empty()])}>One more colour</Button>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save for the signature</Button></div>
        </form></Card>
    );
}

function One({ p, f, onNew }: { p: Page; f: SignedForm; onNew: () => void }) {
    const form = useForm({ read: false as boolean });
    return (
        <li className="grid content-start gap-3 rounded-3xl border-[1.5px] border-line bg-white p-4"><div className="flex flex-wrap items-center justify-between gap-2"><h3 className="text-xl">{f.signed ? 'Count now' : 'New, not signed'}</h3><Pill area={f.signed ? 'money' : 'day'} icon={f.signed ? Signature : undefined}>{f.signed ? 'Signed' : 'Waits for a doctor'}</Pill></div>
            <ol className="grid gap-2">{f.lines.map((l, i) => <li key={l.key} className="border-b border-line pb-2 break-words last:border-0"><Colour place={i} name={l.name} colour={l.colour} /><span className="mt-1 block">{l.help}</span><span className="block text-mute">{l.minutes === null ? 'No time for the doctor' : l.minutes === 0 ? 'A doctor at once' : `A doctor in ${l.minutes} min at the latest`}. {l.again === null ? 'No time to look again' : `Look again each ${l.again} min`}</span></li>)}</ol>
            <p className="text-mute">Written by {f.by}, {day(f.at.slice(0, 10))}. {f.signed ? `Signed by ${f.signed.by}, ${day(f.signed.at.slice(0, 10))}.` : 'Nobody uses it yet.'}</p>
            {!f.signed && p.can.sign && (f.byId === p.me ? <p className="rounded-2xl bg-[#e8ecff] p-3.5">You wrote it. Another doctor has to read and sign it.</p> : <form noValidate className="grid gap-2.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/emergency-board/setup/${f.id}/sign`, { preserveScroll: true }); }}><Tick on={form.data.read} onFlip={() => { form.setData('read', !form.data.read); form.clearErrors(); }}>I have read every colour, the order and every time, and I agree</Tick>{wrong(form.errors.read)}<Button type="submit" icon={Signature} disabled={form.processing}>Sign it</Button></form>)}
            {p.can.write && <div className="flex flex-wrap gap-2.5">{f.signed && <Button quiet icon={Pencil} className={small} onClick={onNew}>New version</Button>}<Button quiet icon={X} className={small} aria-label={`Take away the ${f.signed ? 'signed' : 'new'} colours`} onClick={() => router.post(`/centre/emergency-board/setup/${f.id}/off`, {}, { preserveScroll: true })}>Take away</Button></div>}
        </li>
    );
}

function AddBay() {
    const form = useForm<{ name: string; many: boolean }>({ name: '', many: false });
    return (
        <form noValidate className="mb-4 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post('/centre/emergency-board/bays', { preserveScroll: true, onSuccess: (x) => { if (taken(x)) form.reset(); } }); }}>
            <Field label="Name of the place" unit="for example Bay 1" htmlFor="bay-name" error={form.errors.name}><input id="bay-name" maxLength={30} autoComplete="off" value={form.data.name} onChange={(e) => { form.setData('name', e.target.value); form.clearErrors(); }} /></Field>
            <Chips label="For how many?" options={[['one', 'One patient'], ['many', 'Several people']]} value={form.data.many ? 'many' : 'one'} onPick={(v) => form.setData('many', v === 'many')} />
            <Button type="submit" icon={Plus} disabled={form.processing}>Add the place</Button>
        </form>
    );
}

/** What the colours mean in this hospital, and which places there are. */
export default function BoardSetup({ page: p, ...frame }: CentreFrame & { page: Page }) {
    const [writes, setWrites] = useState<{ old?: SignedForm } | null>(null);
    const signed = p.forms.find((f) => f.signed);
    const begin = (old?: SignedForm) => { setWrites({ old }); window.scrollTo(0, 0); };
    return (
        <CentreShell at="firstHour" title="Colours and bays" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/emergency-board')}>Board</Button></div>
            {writes ? <Write p={p} old={writes.old} onDone={() => setWrites(null)} /> : <section className="hero mb-4 flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{signed ? 'Your colours are signed' : 'No colours are signed yet'}</h2><p className="mt-1 text-lg">One person writes, a doctor reads and signs. A change is a new version.</p></div>{p.can.write && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => begin(signed ?? p.forms[0])}>{signed ? 'Write a new version' : 'Write the colours'}</Button>}</section>}
            <div className="grid items-start gap-4 lg:grid-cols-2">
                <Card area="support" title="Colours">{p.forms.length === 0 ? <p>Nothing yet. Until then the board goes by time.</p> : <ul className="grid gap-4">{p.forms.map((f) => <One key={f.id} p={p} f={f} onNew={() => begin(f)} />)}</ul>}</Card>
                <Card area="centres" title="Places" note={`${p.bays.length} of at most ${p.most.bays}`}>{p.can.write && <AddBay />}{p.bays.length === 0 ? <p>No place yet.</p> : <ul className="grid gap-2">{p.bays.map((x) => <li key={x.id} className="flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] border-line p-3"><b className="min-w-32 flex-1 font-head text-lg break-words">{x.name}<span className="block font-body text-base font-normal text-mute">{x.many ? 'For several people' : 'For one patient'}</span></b>{p.can.write && <Button quiet icon={X} className={small} aria-label={`Take away ${x.name}`} onClick={() => router.post(`/centre/emergency-board/bays/${x.id}/off`, {}, { preserveScroll: true })}>Take away</Button>}</li>)}</ul>}</Card>
            </div>
        </CentreShell>
    );
}
