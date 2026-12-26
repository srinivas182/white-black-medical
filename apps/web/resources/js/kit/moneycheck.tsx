import type { CheckState, ExactDays, MoneyPart } from '@bwm/domain/finance';
import { Check, CircleAlert, Eye, Minus, X } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { day, money } from './money';
import { Button } from './ui';

const looks: Record<CheckState, { icon: typeof Check; box: string; word: string }> = {
    ok: { icon: Check, box: 'bg-good text-white', word: 'Fits' }, look: { icon: Eye, box: 'bg-warn text-ink', word: 'Look' }, wrong: { icon: CircleAlert, box: 'bg-bad text-white', word: 'Open' },
};
/** Colour, sign and word together: nobody has to know what red means. */
export function StateBox({ state }: { state: CheckState }) {
    const { icon: Icon, box } = looks[state];
    return <span className={`grid size-11 shrink-0 place-items-center rounded-2xl ${box}`}><Icon size={22} aria-hidden /></span>;
}
export const stateWord = (p: Pick<MoneyPart, 'state' | 'open'>) => (p.state === 'ok' ? looks.ok.word : `${p.open} open`);

/** The first three, so a long list does not hide what comes after it. */
export function Few<T>({ rows, label, children }: { rows: T[]; label: string; children: (row: T) => ReactNode }) {
    const [all, setAll] = useState(false);
    const rest = rows.length - 3;
    return <><ul className="grid gap-2.5" aria-label={label}>{(all ? rows : rows.slice(0, 3)).map(children)}</ul>{!all && rest > 0 && <Button quiet className="mt-2.5 w-full" aria-label={`Show ${rest} more: ${label}`} onClick={() => setAll(true)}>Show {rest} more</Button>}</>;
}

/** The last days with cash, and how many were right one after the other. */
export function ExactRow({ exact: e }: { exact: ExactDays }) {
    if (e.days.length === 0) return <p>No drawer was counted yet.</p>;
    const missing = Array.from({ length: Math.max(0, e.goal - e.days.length) }, (_, i) => i);
    return (
        <>
            <p className="font-head text-2xl font-bold">{e.inRow >= e.goal ? `${e.inRow} days in a row are exact` : `${e.inRow} of ${e.goal} days in a row`}</p>
            <ol className="mt-3 grid grid-cols-5 gap-2 sm:grid-cols-10 lg:grid-cols-5" aria-label="The last days with cash">
                {e.days.map((d) => <li key={d.day} className={`grid justify-items-center gap-1 rounded-xl px-1 py-2 text-center ${d.right ? 'bg-[#e2f5ec]' : 'bg-[#ffe3e0]'}`}>{d.right ? <Check size={22} aria-hidden /> : <X size={22} aria-hidden />}<span className="text-sm leading-tight">{day(d.day).replace(/ \d{4}$/, '')}<span className="sr-only">: {d.right ? 'exact' : d.difference === 0 ? 'not finished' : `${money(Math.abs(d.difference))} ${d.difference < 0 ? 'too little' : 'too much'}`}</span></span></li>)}
                {missing.map((i) => <li key={i} aria-hidden className="grid place-items-center rounded-xl border-[1.5px] border-dashed border-line py-2 text-mute"><Minus size={18} /></li>)}
            </ol>
        </>
    );
}
