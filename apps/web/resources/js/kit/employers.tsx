import { land } from '@bwm/domain/place';
import { billSays, employerRules, listLooks, type BillRow, type GroupDay, type Worker } from '@bwm/domain/employers';
import { router, useForm } from '@inertiajs/react';
import { Building2, CalendarDays, FileBadge, ReceiptText, UsersRound } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { List } from './List';
import { OwnLogo, type OwnLook } from './look';
import { day, money } from './money';
import { useMessage } from './page';
import { Shell, type MenuItem } from './Shell';
import { small, taken, wrong } from './special';
import { Button, Field, Notice, Pill } from './ui';

export interface CompanyFrame { frame: { employer: string; centre: string; look: OwnLook; me: string } }
type Key = 'home' | 'book' | 'papers' | 'invoices';
const paths: Record<Key, string> = { home: '/employer', book: '/employer/book', papers: '/employer/papers', invoices: '/employer/invoices' };
const menu: MenuItem<Key>[] = [{ key: 'home', label: 'My company', icon: Building2, area: 'day' }, { key: 'book', label: 'Book', icon: CalendarDays, area: 'centres' }, { key: 'papers', label: 'Fit for work', icon: FileBadge, area: 'money' }, { key: 'invoices', label: 'Invoices', icon: ReceiptText, area: 'store' }];

const help = [
    { question: 'Why does somebody have no paper?', answer: 'We cannot say it here. Maybe no doctor has decided yet, maybe there is no yes. Ask the centre for the next step.' },
    { question: 'How do I give people a time?', answer: 'Open Book. Add your people to the list, tap Give people a time, tick them, and save.' },
    { question: 'Where do I pay?', answer: 'The bank account of the centre stands on each invoice. You pay the centre, not us.' },
];

/** The frame of an employer: four pages, and nothing about health but the paper. */
export function CompanyShell({ at, title, frame: f, children }: { at: Key; title: string; frame: CompanyFrame['frame']; children: ReactNode }) {
    return <Shell brand={f.centre} look={f.look} menu={menu} at={at} go={(k) => router.visit(paths[k])} person={f.me} help={help} title={title} under={f.employer}><Notice message={useMessage()} />{children}</Shell>;
}

export const dayText = (d: GroupDay): string => `${day(d.day)}, ${d.starts} to ${d.ends}. ${d.place === 'here' ? 'At the centre' : `At ${d.address}`}`;
export const taking = (d: GroupDay): string => `${d.booked + d.came + d.missed} of ${d.room} times taken${d.came ? `. ${d.came} came` : ''}${d.missed ? `. ${d.missed} did not come` : ''}`;

/** A list from Excel can be pasted as it is. */
export function ListForm({ path, onDone }: { path: string; onDone: () => void }) {
    const form = useForm({ list: '' });
    const looks = listLooks(form.data.list);
    return (
        <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post(path, { onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <p>One person in each line: <b>name; staff number; work; phone</b>. You can paste four columns from Excel. Staff number and phone can stay empty. <b>Write nothing about health.</b></p>
            <Field label="People" htmlFor="l-list" error={form.errors.list}><textarea id="l-list" rows={6} placeholder={`Sipho Dube; 1042; Driver; ${land().phone.example}`} value={form.data.list} onChange={(e) => { form.setData('list', e.target.value); form.clearErrors(); }} /></Field>
            {looks.people > 0 && <p><UsersRound aria-hidden className="mr-2 inline" size={20} />{looks.people} {looks.people === 1 ? 'person' : 'people'}.{looks.without.length > 0 && <b className="text-bad"> The work is missing in line {looks.without.slice(0, 8).join(', ')}.</b>}{looks.people > employerRules.listMost && <b className="text-bad"> At most {employerRules.listMost} at once.</b>}</p>}
            <div className="flex flex-wrap gap-2.5 max-sm:*:flex-auto"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing || looks.people === 0}>Add to the list</Button></div>
        </form>
    );
}

/** Tick people, and each one gets the next free time. */
export function GiveTimes({ path, people, places, onDone }: { path: string; people: { id: string; name: string; job: string }[]; places: number; onDone?: () => void }) {
    const form = useForm<{ people: string[] }>({ people: [] });
    const on = form.data.people;
    if (!people.length) return <p>Everybody of the list has a time.</p>;
    return (
        <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(path, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) { form.reset(); onDone?.(); } } }); }}>
            <div className="flex flex-wrap gap-2"><Button quiet className={small} onClick={() => form.setData('people', people.slice(0, places).map((p) => p.id))}>Tick {Math.min(places, people.length)}</Button>{on.length > 0 && <Button quiet className={small} onClick={() => form.setData('people', [])}>Tick nobody</Button>}</div>
            <ul className="grid max-h-80 gap-2 overflow-y-auto sm:grid-cols-2" tabIndex={0} aria-label="People without a time">{people.map((p) => <li key={p.id}><label className={`flex min-h-12 cursor-pointer items-center gap-3 rounded-2xl border-2 px-3 py-1.5 ${on.includes(p.id) ? 'border-k bg-k-tint' : 'border-line'}`}><input type="checkbox" className="!size-6 !min-h-0 shrink-0" checked={on.includes(p.id)} onChange={() => { form.setData('people', on.includes(p.id) ? on.filter((x) => x !== p.id) : [...on, p.id]); form.clearErrors(); }} /><span className="min-w-0 break-words"><b>{p.name}</b><span className="block text-mute">{p.job}</span></span></label></li>)}</ul>
            {wrong((form.errors as Record<string, string | undefined>).people)}
            <Button type="submit" className="min-h-14 sm:justify-self-start" disabled={form.processing || !on.length}>{on.length ? `Give ${on.length} ${on.length === 1 ? 'person a time' : 'people a time'}` : 'Give a time'}</Button>
        </form>
    );
}

/** Many people in little room. The box scrolls, not the page. */
export function People<T extends Worker>({ rows, note, action }: { rows: T[]; note: (w: T) => string; action?: (w: T) => ReactNode }) {
    const [find, setFind] = useState('');
    const words = find.trim().toLowerCase();
    const shown = rows.filter((w) => `${w.name} ${w.number} ${w.job}`.toLowerCase().includes(words));
    if (!rows.length) return <p>Nobody yet.</p>;
    return (
        <>{rows.length > 8 && <label className="mb-2 block"><span className="sr-only">Find a person</span><input type="search" placeholder="Name, number or work" value={find} onChange={(e) => setFind(e.target.value)} /></label>}
            <ul className="max-h-[30rem] overflow-y-auto" tabIndex={0} aria-label="People in the list">{shown.map((w) => <li key={w.id} className="flex min-h-14 flex-wrap items-center justify-between gap-2 border-b border-line py-1.5 last:border-0"><span className="min-w-0 flex-1 break-words"><b>{w.name}</b><span className="block text-mute">{[w.job, w.number, note(w)].filter(Boolean).join(', ')}</span></span>{action?.(w)}</li>)}</ul>{shown.length === 0 && <p>Nobody with these letters.</p>}</>
    );
}

export function Bills({ rows, path }: { rows: BillRow[]; path: string }) {
    return <List rows={rows} id={(r) => r.id} caption="Invoices" empty="No invoice yet." columns={[
        { title: 'Invoice', cell: (r) => <span><b className="font-head text-lg">E{r.number}</b><span className="block text-mute">{r.title}, {r.people} {r.people === 1 ? 'person' : 'people'}</span></span> },
        { title: 'Now', cell: (r) => <Pill area={billSays[r.state].area}>{billSays[r.state].words}</Pill> },
        { title: 'Pay until', cell: (r) => (r.paidOn ? `Paid ${day(r.paidOn)}` : r.credit ? `Credit note E${r.credit}` : day(r.due)) },
        { title: 'Total', right: true, cell: (r) => <b>{money(r.total)}</b> },
        { title: '', right: true, cell: (r) => <Button quiet className={small} aria-label={`Open invoice E${r.number}`} onClick={() => router.visit(`${path}/${r.id}`)}>Open</Button> },
    ]} />;
}

export const PaperHead = ({ look, centre, address }: { look: OwnLook; centre: string; address: string | null }) => <div><OwnLogo logo={look.logo} className="mb-2 h-16 max-w-64 !p-0" /><p className="font-head text-2xl font-bold break-words">{centre}</p>{address && <p className="whitespace-pre-line">{address}</p>}</div>;
