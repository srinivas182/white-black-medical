import { exchangeRules, kindWords, type ExchangeKind } from '@bwm/domain/exchange';
import { say } from '@bwm/domain/words';

/** What may be read. What tells more than it seems is never ticked by itself, and is marked. */
export function Kinds({ label, offers, value, onChange }: { label: string; offers: ExchangeKind[]; value: ExchangeKind[]; onChange: (next: ExchangeKind[]) => void }) {
    return (
        <fieldset><legend className="mb-2 font-semibold">{label}</legend><div className="grid gap-2.5 sm:grid-cols-2">{offers.map((k) => { const on = value.includes(k); const careful = exchangeRules.kinds[k].own; return (
            <label key={k} className={`flex min-h-14 cursor-pointer items-start gap-3 rounded-2xl border-2 p-3 ${on ? 'border-k bg-k-tint' : careful ? 'border-warn bg-[#fffaf0]' : 'border-line'}`}><input type="checkbox" className="mt-0.5 !size-6 !min-h-0 shrink-0" checked={on} onChange={() => onChange(on ? value.filter((x) => x !== k) : [...value, k])} /><span className="min-w-0"><b>{say(kindWords[k].title)}</b><span className="block text-mute">{say(kindWords[k].words)}</span></span></label>
        ); })}</div></fieldset>
    );
}
