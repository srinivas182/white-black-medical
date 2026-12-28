import { plain } from '@bwm/domain/place';
import { newKey } from '@bwm/domain/bill';
import { importLimits, type ImportHead, type ImportState } from '@bwm/domain/start';
import type { Area } from '@bwm/design';
import { router, useForm } from '@inertiajs/react';
import { FileUp, Lock, Search, Undo2 } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { wrong } from '@/kit/special';
import { Button, Card, Field, IconBox, Pill } from '@/kit/ui';

export const importStates: Record<ImportState, [Area, string]> = { columns: ['day', 'Choose the columns'], checking: ['centres', 'Is being checked'], look: ['day', 'Look at it'], saving: ['centres', 'Is being saved'], done: ['money', 'Saved'], undone: ['setup', 'Taken back'], thrown: ['setup', 'Thrown away'] };

export default function Imports({ imports, ...frame }: CentreFrame & { imports: ImportHead[] }) {
    const form = useForm<{ key: string; file: File | null; may: boolean }>({ key: newKey(), file: null, may: false });
    const open = imports.find((i) => ['columns', 'checking', 'look', 'saving'].includes(i.state));
    return (
        <CentreShell at="import" title="Bring in your patients" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{open ? 'One list is not finished' : 'Take your old list along'}</h2><p className="mt-1 text-lg">{open ? 'Go on where you stopped, or throw it away.' : 'You see every mistake and every double before anything is saved.'}</p></div>
                {open && <Button icon={Search} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/centre/import/${open.id}`)}>Go on</Button>}
            </section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]">
                {!open && <Card title="The list" note="One line for each patient. The first line has the names of the columns">
                    <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/centre/import', { forceFormData: true, onError: () => form.setData('key', newKey()) }); }}>
                        <Field label="File" unit={`CSV, up to ${plain(importLimits.rows)} patients`} htmlFor="file" error={form.errors.file}><input id="file" type="file" accept=".csv,.txt" onChange={(e) => { form.setData('file', e.target.files?.[0] ?? null); form.clearErrors(); }} /></Field>
                        <p className="rounded-2xl bg-k-tint p-3.5"><b>From Excel:</b> open the list, choose Save as, then CSV UTF-8. We know columns such as name, surname, birth date, ID number, phone and medical aid. No notes, no illnesses: leave such columns out.</p>
                        <div><label className="flex min-h-11 items-center gap-3"><input type="checkbox" className="size-6 shrink-0 accent-k" checked={form.data.may} onChange={(e) => { form.setData('may', e.target.checked); form.clearErrors(); }} /><span>These are patients of this centre, and we may bring their names here</span></label>{wrong(form.errors.may)}</div>
                        <Button type="submit" icon={FileUp} className="sm:justify-self-start" disabled={form.processing}>{form.processing ? 'Reading' : 'Read the list'}</Button>
                    </form>
                </Card>}
                <Card title="What happens">
                    <ul className="grid gap-4">{([[Search, 'day', 'You look first', 'Nothing is saved before you say so.'], [Lock, 'money', 'Nothing lies around', `The file is not kept. Its lines are locked, and gone when you finish, or after ${importLimits.hours} hours.`], [Undo2, 'control', 'You can take it back', `For ${importLimits.undoDays} days. Files that somebody has used by then stay.`]] as const).map(([icon, area, t, x]) => <li key={t} className="flex items-start gap-3"><IconBox icon={icon} area={area} size={36} /><span><b className="block font-head text-lg">{t}</b>{x}</span></li>)}</ul>
                </Card>
            </div>
            {imports.length > 0 && <Card title="Lists until now" className="mt-4"><List rows={imports} id={(i) => i.id} caption="Lists until now" empty="" columns={[
                { title: 'File', cell: (i) => <span><b className="font-head text-lg break-all">{i.file}</b><span className="block text-mute">{day(i.at.slice(0, 10))}, {i.at.slice(11)}, {i.by}</span></span> }, { title: 'Lines', cell: (i) => <span className="num">{i.rows}</span> }, { title: 'Saved', cell: (i) => <span className="num">{i.saved}</span> },
                { title: 'State', cell: (i) => <Pill area={importStates[i.state][0]}>{importStates[i.state][1]}</Pill> }, { title: '', right: true, cell: (i) => <Button quiet className="!min-h-11" aria-label={`Open the list ${i.file}`} onClick={() => router.visit(`/centre/import/${i.id}`)}>Open</Button> },
            ]} /></Card>}
        </CentreShell>
    );
}
