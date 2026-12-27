import type { TripPage } from '@bwm/domain/trips';
import { Head, router, useForm } from '@inertiajs/react';
import { CircleCheck, FileText, Printer } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { MiniFlower } from '@/kit/Flower';
import { day } from '@/kit/money';
import { useMessage } from '@/kit/page';
import { HandoverSheet } from '@/kit/trips';
import { Button, Card, Field, Notice } from '@/kit/ui';

function Frame({ children, wide = false }: { children: ReactNode; wide?: boolean }) {
    return <main data-area="store" className={`mx-auto min-h-dvh w-full px-4 py-6 sm:px-8 ${wide ? 'max-w-5xl' : 'max-w-xl'}`}><Head title="Handover of a patient" /><header className="mb-4 flex items-center gap-3"><MiniFlower /><div><p className="font-head text-xl font-bold">Black and White Medicals</p><p className="text-mute">Handover of a patient</p></div></header><Notice message={useMessage()} />{children}</main>;
}

function WhoAreYou() {
    const form = useForm({ name: '', job: '', place: '' });
    const on = (k: 'name' | 'job' | 'place') => ({ id: k, value: form.data[k], autoComplete: 'off', onChange: (e: { target: { value: string } }) => { form.setData(k, e.target.value); form.clearErrors(k); } });
    return (
        <Frame><section className="hero rounded-3xl p-6 sm:p-8"><h1 className="text-4xl">A crew brings you a patient</h1><p className="mt-2 text-lg">You need no account. Say who you are, then you can read. Your name stands in the record of the crew.</p>
            <form noValidate className="mt-6 grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/over/open'); }}>
                <Field label="Your name" htmlFor="name" error={form.errors.name}><input {...on('name')} /></Field><Field label="Your work" unit="for example nurse" htmlFor="job" error={form.errors.job}><input {...on('job')} /></Field><Field label="Hospital or clinic" htmlFor="place" error={form.errors.place}><input {...on('place')} /></Field>
                <Button type="submit" icon={FileText} className="min-h-14 text-xl" disabled={form.processing}>Read the handover</Button>
            </form></section></Frame>
    );
}

/** For a hospital without an account here. One device, one time. */
export default function Over({ step, trip: t }: { step: 'none' | 'who' | 'open'; trip: TripPage | null }) {
    const [busy, setBusy] = useState(false);
    const live = t?.state === 'on';
    useEffect(() => { if (!live) return; const timer = setInterval(() => { if (!document.hidden) router.reload({ only: ['trip', 'step'] }); }, 10_000); return () => clearInterval(timer); }, [live]);
    if (step === 'who') return <WhoAreYou />;
    if (!t) return <Frame><section className="hero rounded-3xl p-6 sm:p-8"><h1 className="text-4xl">This page is closed</h1><p className="mt-2 text-lg">A code works once, on one device, for a short time. Ask the crew to show a new one.</p></section></Frame>;
    return (
        <Frame wide>
            <section className="hero rounded-3xl p-5 lg:p-7"><h1 className="text-4xl break-words">{t.name}{t.age && `, ${t.age}`}</h1><p className="mt-1 text-lg">{t.centre}, {t.crew}, trip {t.number}, since {t.started.slice(11)} on {day(t.started.slice(0, 10))}</p></section>
            <div className="mt-4 grid gap-4">
                <HandoverSheet lines={t.lines} />
                {live ? <Card area="money" title="Do you take over this patient?" note="It works once. Your name goes to the crew"><Button icon={CircleCheck} className="min-h-16 text-xl max-sm:w-full" disabled={busy} onClick={() => router.post('/over/take', { read: t.read }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>I have read it, and I take over</Button></Card>
                    : <Card area="money" title={`${t.taken?.name ?? ''} has taken over`} note={`${t.taken?.at.slice(11) ?? ''}, ${t.taken?.place ?? ''}`}><Button icon={Printer} className="print:hidden" onClick={() => window.print()}>Print or save</Button></Card>}
            </div>
        </Frame>
    );
}
