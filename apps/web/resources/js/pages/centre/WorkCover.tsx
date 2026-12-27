import { coverWords, type CoverLine } from '@bwm/domain/people-work';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, CalendarDays, CheckCheck, House, ListChecks, LockKeyhole, Phone, UserRoundCheck } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { taken, wrong } from '@/kit/special';
import { Button, Card, IconBox } from '@/kit/ui';
import { span } from '@/kit/work';

interface Cover { person: string; first: string; last: string; lines: CoverLine[]; team: { id: string; name: string; roles: string; can: CoverLine['kind'][] }[]; names: boolean }
const icons = { visit: [CalendarDays, 'control'], round: [House, 'centres'], talk: [LockKeyhole, 'support'], call: [Phone, 'day'], follow: [ListChecks, 'money'] } as const;

export default function WorkCover({ cover: c, path, ...frame }: CentreFrame & { cover: Cover; path: string }) {
    const form = useForm({ to: '', ids: c.lines.map((l) => l.id) });
    const who = c.team.find((t) => t.id === form.data.to);
    // What somebody else cannot do stays for the next colleague.
    const fits = c.lines.filter((l) => form.data.ids.includes(l.id) && (!who || who.can.includes(l.kind)));
    const turn = (id: string) => { form.setData('ids', form.data.ids.includes(id) ? form.data.ids.filter((x) => x !== id) : [...form.data.ids, id]); form.clearErrors(); };
    const some = c.team.filter((t) => c.lines.some((l) => t.can.includes(l.kind)));
    return (
        <CentreShell at="work" title="Who takes over?" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/work')}>People</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{c.lines.length ? `${c.lines.length} ${c.lines.length === 1 ? 'line has' : 'lines have'} nobody yet` : 'Everything has somebody'}</h2><p className="mt-1 text-lg">{c.person} is away, {span(c.first, c.last)}.</p></section>
            {c.lines.length === 0 ? <Card title="Nothing is open" className="mt-4"><p className="flex items-center gap-2"><CheckCheck size={22} aria-hidden />New visits in these days cannot be booked with {c.person}.</p></Card> : (
                <form noValidate className="mt-4 grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, ids: fits.map((l) => l.id) })); form.post(path, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) form.setData('to', ''); } }); }}>
                    <Card title="What is planned" note={c.names ? 'Take off what goes to somebody else' : 'Names of patients are not shown to you'}>
                        <ul className="grid gap-2">{c.lines.map((l) => {
                            const [icon, area] = icons[l.kind];
                            const no = who && !who.can.includes(l.kind);
                            return <li key={l.id}><label className={`flex min-h-14 items-center gap-3 rounded-2xl border-[1.5px] p-3 ${no ? 'border-line bg-[#fff1cf]' : 'border-line'}`}><input type="checkbox" className="size-6 shrink-0 accent-k" checked={form.data.ids.includes(l.id) && !no} disabled={no} onChange={() => turn(l.id)} /><IconBox icon={icon} area={area} size={36} /><span className="min-w-0 flex-1 break-words"><b>{day(l.day)}{l.time && `, ${l.time}`}</b><span className="block text-mute">{coverWords[l.kind]}{l.patient && `, ${l.patient}`}{l.words && `. ${l.words}`}{no && `. Not work of ${who.name}`}</span></span></label></li>;
                        })}</ul>
                    </Card>
                    <Card title="Give it to" note="Only colleagues who are here in these days">
                        <fieldset><legend className="sr-only">Choose a colleague</legend><div className="grid gap-2">{some.map((t) => <button key={t.id} type="button" aria-pressed={form.data.to === t.id} onClick={() => { form.setData('to', t.id); form.clearErrors(); }} className={`min-h-14 rounded-2xl border-2 p-3 text-left ${form.data.to === t.id ? 'border-k bg-k-tint' : 'border-line hover:border-k-light'}`}><b className="block break-words">{t.name}</b><span className="text-mute">{t.roles}. Can take: {t.can.map((k) => coverWords[k].toLowerCase()).join(', ')}</span></button>)}</div></fieldset>
                        {some.length === 0 && <p>Nobody else here does this work. Call the patients and move the visits in the Diary.</p>}
                        {wrong(form.errors.to ?? form.errors.ids)}
                        <Button type="submit" icon={UserRoundCheck} className="mt-4 w-full" disabled={form.processing || some.length === 0 || (!!who && fits.length === 0)}>{who ? `Give ${fits.length} to ${who.name}` : 'Give the work'}</Button>
                        <p className="mt-3 text-mute">The time of a visit stays. If the colleague is not free then, the line stays here and you see why.</p>
                    </Card>
                </form>
            )}
        </CentreShell>
    );
}
