import { facts, type FirstVendor } from '@bwm/domain/local-money';
import { CircleCheck, CircleDashed } from 'lucide-react';
import type { ReactNode } from 'react';
import { day } from './money';

/** What is ready and what is missing before the first order in a country. For HQ and for the vendor itself. */
export function VendorPoints({ v, say }: { v: FirstVendor; /** Left out: only to read. */ say?: (key: string) => ReactNode }) {
    return (
        <ul className="grid gap-2.5">
            {v.facts.map((f) => <li key={f.key} className="flex items-start gap-2.5 border-b border-line pb-2.5">{f.ok ? <CircleCheck aria-hidden className="mt-0.5 shrink-0 text-good" /> : <CircleDashed aria-hidden className="mt-0.5 shrink-0 text-bad" />}<span><b>{facts[f.key].title}</b><span className="sr-only">{f.ok ? ', done' : ', missing'}</span>{!f.ok && <span className="block text-mute">{facts[f.key].todo}</span>}</span></li>)}
            {v.asks.map((a) => <li key={a.key} className="flex items-start gap-2.5 border-b border-line pb-2.5 last:border-0">{a.last ? <CircleCheck aria-hidden className="mt-0.5 shrink-0 text-good" /> : <CircleDashed aria-hidden className="mt-0.5 shrink-0 text-bad" />}<span className="min-w-0 flex-1 break-words"><b>{a.title}</b><span className="sr-only">{a.last ? ', answered' : ', missing'}</span><span className="block text-mute">{a.ask}</span>{a.last && <span className="block">{a.last.words} <span className="text-mute">({a.last.person}, {day(a.last.on)})</span></span>}{say?.(a.key)}</span></li>)}
        </ul>
    );
}
