import { nowMinutes, nowNames, silentMinutes, type MyNow } from '@bwm/domain/package';
import { router } from '@inertiajs/react';
import { CircleStop, Radio } from 'lucide-react';
import { useState } from 'react';
import { Button } from './ui';

/** One button: patients can come in now. It ends by itself, so nobody waits for a doctor who went home. */
export function NowCard({ now, services }: { now: MyNow | null; services: { id: string; name: string }[] }) {
    const [minutes, setMinutes] = useState(60);
    const [service, setService] = useState(now?.service ?? services[0]?.id ?? '');
    const [busy, setBusy] = useState(false);
    const send = (m: number) => router.post('/centre/hours/now', { minutes: m, service }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    const chip = (on: boolean) => `min-h-11 rounded-full border-2 px-4 font-semibold ${on ? 'border-k bg-k text-white' : 'border-line bg-white'}`;
    if (now && !now.silent) {
        return (
            <section data-area="money" aria-label="Available now" className="mt-4 flex flex-wrap items-center gap-4 rounded-3xl bg-k-tint p-4 sm:p-5">
                <span className="grid size-12 shrink-0 place-items-center rounded-2xl bg-k text-white"><Radio aria-hidden /></span>
                <div className="min-w-60 flex-1"><h3 className="text-xl">You are available until {now.until}</h3><p>Stay on these pages. It ends by itself when nobody works here for {silentMinutes} minutes, and pauses during a visit.</p></div>
                <Button quiet icon={CircleStop} className="max-sm:w-full" disabled={busy} onClick={() => send(0)}>Stop now</Button>
            </section>
        );
    }
    return (
        <section data-area="money" aria-label="Available now" className="mt-4 grid gap-3 rounded-3xl border-[1.5px] border-line p-4 sm:p-5">
            <div><h3 className="text-xl">{now?.silent ? 'You were away, so patients do not see you' : 'Free right now?'}</h3><p>{now?.silent ? `Nobody worked here for ${silentMinutes} minutes. Turn it on again when you are back.` : 'Patients see you at the top, with the price, and come in one at a time.'}</p></div>
            {services.length === 0 ? <p className="rounded-2xl bg-k-tint p-3.5">Add a video service under Prices first.</p> : (
                <>
                    {services.length > 1 && <div role="group" aria-label="Which service?" className="flex flex-wrap gap-2">{services.map((s) => <button key={s.id} type="button" aria-pressed={service === s.id} onClick={() => setService(s.id)} className={chip(service === s.id)}>{s.name}</button>)}</div>}
                    <div className="flex flex-wrap items-center gap-2"><span role="group" aria-label="For how long?" className="flex flex-wrap gap-2">{nowMinutes.map((m) => <button key={m} type="button" aria-pressed={minutes === m} onClick={() => setMinutes(m)} className={chip(minutes === m)}>{nowNames[m]}</button>)}</span><Button icon={Radio} className="min-h-12 max-sm:w-full sm:ml-auto" disabled={busy} onClick={() => send(minutes)}>I am available now</Button></div>
                </>
            )}
        </section>
    );
}
