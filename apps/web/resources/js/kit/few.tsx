import { useForm } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { taken } from './special';
import { Button, Field } from './ui';

/** A few boxes and one button. Most forms of HQ are this simple. */
export function Few({ more, path, boxes, button, onDone, words }: { /** Sent along without a box. */ more?: Record<string, string>; path: string; boxes: { key: string; label: string; unit?: string; date?: { min?: string; max?: string }; first?: string; most?: number }[]; button: string; onDone: () => void; words?: string }) {
    const form = useForm<Record<string, string>>(Object.fromEntries(boxes.map((b) => [b.key, b.first ?? ''])));
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); if (more) form.transform((d) => ({ ...d, ...more })); form.post(path, { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            {words && <p>{words}</p>}
            {boxes.map((b) => <Field key={b.key} label={b.label} unit={b.unit} htmlFor={`few-${b.key}`} error={form.errors[b.key]}><input id={`few-${b.key}`} type={b.date ? 'date' : 'text'} {...b.date} className={b.date ? 'sm:!w-56' : undefined} maxLength={b.date ? undefined : (b.most ?? 120)} autoComplete="off" value={form.data[b.key]} onChange={(e) => { form.setData(b.key, e.target.value); form.clearErrors(b.key); }} /></Field>)}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>{button}</Button></div>
        </form>
    );
}
