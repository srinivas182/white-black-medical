import { goesToTitle, lookTitle, stateTitle, type WayBack } from '@bwm/domain/machines';
import { useForm } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { Code } from './delivery';
import { LatePhoto, Pairs } from './machines';
import { day } from './money';
import { Button, Field } from './ui';

/** The way of goods back: who fetches them, in which state they left, and what was found. */
export function WayCard({ w, photo }: { w: WayBack; photo: string }) {
    if (!w.day && !w.taken && !w.looked && !w.note) return null;
    return (
        <div className="mt-3 grid gap-3">
            {w.code && <Code code={w.code} words={`Your code for ${w.who ?? 'the vendor'}, ${w.day ? day(w.day) : ''}`} when="when they take the goods with them" />}
            <Pairs rows={[['Fetched', w.day && !w.code ? `${day(w.day)}${w.who ? `, ${w.who}` : ''}` : null], ['The vendor has it since', w.taken], ['State when it left', w.state && `${stateTitle(w.state)}${w.stateWords ? `. ${w.stateWords}` : ''}`], ['The vendor looked at it', w.looked && `${lookTitle(w.looked)}, ${w.lookedAt}${w.lookedWords ? `. ${w.lookedWords}` : ''}`], ['It goes', w.goesTo && goesToTitle(w.goesTo)], ['Credit note', w.note]]} />
            {w.photo && photo && <LatePhoto src={photo} alt="The goods when they left the centre" button="Photo when it left" />}
        </div>
    );
}

/** The money or the new goods are out. Goods that come back need a credit note for the VAT. */
export function Settle({ path, money: isMoney, words, onBack }: { path: string; money: boolean; words: string; onBack: () => void }) {
    const form = useForm({ note: '' });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post(path, { preserveScroll: true, onSuccess: onBack }); }}>
            {isMoney && <Field label="Number of your credit note" unit="if you have it now" htmlFor="note" error={form.errors.note}><input id="note" autoComplete="off" maxLength={40} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} /></Field>}
            <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={Check} disabled={form.processing}>{words}</Button><Button quiet onClick={onBack}>Back</Button></div>
        </form>
    );
}
