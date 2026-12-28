import type { SayRow } from '@bwm/domain/lab-machines';
import { CircleAlert } from 'lucide-react';

/** What the machine wrote, letter by letter. The sign stands in words beside the value, never only as a colour. */
export function SayValues({ r }: { r: SayRow }) {
    return (
        <ul className="grid gap-1.5">{r.rows.map((v, i) => { const typed = r.typed[v.key]; return (
            <li key={i} className="flex flex-wrap items-baseline justify-between gap-x-4 border-b border-line py-1.5 last:border-0">
                <span className="min-w-0 break-words">{v.name || <>Code <b>{v.code || 'left out'}</b></>}</span>
                <span className="text-right"><b className="num font-head text-xl break-all">{v.value || 'empty'}</b> {v.unit}{v.flag && <span className={`ml-2 ${v.why === 'flag' ? 'rounded-lg bg-[#fff1cf] px-2 py-0.5 font-semibold' : 'text-mute'}`}>sign {v.flag}</span>}{typed !== undefined && <span className="block text-mute">typed: {typed}</span>}{v.words && <span className="block text-mute break-words">{v.words}</span>}</span>
            </li>); })}</ul>
    );
}
export function Reasons({ r }: { r: SayRow }) {
    return r.reasons.length === 0 ? null : (
        <ul className="grid gap-2">{r.reasons.map((x) => <li key={x.key} className={`flex items-start gap-2.5 rounded-2xl p-3 ${x.hard ? 'bg-[#fff0f2]' : 'bg-[#fff1cf]'}`}><CircleAlert aria-hidden className="mt-0.5 shrink-0" size={21} /><span className="min-w-0 break-words"><b>{x.words}.</b> {x.next}</span></li>)}</ul>
    );
}
