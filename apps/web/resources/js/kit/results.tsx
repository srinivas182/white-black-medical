import { land } from '@bwm/domain/place';
import { flagWords, isOdd, letterSays, rangeWords, type Phrase, type Sign, type Value, type WorkRow } from '@bwm/domain/lab-results';
import { router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, CircleAlert, PenLine } from 'lucide-react';
import { when } from './lab';
import { small } from './special';
import { Button, Field, Pill } from './ui';

/** Results that are out: for the doctor who asked, and in the file of a patient. */
export const Letters = ({ rows, name = true }: { rows: WorkRow[]; name?: boolean }) => (
    <ul className="grid gap-2.5 lg:grid-cols-2">{rows.map((r) => { const s = letterSays(r); return (
        <li key={r.id} className={`flex flex-wrap items-center justify-between gap-3 rounded-2xl border-[1.5px] p-3.5 ${r.call === 'open' ? 'border-bad bg-[#fff5f6]' : 'border-line'}`}>
            <div className="min-w-0"><b className="font-head text-lg break-words">{name ? r.patient : r.test}</b> <Pill area={s.area} icon={s.area === 'support' ? CircleAlert : undefined}>{s.words}</Pill><p className="text-mute break-words">{name && `${r.test}, `}{r.out && when(r.out)}{name && `, asked by ${r.orderedBy}`}{!name && (r.shown === 'yes' ? '. The patient sees it' : r.seen ? '. Read' : '. Nobody has read it yet')}</p></div>
            <Button quiet={r.call !== 'open'} className={small} aria-label={`Read ${r.test} of ${r.patient}`} onClick={() => router.visit(`/centre/tests/results/${r.id}`)}>Read</Button>
        </li>); })}</ul>
);

/** Value, range and sign beside each other. A table on a computer, blocks on a phone. */
export function Values({ values, before }: { values: Value[]; before?: { at: string; values: Value[] } | null }) {
    const old = (key: string) => before?.values.find((v) => v.key === key);
    return (
        <ul className="grid gap-2">{values.map((v) => { const was = old(v.key); return (
            <li key={v.key} className={`grid gap-1 rounded-2xl border-[1.5px] p-3.5 sm:grid-cols-[1.4fr_1fr_1fr] sm:items-center ${v.flag === 'call' ? 'border-bad bg-[#fff5f6]' : isOdd(v.flag) ? 'border-warn bg-[#fffaf0]' : 'border-line'}`}>
                <b className="break-words">{v.name}</b>
                <span className="font-head text-xl font-bold break-words">{v.value} <span className="text-base font-normal">{v.unit}</span></span>
                <span className="text-mute">{rangeWords(v) && <>Range {rangeWords(v)}</>}{v.flag !== '' && <span className="flex items-center gap-1 font-semibold text-ink">{v.flag === 'low' ? <ArrowDown size={18} aria-hidden /> : v.flag === 'high' ? <ArrowUp size={18} aria-hidden /> : <CircleAlert size={18} aria-hidden />}{flagWords[v.flag]}</span>}{was && <span className="block">Before: {was.value} {was.unit}</span>}</span>
            </li>); })}</ul>
    );
}

/** Who signed, with the words of that person. Older versions keep theirs, and those are not shown here. */
export function Signed({ signs }: { signs: Sign[] }) {
    const now = signs.filter((s) => s.counts);
    if (now.length === 0) return null;
    return (
        <ul className="mt-3 grid gap-2.5" aria-label="Signatures">{now.map((s) => (
            <li key={s.id} className="flex items-start gap-3 rounded-2xl bg-[#e2f5ec] p-3.5"><PenLine aria-hidden className="mt-1 shrink-0" /><div className="min-w-0">
                {s.words && <p className="text-lg break-words">{s.words}</p>}
                <p className="font-semibold break-words">{s.kind === 'sign' ? 'Signed by' : 'Added by'} {s.name}{s.pathologist && ', pathologist'}</p>
                <p className="text-mute">{when(s.at)}. {s.paper ? `${land().offices.council.name} ${s.paper}` : 'No valid registration is written down here'}</p>
            </div></li>))}</ul>
    );
}

/** Words for the doctor, and the own sentences of the laboratory to put in with one tap. */
export function Comment({ id, value, set, phrases, error }: { id: string; value: string; set: (v: string) => void; phrases: Phrase[]; error?: string }) {
    return (
        <div className="grid gap-2.5">
            <Field label="Your words for the doctor" unit="if it helps" htmlFor={id} error={error}><textarea id={id} rows={3} maxLength={500} value={value} onChange={(e) => set(e.target.value)} /></Field>
            {phrases.length > 0 && <div role="group" aria-label="Ready sentences" className="flex flex-wrap gap-2">{phrases.map((x) => <Button key={x.id} quiet className={small} onClick={() => set([value.trim(), x.words].filter(Boolean).join(' ').slice(0, 500))}>{x.title}</Button>)}</div>}
        </div>
    );
}
