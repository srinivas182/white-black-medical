import { doses as names, imageRules, type DoseKey } from '@bwm/domain/imaging';
import { router } from '@inertiajs/react';
import { ArrowLeft, Download, Image, Radiation, RotateCcw, Ruler } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { when } from '@/kit/imaging';
import { List } from '@/kit/List';
import type { CentreFrame } from '@/kit/page';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

interface Line { id: string; at: string; patient: string; born: string; sex: string; reason: string; exam: string; side: string; asked: string; machine: string; exposures: number; repeats: number; why: string; dose: Partial<Record<DoseKey, number>>; holder: string; showed: string; by: string }
interface Middle { name: string; what: DoseKey; count: number; middle: number | null; level: number | null; from: string }
const unit = (d: DoseKey) => (d === 'dap' ? 'mGy·cm²' : names[d].unit);
const doseWords = (d: Line['dose']) => (Object.entries(d) as [DoseKey, number][]).map(([k, v]) => `${v} ${unit(k)}`).join(', ') || 'The machine shows none';

export default function ImagingRegister({ register: g, ...frame }: CentreFrame & { register: { month: string; thisMonth: string; rows: Line[]; doses: Middle[]; more: boolean } }) {
    const [find, setFind] = useState('');
    const [all, setAll] = useState(false);
    const word = find.trim().toLowerCase();
    const rows = g.rows.filter((r) => !word || `${r.patient} ${r.exam} ${r.by}`.toLowerCase().includes(word));
    const shown = all ? rows : rows.slice(0, 50);
    const above = g.doses.filter((d) => d.level !== null && d.middle !== null && d.middle > d.level);
    const again = g.rows.filter((r) => r.repeats > 0).length;
    return (
        <CentreShell at="imaging" title="Register of radiation" frame={frame}>
            <Button quiet icon={ArrowLeft} className="mb-4" onClick={() => router.visit('/centre/imaging')}>Imaging</Button>
            <section className="hero flex flex-wrap items-end gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{g.rows.length} {g.rows.length === 1 ? 'picture' : 'pictures'} with radiation</h2><p className="mt-1 text-lg">It fills itself. Keep it for {imageRules.keepYears} years, and show it when an inspector asks.</p></div>
                <Field label="Month" htmlFor="month"><input id="month" type="month" max={g.thisMonth} value={g.month} onChange={(e) => e.target.value && router.get('/centre/imaging/register', { month: e.target.value }, { preserveScroll: true })} /></Field>
                <a href={`/centre/imaging/register/table?month=${g.month}`} className="inline-flex min-h-14 items-center justify-center gap-2 rounded-2xl bg-k px-5 font-head text-[1.05rem] font-bold text-white max-sm:w-full"><Download size={20} aria-hidden />File for Excel</a>
            </section>
            <Tiles tiles={[
                { area: 'control', icon: Image, value: String(g.rows.length), label: 'Pictures', note: 'This month' }, { area: 'day', icon: RotateCcw, value: String(again), label: 'With one made again', note: g.rows.length ? `${Math.round((100 * again) / g.rows.length)} of 100` : undefined },
                { area: 'store', icon: Radiation, value: String(g.rows.filter((r) => Object.keys(r.dose).length === 0).length), label: 'Without a dose' }, { area: 'support', icon: Ruler, value: String(above.length), label: 'Above your level', note: 'Kinds of pictures' },
            ]} />
            <Card title="Usual dose, compared with your level" note={`The middle of the newest pictures, from ${imageRules.middleOf} on. It says something about the machine and the way of working, never about one patient`} className="mt-4">
                {g.doses.length ? <ul className="grid gap-4 lg:grid-cols-2">{g.doses.map((d) => { const top = Math.max(d.middle ?? 0, d.level ?? 0) * 1.15 || 1; const over = d.level !== null && d.middle !== null && d.middle > d.level; return (
                    <li key={d.name} data-area={over ? 'day' : 'money'} className="rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-center justify-between gap-2"><b className="font-head text-lg break-words">{d.name}</b><Pill area={d.middle === null || d.level === null ? 'setup' : over ? 'day' : 'money'}>{d.middle === null ? 'Too few yet' : d.level === null ? 'No level yet' : over ? 'Above the level' : 'Under the level'}</Pill></div>
                        {d.middle !== null && <svg viewBox="0 0 100 8" preserveAspectRatio="none" className="mt-2 h-3 w-full" aria-hidden><rect width="100" height="8" className="fill-k-tint" /><rect width={(100 * d.middle) / top} height="8" className="fill-k" />{d.level !== null && <rect x={(100 * d.level) / top - 0.4} width="0.8" height="8" fill="#16203a" />}</svg>}
                        <p className="mt-1.5">{d.middle === null ? `${d.count} with a dose` : <><b>{d.middle} {unit(d.what)}</b> in the middle of {d.count}</>}{d.level !== null && <span className="block text-mute">Level {d.level} {unit(d.what)}, {d.from}</span>}</p>{over && <p className="mt-1">Look together with your medical physicist why.</p>}</li>); })}</ul> : <p>No dose is written down yet.</p>}
                <p className="mt-4 text-mute">We found no levels set by the state for South Africa. Take them from your medical physicist, and write down who says so.</p>
            </Card>
            <Card title="Each picture" className="mt-4">
                {g.rows.length > 10 && <div className="mb-3"><Field label="Find" unit="name, picture or who made it" htmlFor="find"><input id="find" type="search" value={find} onChange={(e) => setFind(e.target.value)} /></Field></div>}
                <List rows={shown} id={(r) => r.id} caption="Register" empty={g.rows.length ? 'Nobody found.' : 'No picture with radiation in this month.'} columns={[
                    { title: 'Patient', cell: (r) => <span className="min-w-0"><b className="block font-head text-lg break-words">{r.patient}</b><span className="text-mute">{r.born}, {r.sex}</span></span> },
                    { title: 'Picture', cell: (r) => <span className="break-words">{r.exam}{r.side && `, ${r.side}`}<span className="block text-mute">{when(r.at)}, {r.machine}</span></span> },
                    { title: 'Why, and who asked', cell: (r) => <span className="break-words">{r.reason}<span className="block text-mute">{r.asked}</span>{r.showed && <span className="block"><b>Showed:</b> {r.showed}</span>}</span> },
                    { title: 'Exposures and dose', cell: (r) => <span className="break-words">{r.exposures}{r.repeats > 0 && `, ${r.repeats} again: ${r.why.toLowerCase()}`}<span className="block text-mute">{doseWords(r.dose)}</span></span> },
                    { title: '', right: true, cell: (r) => <Button quiet className={small} aria-label={`Open ${r.patient}, ${r.exam}, ${r.at}`} onClick={() => router.visit(`/centre/imaging/orders/${r.id}`)}>Open</Button> },
                ]} />
                {shown.length < rows.length && <Button quiet className="mt-3 w-full" onClick={() => setAll(true)}>Show {rows.length - shown.length} more</Button>}
                {g.more && <p className="mt-3"><b>There are more.</b> Only the first {g.rows.length} of this month stand here.</p>}
            </Card>
            <p className="mt-4 rounded-3xl bg-[#fff1cf] p-4"><b>One thing is still missing for the law:</b> a short line about what each picture showed. It comes with the page for the radiologist. Until then keep the reports beside this file.</p>
        </CentreShell>
    );
}
