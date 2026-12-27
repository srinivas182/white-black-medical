import { newKey } from '@bwm/domain/bill';
import { bringers, parcels, parcelArea, tooEarly, type Bringer, type PharmacyNext, type PharmacyParcel } from '@bwm/domain/repeat';
import { shownCode, type FiledItem } from '@bwm/domain/script';
import { useForm } from '@inertiajs/react';
import { Bike, Check, HandHelping, PackageCheck, Printer, Snowflake, Undo2, UserPlus } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { when } from './lab';
import { day } from './money';
import { Chips, small, taken, todayHere, wrong } from './special';
import { Button, Card, Field, Pill } from './ui';

export interface Who { pharmacy?: string; pharmacist?: string; registration?: string; phone?: string }

export function Tick({ on, set, error, children }: { on: boolean; set: (v: boolean) => void; error?: string; children: ReactNode }) {
    return <div><label className="flex min-h-12 items-start gap-3 font-semibold"><input type="checkbox" checked={on} onChange={(e) => set(e.target.checked)} className="mt-0.5 !size-6 !min-h-0 shrink-0" /><span className="min-w-0">{children}</span></label>{wrong(error)}</div>;
}

/** A form with text fields and ticks that goes back to the same page. */
function useParcel<T extends Record<string, unknown>>(start: T, path: string, onDone?: () => void) {
    const form = useForm(start as Record<string, never>);
    const errors = form.errors as Record<string, string | undefined>;
    const data = form.data as unknown as T;
    const set = (k: keyof T & string, v: unknown) => { form.setData(k, v as never); form.clearErrors(); };
    const text = (k: keyof T & string, label: string, more: Record<string, unknown> = {}, unit?: string) => <Field label={label} unit={unit} htmlFor={`p-${path.slice(4)}-${k}`} error={errors[k]}><input id={`p-${path.slice(4)}-${k}`} maxLength={80} autoComplete="off" value={String(data[k])} onChange={(e) => set(k, e.target.value)} {...more} /></Field>;
    const send = (e: { preventDefault: () => void }) => { e.preventDefault(); form.post(path, { preserveScroll: 'errors', onSuccess: (p) => { if (taken(p)) { onDone?.(); window.scrollTo(0, 0); } } }); };
    return { form, data, errors, set, text, send };
}

function Ready({ items, next, who, onDone }: { items: FiledItem[]; next: PharmacyNext; who: Who; onDone: () => void }) {
    const most = items.map((i, n) => Math.max(0, Math.min(i.left - next.lines[n]!.held, i.quantity)));
    const early = next.lines.filter((l, n) => most[n]! > 0 && tooEarly(l.due, todayHere()));
    const { form, data, errors, set, text, send } = useParcel({ amounts: most.map((m, n) => (tooEarly(next.lines[n]!.due, todayHere()) ? '0' : String(m))), pharmacy: who.pharmacy ?? '', pharmacist: who.pharmacist ?? '', registration: who.registration ?? '', phone: who.phone ?? '', note: '', cold: false, real: false, key: newKey() }, '/rx/ready', onDone);
    return (
        <form noValidate className="mt-3 grid gap-4" onSubmit={send}>
            {items.map((i, n) => most[n]! > 0 && <Field key={n} label={`${i.name} ${i.strength}`} unit={`${i.unit}, at most ${most[n]}`} htmlFor={`many-${n}`} error={errors[`amounts.${n}`]}><input id={`many-${n}`} inputMode="numeric" autoComplete="off" maxLength={4} className="sm:!w-48" value={data.amounts[n]} onChange={(e) => set('amounts', data.amounts.map((a, k) => (k === n ? e.target.value.replace(/\D/g, '') : a)))} /></Field>)}
            {wrong(errors.amounts)}
            {early.length > 0 && <p className="rounded-2xl bg-[#fff1cf] p-3">The next one is due on {day(early[0]!.due!)}. Earlier only with a reason in the remark.</p>}
            <div className="grid gap-4 sm:grid-cols-2">{text('pharmacy', 'Pharmacy and town', { maxLength: 100, autoComplete: 'organization' })}{text('phone', 'Phone for the patient', { type: 'tel', maxLength: 30 })}{text('pharmacist', 'Your name', { autoComplete: 'name' })}{text('registration', 'Your number at the Pharmacy Council', { maxLength: 30 })}</div>
            {text('note', 'Remark', { maxLength: 200 }, 'for the doctor')}
            <Tick on={data.cold} set={(v) => set('cold', v)}><Snowflake size={18} aria-hidden className="mr-1.5 inline" />Some of it has to stay cold</Tick>
            <Tick on={data.real} set={(v) => set('real', v)} error={errors.real}>I have checked that this prescription is real</Tick>
            <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={PackageCheck} disabled={form.processing}>It is ready</Button><Button quiet onClick={onDone}>Back</Button></div>
        </form>
    );
}

function Hand({ p, who, onDone }: { p: PharmacyParcel; who: Who; onDone: () => void }) {
    const [without, setWithout] = useState(p.locked);
    const { form, data, errors, set, text, send } = useParcel({ named: false, code: '', no_code: '', by: who.pharmacist ?? '' }, '/rx/hand', onDone);
    return (
        <form noValidate className="mt-3 grid gap-4" onSubmit={send}>
            {p.receiver && <Chips label="Who takes it?" options={[['me', 'The patient'], ['other', p.receiver]]} value={data.named ? 'other' : 'me'} onPick={(k) => set('named', k === 'other')} />}
            {without ? text('no_code', 'Why without the code, and which ID did you see?', { maxLength: 200 }) : text('code', 'Six numbers of the patient', { inputMode: 'numeric', maxLength: 6, placeholder: '482913', className: 'font-head !text-2xl !font-bold tracking-wider sm:!w-52' })}
            {text('by', 'Your name', { autoComplete: 'name' })}{wrong(errors.named)}
            <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={Check} disabled={form.processing}>Hand it over</Button>{!p.locked && <Button quiet onClick={() => { setWithout(!without); set(without ? 'no_code' : 'code', ''); }}>{without ? 'There is a code' : 'The patient has no code'}</Button>}<Button quiet onClick={onDone}>Back</Button></div>
        </form>
    );
}

function Send({ p, onDone }: { p: PharmacyParcel; onDone: () => void }) {
    const { form, data, errors, set, text, send } = useParcel({ bringer: '', kind: '' as Bringer | '', leaflet: false, cold: false }, '/rx/send', onDone);
    return (
        <form noValidate className="mt-3 grid gap-4" onSubmit={send}>
            {text('bringer', 'Who brings it?', {}, 'the patient reads this name')}
            <Chips label="From where?" options={Object.entries(bringers) as [Bringer, string][]} value={data.kind} onPick={(k) => set('kind', k)} error={errors.kind} />
            <Tick on={data.leaflet} set={(v) => set('leaflet', v)} error={errors.leaflet}>In the parcel: how to take it in writing, the leaflet, and our phone number for questions</Tick>
            {p.cold && <Tick on={data.cold} set={(v) => set('cold', v)} error={errors.cold}>It is packed so that it stays cold until the door</Tick>}
            <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={Bike} disabled={form.processing}>It goes now</Button><Button quiet onClick={onDone}>Back</Button></div>
        </form>
    );
}

function Back({ p, who, onDone }: { p: PharmacyParcel; who: Who; onDone: () => void }) {
    const { form, text, send } = useParcel({ why: p.why, by: who.pharmacist ?? '' }, '/rx/back', onDone);
    return <form noValidate className="mt-3 grid gap-4" onSubmit={send}><p>Nothing of it counts as given. The patient can still get it, also from another pharmacy.</p>{text('why', 'Why?', { maxLength: 200 })}{text('by', 'Your name', { autoComplete: 'name' })}<div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={Undo2} disabled={form.processing}>We have it back</Button><Button quiet onClick={onDone}>Cancel</Button></div></form>;
}

function Other({ who, onDone }: { who: Who; onDone: () => void }) {
    const { form, data, errors, set, text, send } = useParcel({ name: '', written: false, by: who.pharmacist ?? '' }, '/rx/receiver', onDone);
    return <form noValidate className="mt-3 grid gap-4" onSubmit={send}><p>The patient can also write the name in the app.</p>{text('name', 'First name and surname')}<Tick on={data.written} set={(v) => set('written', v)} error={errors.written}>I have the yes of the patient in writing</Tick>{text('by', 'Your name', { autoComplete: 'name' })}<div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={UserPlus} disabled={form.processing}>Write it down</Button><Button quiet onClick={onDone}>Back</Button></div></form>;
}

/** Ready, on the way, handed over or back: one card for the pharmacy. */
export function ParcelCard({ items, next, who, alive }: { items: FiledItem[]; next: PharmacyNext; who: Who; alive: boolean }) {
    const [open, setOpen] = useState<'' | 'ready' | 'hand' | 'send' | 'back' | 'other'>('');
    const p = next.parcel;
    const close = () => setOpen('');
    if (!p) return !next.on || !alive || !items.some((i, n) => i.left > next.lines[n]!.held) ? null : (
        <Card area="centres" title="Not here now?" note="Make it ready to collect later, or to bring to the home">{open === 'ready' ? <Ready items={items} next={next} who={who} onDone={close} /> : <Button icon={PackageCheck} className="max-sm:w-full" onClick={() => setOpen('ready')}>Make it ready</Button>}</Card>
    );
    const button = (k: typeof open, icon: typeof Check, words: string, quiet = true) => <Button key={k} quiet={quiet} icon={icon} className={quiet ? small : 'min-h-14'} onClick={() => setOpen(k)}>{words}</Button>;
    return (
        <Card area={parcelArea(p)} title={parcels[p.state]} note={`Since ${when(p.since)}`} action={p.cold ? <Pill area="setup" icon={Snowflake}>Keep it cold</Pill> : undefined}>
            <ul className="grid gap-1 text-lg">{p.items.map((i) => <li key={i} className="break-words">{i}</li>)}</ul>
            <p className="mt-2">{p.bringer ? <><b className="break-words">{p.bringer.name}</b>, {bringers[p.bringer.kind].toLowerCase()}</> : 'It counts as given when it is handed over.'}{p.receiver && <span className="block break-words">{p.receiver} may take it too.</span>}</p>
            {p.state === 'sent' && <div className="mt-4 rounded-2xl border-[1.5px] border-line p-4 text-center" id="drop-label"><p className="font-semibold">For the outside. No name, no medicine</p><span role="img" aria-label="Code for whoever brings it" className="mx-auto my-2 block size-44 [&_svg]:size-full" dangerouslySetInnerHTML={{ __html: p.picture }} /><p className="font-head text-2xl font-bold">{shownCode(p.carry)}</p><p className="mt-1">Give it only to the person who has the six numbers. Nobody there? Bring it back.</p><Button quiet icon={Printer} className={`mt-3 print:hidden ${small}`} onClick={() => window.print()}>Print the label</Button></div>}
            {p.state === 'miss' && <p className="mt-3 rounded-2xl bg-[#fde7ea] p-3 font-semibold">{p.why}</p>}
            {p.locked && p.state === 'ready' && <p className="mt-3 rounded-2xl bg-[#fff1cf] p-3">Too many wrong codes. Look at the ID, and write why.</p>}
            {open === 'hand' ? <Hand p={p} who={who} onDone={close} /> : open === 'send' ? <Send p={p} onDone={close} /> : open === 'back' ? <Back p={p} who={who} onDone={close} /> : open === 'other' ? <Other who={who} onDone={close} /> : (
                <div className="mt-4 flex flex-wrap gap-2.5 max-sm:*:w-full">{p.state === 'ready' && alive && [button('hand', HandHelping, 'Hand it over', false), button('send', Bike, 'Somebody brings it')]}{p.state !== 'miss' && button('other', UserPlus, 'Somebody else takes it')}{button('back', Undo2, p.state === 'ready' ? 'Nobody collects it' : 'We have it back', p.state !== 'miss')}</div>
            )}
        </Card>
    );
}
