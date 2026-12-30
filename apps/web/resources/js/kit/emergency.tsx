import { sortColours } from '@bwm/design';
import { newKey } from '@bwm/domain/bill';
import { timeWords, unsorted, waitOrder, type Bay, type BoardRow, type EmergencyBoard, type SortLine, type WallRow } from '@bwm/domain/emergency-board';
import { spell } from '@bwm/domain/first-hour';
import { router, useForm } from '@inertiajs/react';
import { BedDouble, Check, FolderOpen, Palette, Printer, ShieldAlert, Stethoscope, UserRound } from 'lucide-react';
import { useState } from 'react';
import { small, taken, wrong } from './special';
import { Button, Field, Pill } from './ui';

/** Number, word and colour together. Nobody has to see the colour to know it. */
export function Colour({ place, name, colour, big }: { place: number; name: string; colour: SortLine['colour']; big?: boolean }) {
    const c = sortColours[colour];
    return <span style={{ background: c.back, color: c.text }} className={`inline-flex max-w-full items-center gap-2 rounded-xl px-3 font-head font-bold ${big ? 'min-h-12 text-2xl' : 'min-h-9 text-lg'}`}><span className="num" aria-hidden>{place + 1}</span><span className="min-w-0 break-words">{name}</span></span>;
}
export const NoColour = ({ old }: { old?: boolean }) => <span className="inline-flex min-h-9 items-center gap-2 rounded-xl border-2 border-dashed border-bad bg-white px-3 font-head text-lg font-bold text-bad">{old ? 'Old colour, look again' : 'No colour yet'}</span>;
export const ColourOf = ({ r, big }: { r: WallRow; big?: boolean }) => (r.colour && !r.colour.old ? <Colour {...r.colour} big={big} /> : <NoColour old={r.colour?.old} />);

function Sort({ b, r, onDone }: { b: EmergencyBoard; r: BoardRow; onDone: () => void }) {
    const form = useForm({ form: b.form?.id ?? '', line: '', words: '', key: newKey() });
    const lines = b.form?.lines ?? [];
    return (
        <form noValidate className="grid gap-3 rounded-2xl bg-[#f3f5fa] p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/emergency-board/${r.id}/sort`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <fieldset><legend className="mb-2 font-semibold">Which colour? You decide, by the rules of your hospital</legend><div className="grid gap-2">{lines.map((l, i) => (
                <button key={l.key} type="button" aria-pressed={form.data.line === l.key} aria-label={`Colour ${i + 1}, ${l.name}, for number ${r.number}`} onClick={() => { form.setData('line', l.key); form.clearErrors(); }} className={`flex min-h-14 flex-wrap items-center gap-x-3 gap-y-1 rounded-2xl border-2 bg-white p-2.5 text-left ${form.data.line === l.key ? 'border-ink' : 'border-line'}`}>
                    <Colour place={i} name={l.name} colour={l.colour} /><span className="min-w-40 flex-1 break-words">{l.help}</span>{form.data.line === l.key && <Check size={22} aria-hidden />}
                </button>))}</div></fieldset>
            {wrong(form.errors.line)}
            <Field label="What do you see?" unit="needed when somebody has to wait longer than before" htmlFor={`sort-${r.id}`} error={form.errors.words}><input id={`sort-${r.id}`} maxLength={200} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="min-h-14 flex-1" disabled={form.processing}>Give this colour</Button></div>
        </form>
    );
}

function Doctor({ r, me, onDone }: { r: BoardRow; me: string; onDone: () => void }) {
    const form = useForm({ name: me, key: newKey() });
    return (
        <form noValidate className="grid gap-3 rounded-2xl bg-[#f3f5fa] p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/emergency-board/${r.id}/doctor`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="Which doctor is with the patient now?" htmlFor={`doctor-${r.id}`} error={form.errors.name}><input id={`doctor-${r.id}`} maxLength={100} autoComplete="off" value={form.data.name} onChange={(e) => { form.setData('name', e.target.value); form.clearErrors(); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="min-h-14 flex-1" disabled={form.processing}>The doctor is there</Button></div>
        </form>
    );
}

function Move({ b, r, onDone }: { b: EmergencyBoard; r: BoardRow; onDone: () => void }) {
    const [busy, setBusy] = useState(false);
    const go = (bay: string | null) => router.post(`/centre/emergency-board/${r.id}/place`, { bay }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: (p) => { if (taken(p)) onDone(); } });
    const state = (x: Bay) => { const who = b.rows.find((o) => o.bay === x.id); return x.many ? 'for several people' : who ? `number ${who.number} is there` : x.dirty !== null ? 'not ready yet' : 'free'; };
    return (
        <div className="grid gap-3 rounded-2xl bg-[#f3f5fa] p-3.5"><b>Where to?</b>
            {b.bays.length === 0 ? <p>Your hospital has written no bays yet.</p> : <div className="grid gap-2 sm:grid-cols-2">{b.bays.filter((x) => x.id !== r.bay).map((x) => <button key={x.id} type="button" disabled={busy || (!x.many && b.rows.some((o) => o.bay === x.id))} onClick={() => go(x.id)} className="min-h-14 rounded-2xl border-2 border-line bg-white p-2.5 text-left disabled:bg-transparent disabled:text-mute"><b className="font-head text-lg break-words">{x.name}</b> <span className="block">{state(x)}</span></button>)}</div>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button>{r.bay && <Button quiet disabled={busy} onClick={() => go(null)}>Out of the bay</Button>}</div>
        </div>
    );
}

/** One patient on the board. The colour, the place and the time first. */
export function BoardCard({ b, r }: { b: EmergencyBoard; r: BoardRow }) {
    const [does, setDoes] = useState<'sort' | 'doctor' | 'place' | null>(null);
    const time = timeWords(r);
    const bay = b.bays.find((x) => x.id === r.bay);
    const back = () => setDoes(null);
    const about = `number ${r.number}, ${r.name}`;
    return (
        <li className={`grid min-w-0 content-start gap-3 rounded-2xl border-2 bg-white p-4 ${time?.bad || (b.form && unsorted(r) && !r.doctor) ? 'border-bad' : 'border-line'}`}>
            <div className="flex flex-wrap items-center justify-between gap-2">{b.form || r.colour ? <ColourOf r={r} /> : <span />}<b className="num text-2xl" aria-label={`Here since ${spell(r.minutes)}`}>{spell(r.minutes)}</b></div>
            <div><h3 className="text-xl break-words"><span className="num">{r.number}</span> {r.name}{r.age && `, about ${r.age}`}</h3><p className="break-words">{r.what}</p></div>
            <div className="flex flex-wrap items-center gap-2"><Pill area={bay ? 'centres' : 'day'} icon={BedDouble}>{bay?.name ?? 'No place yet'}</Pill>{r.mustNot && <Pill area="store" icon={ShieldAlert}>Must not get something</Pill>}{r.found && <Pill area="support" icon={UserRound}>Name known since {r.found.slice(11)}</Pill>}{r.late > 0 && <Pill area="store">{r.late === 1 ? 'One line is late' : `${r.late} lines are late`}</Pill>}</div>
            {time && <p className={time.bad ? 'font-semibold text-bad' : ''}>{time.words}{r.doctor && `, ${r.doctor.name}`}</p>}
            {r.colour && <p className="break-words text-mute">Colour by {r.colour.by}, {r.colour.at.slice(11)}{r.colour.words && `: ${r.colour.words}`}</p>}
            {does === 'sort' ? <Sort b={b} r={r} onDone={back} /> : does === 'doctor' ? <Doctor r={r} me={b.me} onDone={back} /> : does === 'place' ? <Move b={b} r={r} onDone={back} /> : (
                <div className="flex flex-wrap gap-2">
                    {b.form && <Button icon={Palette} quiet={!unsorted(r) && !time?.bad} className={`${small} max-sm:w-full`} aria-label={`${unsorted(r) ? 'Give a colour' : 'Look again'}: ${about}`} onClick={() => setDoes('sort')}>{unsorted(r) ? 'Give a colour' : 'Look again'}</Button>}
                    {!r.doctor && <Button quiet icon={Stethoscope} className={small} aria-label={`A doctor is there: ${about}`} onClick={() => setDoes('doctor')}>A doctor is there</Button>}
                    <Button quiet icon={BedDouble} className={small} aria-label={`Move: ${about}`} onClick={() => setDoes('place')}>Move</Button>
                    <Button quiet icon={Printer} className={small} aria-label={`Band: ${about}`} onClick={() => router.visit(`/centre/emergency-board/${r.id}/band`)}>Band</Button>
                    <Button quiet icon={FolderOpen} className={small} aria-label={`Open ${about}`} onClick={() => router.visit(`/centre/first-hour/${r.id}`)}>Open</Button>
                </div>
            )}
        </li>
    );
}

/** The house at one look: each bay with who is in it. */
export function Bays({ bays, rows, wall }: { bays: Bay[]; rows: (WallRow & { name?: string })[]; wall?: boolean }) {
    const [busy, setBusy] = useState('');
    const one = (r: WallRow & { name?: string }) => { const t = timeWords(r); return (
        <div key={r.id} className="grid gap-1.5"><ColourOf r={r} big={wall} /><p className={`font-head font-bold break-words ${wall ? 'text-3xl' : 'text-xl'}`}><span className="num">{r.number}</span>{r.name && ` ${r.name}`}</p><p className={`${wall ? 'text-xl' : ''} ${t?.bad ? 'font-semibold text-bad' : 'text-mute'}`}>{spell(r.minutes)}{t && `. ${t.words}`}</p>{r.mustNot && <p className="font-semibold">Must not get something</p>}</div>); };
    return (
        <ul className={`grid gap-3 ${wall ? 'sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4' : 'sm:grid-cols-2 xl:grid-cols-4'}`} aria-label="Bays">{bays.map((x) => { const in_ = waitOrder(rows.filter((r) => r.bay === x.id)); return (
            <li key={x.id} className={`grid min-w-0 content-start gap-2.5 rounded-2xl border-2 p-3.5 ${in_.some((r) => timeWords(r)?.bad) ? 'border-bad' : in_.length ? 'border-ink' : x.dirty !== null ? 'border-dashed border-warn bg-[#fffaf0]' : 'border-dashed border-line'}`}>
                <div className="flex items-center justify-between gap-2"><h3 className={`min-w-0 break-words ${wall ? 'text-2xl' : 'text-lg'}`}>{x.name}</h3>{x.many && <span className="text-mute">{in_.length} here</span>}</div>
                {in_.map(one)}
                {in_.length === 0 && (x.dirty !== null ? <><p className="font-semibold">Not ready, since {spell(x.dirty)}</p>{!wall && <Button quiet icon={Check} className={small} disabled={busy === x.id} aria-label={`Ready again: ${x.name}`} onClick={() => router.post(`/centre/emergency-board/bays/${x.id}/ready`, {}, { preserveScroll: true, onStart: () => setBusy(x.id), onFinish: () => setBusy('') })}>Ready again</Button>}</> : <p className={wall ? 'text-xl' : ''}>{x.many ? 'Nobody' : 'Free'}</p>)}
            </li>); })}</ul>
    );
}
