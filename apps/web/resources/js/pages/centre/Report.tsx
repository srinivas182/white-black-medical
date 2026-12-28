import { callNow } from '@bwm/domain/place';
import { harms, incidentKinds, type HarmKey, type IncidentKind } from '@bwm/domain/safety';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Send, UserRound } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { Button, Card, Choice, Field } from '@/kit/ui';

export default function Report({ today, patient, kind, ...frame }: CentreFrame & { today: string; patient: { id: string; name: string } | null; kind: string }) {
    const form = useForm({ kind: (incidentKinds.some((k) => k.key === kind) ? kind : '') as IncidentKind | '', harm: '' as HarmKey | '', words: '', place: '', day: today, patient: patient?.id ?? null, named: true });
    const e = form.errors;
    const wrong = (text?: string) => text && <p role="alert" className="mt-2 font-semibold text-bad">{text}</p>;
    return (
        <CentreShell at="safety" title="Report something" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/safety')}>Safety</Button></div>
            <p className="mb-4 rounded-3xl bg-[#fff1cf] p-4"><b>First help the person.</b> This page can wait. For an emergency call {callNow()}.</p>
            <form noValidate className="grid max-w-4xl gap-4" onSubmit={(ev) => { ev.preventDefault(); form.post('/centre/safety/report'); }}>
                <Card title="What was it about?"><div className="grid gap-2.5 sm:grid-cols-2">{incidentKinds.map((k) => <Choice key={k.key} on={form.data.kind === k.key} title={k.title} note={k.note} onPick={() => { form.setData('kind', k.key); form.clearErrors('kind'); }} />)}</div>{wrong(e.kind)}</Card>
                <Card title="How bad was it?"><div className="grid gap-2.5 sm:grid-cols-2">{harms.map((h) => <Choice key={h.key} on={form.data.harm === h.key} title={h.title} onPick={() => { form.setData('harm', h.key); form.clearErrors('harm'); }} />)}</div>{wrong(e.harm)}</Card>
                <Card title="What happened?">
                    <div className="grid gap-4">
                        {patient && <p className="flex items-center gap-2.5 rounded-2xl bg-k-tint p-3"><UserRound size={20} aria-hidden />About <b>{patient.name}</b></p>}
                        <Field label="In your own words" htmlFor="words" error={e.words}><textarea id="words" rows={4} maxLength={2000} value={form.data.words} onChange={(ev) => { form.setData('words', ev.target.value); form.clearErrors('words'); }} placeholder="What you saw, not who is to blame" /></Field>
                        <div className="grid gap-4 sm:grid-cols-2"><Field label="Day" htmlFor="day" error={e.day}><input id="day" type="date" max={today} value={form.data.day} onChange={(ev) => { form.setData('day', ev.target.value); form.clearErrors('day'); }} /></Field><Field label="Where" unit="if you want" htmlFor="place" error={e.place}><input id="place" autoComplete="off" maxLength={120} value={form.data.place} onChange={(ev) => form.setData('place', ev.target.value)} placeholder="For example: treatment room" /></Field></div>
                        <label className="flex min-h-11 items-start gap-3 font-normal"><input type="checkbox" checked={!form.data.named} onChange={(ev) => form.setData('named', !ev.target.checked)} className="mt-1 !size-5 shrink-0" /><span><b>Without my name</b><span className="block text-mute">We keep it nowhere. Then nobody can ask you back, and you cannot see what happens with it. Your words can still tell who you are.</span></span></label>
                    </div>
                </Card>
                <Button type="submit" icon={Send} className="min-h-14 justify-self-start max-sm:w-full" disabled={form.processing}>Send the report</Button>
            </form>
        </CentreShell>
    );
}
