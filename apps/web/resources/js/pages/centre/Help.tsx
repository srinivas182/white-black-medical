import type { FilmKey } from '@bwm/domain/films';
import type { HelpPage } from '@bwm/domain/help';
import type { Repaired } from '@bwm/domain/training';
import { router } from '@inertiajs/react';
import { Check, GraduationCap, X } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { FilmList } from '@/kit/film';
import { RepairedCard } from '@/kit/first-weeks';
import { HelpDesk } from '@/kit/help';
import { hourWords, LookPill, type LookLine } from '@/kit/support';
import type { CentreFrame } from '@/kit/page';
import { Button, Card } from '@/kit/ui';

/** The centre chooses. Less than HQ asked for is fine. */
function Question({ look }: { look: LookLine }) {
    const [areas, setAreas] = useState(Object.keys(look.areas));
    const [busy, setBusy] = useState(false);
    const say = (yes: boolean) => router.post(`/centre/help/looks/${look.id}/answer`, { yes, areas }, { onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    return (
        <Card title={`${look.who} of HQ asks to look inside`} note={`For ${hourWords(look.hours)}, only for reading`} className="mb-4">
            <p className="rounded-2xl bg-k-tint p-3.5"><b>Why:</b> {look.why}</p>
            <ul className="my-4 grid gap-2.5 sm:grid-cols-2">{Object.entries(look.areas).map(([key, title]) => { const on = areas.includes(key); return (
                <li key={key}><button type="button" role="checkbox" aria-checked={on} onClick={() => setAreas(on ? areas.filter((a) => a !== key) : [...areas, key])} className={`flex min-h-14 w-full items-center gap-3 rounded-2xl border-2 p-3 text-left font-semibold ${on ? 'border-k bg-k-tint' : 'border-line'}`}><span className={`grid size-7 shrink-0 place-items-center rounded-lg border-2 ${on ? 'border-k bg-k text-white' : 'border-[#8b94a8]'}`}>{on && <Check size={18} aria-hidden />}</span>{title}</button></li>
            ); })}</ul>
            <p className="mb-4">Patient files, visits, bills, phone numbers and keys are never shown. Each look is a line in Activity. You can stop it at any time.</p>
            <div className="flex flex-wrap gap-2.5"><Button quiet icon={X} disabled={busy} onClick={() => say(false)}>Say no</Button><Button icon={Check} className="flex-1" disabled={busy || areas.length === 0} onClick={() => say(true)}>Yes, for {hourWords(look.hours)}</Button></div>
        </Card>
    );
}

export default function Help({ looks, repaired, films, ...page }: CentreFrame & HelpPage & { looks: LookLine[]; repaired: Repaired[]; films: FilmKey[] }) {
    const old = looks.filter((l) => l.state !== 'asked');
    return (
        <CentreShell at="help" title="Help" frame={page}>
            {looks.filter((l) => l.state === 'asked').map((l) => <Question key={l.id} look={l} />)}
            {page.new.includes('teach') && !page.thread && <Card area="support" title="Orders and results in small steps" note="One or two minutes each, only about your work" className="mb-4"><div className="flex flex-wrap gap-2.5"><Button icon={GraduationCap} onClick={() => router.visit('/centre/help/learn')}>Open the lessons</Button></div></Card>}
            {films.length > 0 && !page.thread && <Card title="Short films" note="Pictures with words. No sound needed" className="mb-4"><FilmList keys={films} /></Card>}
            <HelpDesk key={page.thread?.id} {...page} at="/centre/help" />
            {repaired.length > 0 && <RepairedCard list={repaired} />}
            {old.length > 0 && <Card title="When HQ looked inside" note="Every page they opened is in Activity" className="mt-4"><ul className="grid gap-3 lg:grid-cols-2">{old.map((l) => <li key={l.id} className="grid gap-2 rounded-2xl border-[1.5px] border-line p-3.5"><span className="flex flex-wrap items-center justify-between gap-2"><b className="font-head text-lg">{l.who}</b><LookPill state={l.state} /></span><span>{Object.values(l.areas).join(', ')}</span><span className="text-mute">{l.by ? `Answered by ${l.by}` : ''}{l.until ? `, ${l.state === 'open' ? 'until' : 'ended'} ${l.until}` : ''}</span></li>)}</ul></Card>}
        </CentreShell>
    );
}
