import { router, useForm } from '@inertiajs/react';
import { Bot, Building, Check, Flag, HeartPulse, Smartphone } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { ConnectionCards, type ConnectionKind } from '@/kit/ConnectionCards';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { Button, Card, Field, IconBox, Pill } from '@/kit/ui';

interface Item { key: string; title: string; note: string; auto: boolean; done: boolean; by: string | null }

function Mark({ item, onDone }: { item: Item; onDone: () => void }) {
    const form = useForm({ done: !item.done, note: '' });
    const save = (e: FormEvent) => { e.preventDefault(); form.post(`/hq/settings/launch/${item.key}`, { preserveScroll: true, onSuccess: onDone }); };
    return (
        <form onSubmit={save} noValidate className="mt-3 grid gap-3">
            {!item.done && <Field label="Who confirmed it, and when?" htmlFor={`note-${item.key}`} error={form.errors.note}><input id={`note-${item.key}`} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} placeholder="Name, date, where the paper is" /></Field>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="flex-1 sm:flex-none" disabled={form.processing}>{item.done ? 'Yes, open it again' : 'Tick it'}</Button></div>
        </form>
    );
}

export default function Settings({ connections, launch, ...frame }: HqFrame & { connections: ConnectionKind[]; launch: Item[] }) {
    const [open, setOpen] = useState<string | null>(null);
    const done = launch.filter((i) => i.done).length;
    return (
        <HqShell at="settings" title="Settings" frame={frame}>
            <section className="hero flex items-center gap-4 rounded-3xl p-5 lg:p-7">
                <IconBox icon={Flag} />
                <div className="flex-1"><h2 className="text-3xl">{done} of {launch.length} steps before going live</h2><div className="mt-3 h-3 overflow-hidden rounded-full bg-white" aria-hidden><svg width="100%" height="12"><rect width={`${(done / launch.length) * 100}%`} height="12" rx="6" className="fill-k" /></svg></div></div>
            </section>
            <h2 className="mt-6 mb-3 text-2xl">Connections of HQ</h2>
            <ConnectionCards connections={connections} base="/hq/settings" canShare />
            <Card title="Our company" note="Name, address, VAT number and bank details on the invoices to centres" className="mt-4"><Button quiet icon={Building} className="max-sm:w-full" onClick={() => router.visit('/hq/invoices#company')}>Open company details</Button></Card>
            <Card title="Phone apps" note="Versions, store links, notifications, and how people reach us" className="mt-4"><Button quiet icon={Smartphone} className="max-sm:w-full" onClick={() => router.visit('/hq/apps')}>Open phone apps</Button></Card>
            <Card title="Warning levels" note="Signs on vitals work only after a doctor approved the numbers" className="mt-4"><Button quiet icon={HeartPulse} className="max-sm:w-full" onClick={() => router.visit('/hq/settings/levels')}>Open the levels</Button></Card>
            <Card title="Before going live" note="No real patients until all of this is done" className="mt-4">
                <ul className="grid items-start gap-2.5 lg:grid-cols-2">
                    {launch.map((i) => (
                        <li key={i.key} className="rounded-2xl border-[1.5px] border-line p-3.5">
                            <div className="flex flex-wrap items-center gap-3">
                                <span className={`grid size-9 shrink-0 place-items-center rounded-xl border-2 ${i.done ? 'border-[#0b6b45] bg-[#e2f5ec] text-[#0b6b45]' : 'border-line'}`}>{i.done && <Check size={20} aria-hidden />}</span>
                                <div className="min-w-48 flex-1"><b className="font-head text-lg">{i.title}<span className="sr-only">{i.done ? ', done' : ', open'}</span></b><span className="block text-mute">{i.note}</span>{i.by && <span className="block text-mute">{i.by}</span>}</div>
                                {i.auto ? <Pill area="setup" icon={Bot}>Checked for you</Pill> : open !== i.key && <Button quiet className="!min-h-11 max-sm:w-full" onClick={() => setOpen(i.key)} aria-label={`${i.done ? 'Open again' : 'Tick'}: ${i.title}`}>{i.done ? 'Open again' : 'Tick'}</Button>}
                            </div>
                            {open === i.key && <Mark item={i} onDone={() => setOpen(null)} />}
                        </li>
                    ))}
                </ul>
            </Card>
        </HqShell>
    );
}
