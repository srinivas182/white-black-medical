import { flagWords, isOdd, letterSays, rangeWords, type Value, type WorkRow } from '@bwm/domain/lab-results';
import { router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, CircleAlert } from 'lucide-react';
import { when } from './lab';
import { small } from './special';
import { Button, Pill } from './ui';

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
