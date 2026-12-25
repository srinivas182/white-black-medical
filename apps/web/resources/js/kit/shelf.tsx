import type { Area } from '@bwm/design';
import { endWords, moveWords, signed, type MoveKind, type ShelfGive, type ShelfMove, type ShelfRow } from '@bwm/domain/shelf';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, ArrowRightLeft, Ban, Check, CircleAlert, HandHelping, Hash, PackagePlus, Printer, Signature, Syringe, Trash2, Undo2, type LucideIcon } from 'lucide-react';
import { day } from './money';
import { Button, Field, Pill } from './ui';

export const when = (at: string) => `${day(at.slice(0, 10))}, ${at.slice(11)}`;
export const Back = ({ to = '/centre/shelf', children = 'Shelf' }: { to?: string; children?: string }) => <div className="mb-4 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit(to)}>{children}</Button></div>;

/** Red: ended or pulled back. Yellow: within 60 days. */
export function EndPill({ days, pulled = false }: { days: number | null; pulled?: boolean }) {
    if (pulled) return <Pill area="store" icon={Ban}>Pulled back</Pill>;
    return <Pill area={days === null || days >= 60 ? 'money' : days < 0 ? 'store' : 'day'} icon={days !== null && days < 0 ? CircleAlert : undefined}>{endWords(days)}</Pill>;
}

const looks: Record<MoveKind, [Area, LucideIcon]> = { in: ['money', PackagePlus], given: ['centres', HandHelping], used: ['support', Syringe], waste: ['store', Trash2], count: ['day', Hash], back: ['control', Undo2], out: ['setup', ArrowRightLeft], here: ['setup', ArrowRightLeft] };
export function MoveLine({ m }: { m: ShelfMove }) {
    const [area, Icon] = looks[m.kind];
    return (
        <li className="flex items-start gap-3 border-b border-line py-3 last:border-0">
            <span data-area={area} className="vivid grid size-9 shrink-0 place-items-center rounded-2xl text-white"><Icon size={19} aria-hidden /></span>
            <div className="min-w-0 flex-1"><p className="break-words"><b>{moveWords[m.kind]}</b>{m.patient && `, ${m.patient}`}{m.words && `. ${m.words}`}</p><p className="text-mute break-words">{m.batch && `Batch ${m.batch}. `}{m.by}{m.second && ` and ${m.second}`}, {when(m.at)}</p></div>
            <p className="shrink-0 text-right"><b className="num text-lg">{signed(m.amount)}</b><span className="block text-mute">then {m.balance}</span></p>
        </li>
    );
}

export const RowWords = ({ r }: { r: ShelfRow }) => <span className="min-w-0"><b className="block break-words">{r.name}</b><span className="text-mute break-words">{r.batch ? `Batch ${r.batch}` : 'No batch'}, {r.place}, {r.count} {r.unit}{r.ends && `, ends ${day(r.ends)}`}</span></span>;

/** A line of the book that waits for a second name. */
export function SecondName({ m }: { m: ShelfMove }) {
    return (
        <li className="rounded-2xl border-[1.5px] border-line p-3.5">
            <p className="text-lg break-words"><b>{m.name}</b>, {signed(m.amount)} {m.unit}</p>
            <p className="text-mute break-words">{moveWords[m.kind]}{m.words && `, ${m.words}`}. {m.batch && `Batch ${m.batch}. `}{m.by}, {when(m.at)}. Now there must be {m.balance}.</p>
            <Button quiet icon={Signature} className="mt-2.5 max-sm:w-full" aria-label={`I have seen it too: ${m.name}, ${signed(m.amount)}, ${when(m.at)}`} onClick={() => router.post(`/centre/shelf/book/${m.id}/second`, {}, { preserveScroll: true })}>I have seen it too</Button>
        </li>
    );
}

/** The second look: everything that can be wrong, on one card. */
export function GiveCard({ g, licence }: { g: ShelfGive; licence: boolean }) {
    const form = useForm({ looked: false as boolean, alone: '' });
    const errors = form.errors;
    const row = (k: string, v: string, strong = false) => <div className="flex flex-wrap justify-between gap-x-4 border-b border-line py-2 last:border-0"><dt className="text-mute">{k}</dt><dd className={`min-w-0 break-words ${strong ? 'font-bold' : ''}`}>{v}</dd></div>;
    return (
        <li className="rounded-3xl border-[1.5px] border-line p-4">
            <h3 className="text-xl break-words">{g.amount} {g.unit} of {g.item}</h3>
            {g.allergies && <p data-area="store" className="mt-2 rounded-2xl bg-k-tint p-3 break-words"><b>Allergies:</b> {g.allergies}</p>}
            <dl className="mt-2">{row('For', `${g.patient}, born ${day(g.born)}`, true)}{g.wrote !== g.item && row('The doctor wrote', g.wrote, true)}{row('How', g.how)}{g.batches.map((b) => <div key={b.batch + b.place} className="contents">{row(`Batch ${b.batch}`, `${b.amount} from ${b.place}${b.ends ? `, ends ${day(b.ends)}` : ''}`)}</div>)}{row('Prepared by', `${g.by}, ${when(g.at)}`)}</dl>
            {g.state === 'done' ? <p className="mt-3 flex flex-wrap items-center gap-3"><Pill area="money" icon={Check}>Handed out</Pill><span className="text-mute">{g.checked?.by}, {g.checked && when(g.checked.at)}</span></p>
                : g.mustWait ? <p className="mt-3 rounded-2xl bg-k-tint p-3">Controlled medicine. Somebody else has to look at it and hand it out.</p>
                    : !licence ? <p className="mt-3 rounded-2xl bg-k-tint p-3">Only who has an own licence hands it out. Write yours under Safety, Registrations and licences.</p>
                        : (
                            <form noValidate className="mt-3 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/shelf/ready/${g.id}/out`, { preserveScroll: true }); }}>
                                <label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.looked} onChange={(e) => { form.setData('looked', e.target.checked); form.clearErrors('looked'); }} className="!size-6 !min-h-0 shrink-0" />I looked again: person, medicine, strength, number, batch, allergies</label>
                                {errors.looked && <p role="alert" className="font-semibold text-bad">{errors.looked}</p>}
                                {g.alone && <Field label="Why did nobody else look?" htmlFor={`alone-${g.id}`} error={errors.alone}><input id={`alone-${g.id}`} autoComplete="off" maxLength={200} value={form.data.alone} onChange={(e) => { form.setData('alone', e.target.value); form.clearErrors('alone'); }} placeholder="For example: I work alone today" /></Field>}
                                <Button type="submit" icon={HandHelping} area="money" className="min-h-14" disabled={form.processing}>Hand it out</Button>
                            </form>
                        )}
            <div className="mt-3 flex flex-wrap gap-2.5 max-sm:*:w-full"><Button quiet icon={Printer} aria-label={`Label for ${g.item}`} onClick={() => router.visit(`/centre/shelf/ready/${g.id}/label`)}>Label</Button>{g.state === 'ready' && <Button quiet icon={Ban} aria-label={`Stop ${g.item} for ${g.patient}`} onClick={() => router.post(`/centre/shelf/ready/${g.id}/stop`, {}, { preserveScroll: true })}>Stop it</Button>}</div>
        </li>
    );
}
