import { byKind, employerRules, paperSays, type CompanyPapers } from '@bwm/domain/employers';
import { router } from '@inertiajs/react';
import { CalendarClock, FileBadge, Search, UserRoundX, UsersRound } from 'lucide-react';
import { useState } from 'react';
import { BarList } from '@/kit/charts';
import { CompanyShell, type CompanyFrame } from '@/kit/employers';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

/** Papers with a yes. What a person can do at work, and until when. */
export default function Papers({ page: p, frame }: CompanyFrame & { page: CompanyPapers }) {
    const [find, setFind] = useState('');
    const soon = p.rows.filter((r) => r.until && r.until >= p.today && (Date.parse(r.until) - Date.parse(p.today)) / 86_400_000 <= employerRules.soonDays);
    const over = p.rows.filter((r) => r.until && r.until < p.today);
    const words = find.trim().toLowerCase();
    const order = [...over, ...soon, ...p.rows.filter((r) => !over.includes(r) && !soon.includes(r))].filter((r) => `${r.worker} ${r.staffNumber} ${r.job}`.toLowerCase().includes(words));
    const bars = byKind(p.rows, p.today);
    return (
        <CompanyShell at="papers" title="Fit for work" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{over.length ? `${over.length} ${over.length === 1 ? 'paper has' : 'papers have'} to be looked at again` : `${p.rows.length} ${p.rows.length === 1 ? 'paper' : 'papers'} you can see`}</h2><p className="mt-1 text-lg">A doctor decided, and the person said yes. The person sees that you looked today.</p></section>
            <Tiles tiles={[{ area: 'money', icon: FileBadge, value: String(p.rows.length), label: 'Papers' }, { area: 'day', icon: CalendarClock, value: String(soon.length), label: 'End soon', note: `${employerRules.soonDays} days` }, { area: 'support', icon: UserRoundX, value: String(over.length), label: 'Day has passed' }, { area: 'control', icon: UsersRound, value: String(p.without.length), label: 'No paper' }]} />
            <Card title="Papers" className="mt-4">{p.rows.length > 5 && <label className="mb-3 flex items-center gap-2"><Search aria-hidden size={22} /><span className="sr-only">Find a person</span><input type="search" placeholder="Name, number or work" value={find} onChange={(e) => setFind(e.target.value)} /></label>}
                <List rows={order} id={(r) => r.id} caption="Papers" empty="No paper yet." columns={[{ title: 'Person', cell: (r) => <span><b className="font-head text-lg break-words">{r.worker}</b><span className="block break-words text-mute">{r.job}{r.staffNumber && `, ${r.staffNumber}`}</span></span> }, { title: 'Decision', cell: (r) => { const s = paperSays(r, p.today); return <span><Pill area={s.area}>{s.words}</Pill>{r.limits && <span className="mt-1 block break-words">Must not do: {r.limits}</span>}</span>; } }, { title: 'Until', cell: (r) => (r.until ? day(r.until) : 'No day') }, { title: '', right: true, cell: (r) => <Button quiet className={small} aria-label={`Open the paper of ${r.worker}`} onClick={() => router.visit(`/employer/papers/${r.id}`)}>Open</Button> }]} /></Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2"><Card title="What they say" note="Papers that count today">{bars.length ? <BarList rows={bars} /> : <p>None yet.</p>}</Card>
                <Card title="No paper" note="We cannot say why">{p.without.length ? <><ul className="max-h-60 overflow-y-auto" tabIndex={0} aria-label="No paper">{p.without.map((w, i) => <li key={`${w}${i}`} className="border-b border-line py-1.5 break-words last:border-0">{w}</li>)}</ul><p className="mt-3 text-mute">Maybe nobody has decided yet. Maybe there is no yes. Do not guess, and do not press: ask {frame.centre} what the next step is.</p></> : <p>Everybody has one.</p>}</Card></div>
        </CompanyShell>
    );
}
