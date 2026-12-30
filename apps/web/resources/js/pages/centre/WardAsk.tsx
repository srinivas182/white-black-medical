import { newKey } from '@bwm/domain/bill';
import { restWords, type LeadAsk } from '@bwm/domain/ward-lead';
import { router } from '@inertiajs/react';
import { ArrowLeft, Phone } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small } from '@/kit/special';
import { Button, Card, Pill } from '@/kit/ui';

/** Whom somebody can ask for one shift. In the order of the alphabet: nobody is ranked. */
export default function WardAsk({ ask: a, ...frame }: CentreFrame & { ask: LeadAsk }) {
    const [busy, setBusy] = useState(false);
    const say = (person: string, kind: 'asked' | 'yes' | 'no') => router.post('/centre/beds/lead/ask', { ward: a.ward.id, shift: a.shift.id, day: a.day, person, kind, key: newKey() }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    return (
        <CentreShell at="beds" title="Who can come" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/beds/lead')}>The ward now</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{a.shift.name}, {a.ward.name}</h2><p className="mt-1 text-lg">{day(a.day)}, {a.from.slice(11)} to {a.until.slice(11)}. {a.team.length === 1 ? 'One person is' : `${a.team.length} people are`} free.</p></section>
            <p className="mt-4 rounded-2xl bg-[#e8ecff] p-4"><b>You ask, they decide.</b> A no needs no reason. How much rest somebody needs stands in the law and in the contract. The page shows only the hours.</p>
            <Card title="Free at that time" note="In the order of the alphabet" className="mt-4">{a.team.length === 0 ? <p>Everybody works or is away. Ask another ward, or an agency of your hospital.</p> : <ul className="grid gap-3 md:grid-cols-2">{a.team.map((m) => (
                <li key={m.id} className="grid content-start gap-2 rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-start justify-between gap-2"><b className="min-w-32 flex-1 font-head text-lg break-words">{m.name}</b>{m.said && <Pill area={m.said.kind === 'no' ? 'control' : 'day'}>{m.said.kind === 'no' ? 'Said no' : 'Asked'}, {m.said.at.slice(11)}</Pill>}</div>
                    <p>{restWords(m)}</p>
                    <div className="flex flex-wrap gap-2.5"><a href={`tel:${m.phone}`} aria-label={`Call ${m.name}`} className="inline-flex min-h-11 items-center gap-2 rounded-2xl border-[1.5px] border-line bg-white px-3.5 font-head font-bold"><Phone size={18} aria-hidden />Call</a>{!m.said && <Button quiet className={small} disabled={busy} aria-label={`Asked, waits: ${m.name}`} onClick={() => say(m.id, 'asked')}>Asked, waits</Button>}<Button className={small} disabled={busy} aria-label={`Says yes: ${m.name}`} onClick={() => say(m.id, 'yes')}>Says yes</Button>{m.said?.kind !== 'no' && <Button quiet className={small} disabled={busy} aria-label={`Says no: ${m.name}`} onClick={() => say(m.id, 'no')}>Says no</Button>}</div></li>))}</ul>}</Card>
        </CentreShell>
    );
}
