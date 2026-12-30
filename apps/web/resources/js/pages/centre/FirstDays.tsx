import { departments, helpWords, startHead, startNeeds, startStates, type FirstDaysPage } from '@bwm/domain/start-days';
import { router } from '@inertiajs/react';
import { Siren } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Button, Card, Pill } from '@/kit/ui';

/** Theatre and emergency side by side. */
export default function FirstDays({ plan: p, ...frame }: CentreFrame & { plan: FirstDaysPage }) {
    const waits = p.rows.filter((r) => startNeeds(r, p.today).length > 0).length;
    const early = p.rows.some((r) => r.key === 'emergency' && ['date', 'live'].includes(r.state)) && p.rows.some((r) => r.key === 'theatre' && !['live', 'over'].includes(r.state));
    return (
        <CentreShell at="beds" title="First days" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{waits === 0 ? 'Nothing waits' : waits === 1 ? 'One of them has something open' : 'Both have something open'}</h2><p className="mt-1 text-lg">Theatre and emergency begin on a day that you choose, with two names, and with somebody beside the team.</p></section>
            <ul className="mt-4 grid items-start gap-4 lg:grid-cols-2">{p.rows.map((r) => {
                const head = startHead(r, p.today, day);
                return (
                    <li key={r.key} data-area={startStates[r.state].area} className="min-w-0 rounded-3xl border-[1.5px] border-line bg-white p-5">
                        <div className="flex flex-wrap items-start justify-between gap-2"><h3 className="min-w-0 text-2xl break-words">{departments[r.key].title}</h3><Pill area={r.serious || r.late ? 'store' : startStates[r.state].area}>{startStates[r.state].words}</Pill></div>
                        <p className="mt-2 text-lg"><b>{head.title}.</b> {head.text}</p>
                        {r.since === null && r.of > 0 && <><div className="mt-2 h-3 overflow-hidden rounded-full bg-line" role="img" aria-label={`${r.done} of ${r.of} ready`}><span className="block h-full rounded-full bg-k" style={{ width: `${(r.done / r.of) * 100}%` }} /></div><p className="text-mute">{r.done} of {r.of} ready</p></>}
                        {r.state === 'live' && <p className="mt-2">Beside the team today: <b>{helpWords(r.help, p.today, r.key)}</b></p>}
                        <Button className="mt-3 max-sm:w-full" aria-label={`Open ${departments[r.key].title}`} onClick={() => router.visit(`/centre/first-days/${r.key}`)}>Open</Button>
                    </li>
                );
            })}</ul>
            {early && <p className="mt-4 rounded-2xl bg-[#fff1cf] p-4"><b>Theatre has not begun yet.</b> We recommend theatre first: there most work is planned, so a day can be made easier. You decide.</p>}
            <Card title="Good to know" className="mt-4"><p className="flex gap-2.5"><Siren size={20} aria-hidden className="mt-0.5 shrink-0" />An emergency never waits for this page. Nothing is switched on or off here.</p></Card>
        </CentreShell>
    );
}
