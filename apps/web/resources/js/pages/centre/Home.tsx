import type { WaitingCheck } from '@bwm/domain/ai-note';
import type { Guide } from '@bwm/domain/start';
import type { TeachCard } from '@bwm/domain/teach';
import type { FirstWeeks } from '@bwm/domain/training';
import { router } from '@inertiajs/react';
import { CalendarDays, Check, Footprints, GraduationCap, ChevronRight, HeartPulse, History, MailOpen, NotebookPen, Package, ReceiptText, ShieldCheck, Signature, Siren, UserPlus, Users, Wallet } from 'lucide-react';
import { ActivityLines, type Line } from '@/kit/ActivityLines';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { FirstWeeksCards, TeachHint } from '@/kit/first-weeks';
import { Flower } from '@/kit/Flower';
import { NewCard, type News } from '@/kit/news';
import type { CentreFrame } from '@/kit/page';
import { Welcome } from '@/kit/Shell';
import { Tiles, type Tile } from '@/kit/Tiles';
import { Button, Card, IconBox, Pill } from '@/kit/ui';

interface Props extends CentreFrame {
    weeks: FirstWeeks | null; teach: TeachCard | null; news: News[]; guide?: Guide | null;
    team: { active: number; invited: number };
    roles: { name: string; value: number }[];
    patients: number;
    visitsToday: number | null;
    hasPrices: boolean;
    hasAddress: boolean;
    week: { labels: string[]; values: number[] } | null;
    latest: Line[];
    drafts: { patient: string; name: string; at: string }[]; checks: WaitingCheck[];
}

export default function Home({ team, roles, patients, visitsToday, hasPrices, hasAddress, week, latest, drafts, checks, news, guide, weeks, teach, ...frame }: Props) {
    const first = frame.me.name.replace(/^Dr /, '').split(' ')[0];
    const today = week?.values.at(-1) ?? 0;
    const teamReady = team.active + team.invited > 1;
    const steps = [
        { icon: ShieldCheck, area: 'money', label: 'Safe sign-in', done: true },
        { icon: Users, area: 'support', label: 'Team', done: teamReady },
        { icon: Wallet, area: 'store', label: 'Prices', done: hasPrices },
        { icon: ReceiptText, area: 'control', label: 'Bills', done: hasAddress },
        { icon: HeartPulse, area: 'centres', label: 'First patient', done: patients > 0 },
    ] as const;
    const done = steps.filter((s) => 'done' in s && s.done).length;
    const todo = [
        { icon: Users, area: 'support', title: 'Invite your team', why: 'Bring in your team, so each person has their own sign-in.', button: 'Invite someone', path: '/centre/team?invite=1', done: teamReady },
        { icon: Wallet, area: 'store', title: 'Set your prices', why: 'Set what your services cost.', button: 'Set your prices', path: '/centre/prices', done: hasPrices },
        { icon: ReceiptText, area: 'control', title: 'Add your address for bills', why: 'Your bills need the address of the centre. Only the owner can add it.', button: 'Open bills', path: '/centre/bills?settings=1', done: hasAddress },
        { icon: HeartPulse, area: 'centres', title: 'Register the first patient', why: 'Register your first patient.', button: 'Register a patient', path: '/centre/patients?new=1', done: patients > 0 },
    ] as const;
    const old = todo.find((t) => !t.done);
    const icons = { team: Users, prices: Wallet, address: ReceiptText, hours: CalendarDays, messages: MailOpen, practice: GraduationCap, patients: HeartPulse, visit: CalendarDays, seen: Check } as Record<string, typeof Users>;
    const next = guide?.next ? { icon: icons[guide.next.key] ?? Check, why: guide.next.why, button: guide.next.button, path: '/centre/start' } : old;
    const tiles: Tile[] = [
        { area: 'support', icon: Users, value: String(team.active), label: 'People working', note: 'With access now' },
        frame.can.patients
            ? { area: 'store', icon: HeartPulse, value: String(patients), label: 'Patients', note: 'In the files of this centre' }
            : { area: 'store', icon: MailOpen, value: String(team.invited), label: 'Invited', note: 'Not signed in yet' },
        { area: 'control', icon: week ? History : ShieldCheck, value: week ? String(today) : 'On', label: week ? 'Steps today' : 'Second step', note: week ? 'Everything is in the log' : 'Your sign-in is protected', trend: week && today > 0 ? week.values : undefined },
        visitsToday === null
            ? { area: 'money', icon: Package, value: frame.centre.package, label: 'Package', note: 'Only the owner can change it' }
            : { area: 'money', icon: CalendarDays, value: String(visitsToday), label: 'Visits today', note: 'In the diary' },
    ];
    return (
        <CentreShell at="home" title="My day" frame={frame}>
            <Welcome title={`Good to see you, ${first}`} text={!frame.can.team ? `You work here as ${frame.me.roles.join(' and ')}. Everything for your work is in the menu.` : next ? `${guide ? `${guide.done} of ${guide.of}` : `${done} of 5`} steps are done. ${next.why}` : 'Your centre is ready. Have a good day.'}
                action={frame.can.team && next ? { label: next.button, icon: next.icon, run: () => router.visit(next.path) } : frame.can.diary && patients > 0 ? { label: 'Open the diary', icon: CalendarDays, run: () => router.visit('/centre/diary') } : frame.can.register ? { label: 'Register a patient', icon: UserPlus, run: () => router.visit('/centre/patients?new=1') } : undefined}
                flower={<Flower petals={guide ? guide.steps.map((s) => ({ icon: icons[s.key] ?? Check, label: s.title, area: s.area, done: s.done || s.skipped })) : steps.map((s) => ({ ...s }))} now={guide ? guide.steps.findIndex((s) => s.key === guide.next?.key) : steps.findIndex((s) => !('done' in s && s.done))} value={guide ? `${guide.done} of ${guide.of}` : `${done} of 5`} caption="set-up steps done" />} />
            <Tiles tiles={tiles} />
            {weeks && <FirstWeeksCards w={weeks} />}
            {teach && <TeachHint t={teach} />}
            {checks.length > 0 && (
                <Card area="support" title={checks[0]!.kind === 'sign' ? (checks.length === 1 ? 'One note waits for your signature' : `${checks.length} notes wait for your signature`) : checks.length === 1 ? 'A doctor asks for a change' : `Doctors ask for ${checks.length} changes`} note={checks[0]!.kind === 'sign' ? 'A clinical associate works under a doctor. Read it, then sign or send it back.' : 'Correct the note, then it goes back to the doctor.'} className="mt-4">
                    <ul className="grid gap-2.5 lg:grid-cols-2">{checks.map((c) => <li key={c.patient + c.at}><button type="button" onClick={() => router.visit(`/centre/patients/${c.patient}/story`)} className="flex min-h-14 w-full items-center gap-3 rounded-2xl bg-k-tint p-3 text-left"><IconBox icon={Signature} size={36} /><span className="min-w-0 flex-1"><b className="block font-head text-lg break-words">{c.name}</b><span className="block break-words text-mute">{c.who}, {c.at}</span>{c.words && <span className="block break-words">{c.words}</span>}{c.urgent && <Pill area="store" icon={Siren}>Cannot wait</Pill>}</span><ChevronRight aria-hidden className="shrink-0 text-k" /></button></li>)}</ul>
                </Card>
            )}
            {guide && <Card area="day" title="The way to your first patient" note={`${guide.done} of ${guide.of} steps are done`} className="mt-4"><div className="flex flex-wrap items-center gap-3"><p className="min-w-48 flex-1 text-lg"><b>{guide.next?.title}</b><span className="block">{guide.next?.why}</span></p><Button icon={Footprints} className="max-sm:w-full" onClick={() => router.visit('/centre/start')}>Open the guide</Button></div></Card>}
            {news.map((n) => <NewCard key={n.key} n={n} />)}
            {frame.safety > 0 && <Card area="support" title={frame.safety === 1 ? 'One thing waits under Safety' : `${frame.safety} things wait under Safety`} note="Notices, new incidents, or looks to ask about" className="mt-4"><Button icon={ShieldCheck} className="max-sm:w-full" onClick={() => router.visit('/centre/safety')}>Open Safety</Button></Card>}
            {drafts.length > 0 && (
                <Card area="day" title={drafts.length === 1 ? 'One note is not signed' : `${drafts.length} notes are not signed`} note="Only you see them. They count when you sign." className="mt-4">
                    <ul className="grid gap-2.5 lg:grid-cols-2">{drafts.map((d) => <li key={d.patient}><button type="button" onClick={() => router.visit(`/centre/patients/${d.patient}/story`)} className="flex min-h-14 w-full items-center gap-3 rounded-2xl bg-k-tint p-3 text-left"><IconBox icon={NotebookPen} size={36} /><span className="min-w-0 flex-1"><b className="block font-head text-lg break-words">{d.name}</b><span className="text-mute">{d.at}</span></span><ChevronRight aria-hidden className="text-k" /></button></li>)}</ul>
                </Card>
            )}
            {!guide && frame.can.team && next && (
                <Card title="Set up your centre" note="In any order. This list goes away when all is done." className="mt-4">
                    <ul className="grid gap-2.5 lg:grid-cols-2">
                        {todo.map((t) => (
                            <li key={t.title} data-area={t.area}>
                                {t.done ? <span className="flex min-h-16 items-center gap-3 rounded-2xl border-2 border-line p-3 text-mute"><span className="grid size-9 shrink-0 place-items-center rounded-2xl bg-[#e2f5ec] text-[#0b6b45]"><Check size={20} aria-hidden /></span><span>{t.title}<span className="sr-only">, done</span></span></span>
                                    : <button type="button" onClick={() => router.visit(t.path)} className="flex min-h-16 w-full items-center gap-3 rounded-2xl bg-k-tint p-3 text-left font-head text-lg font-bold"><IconBox icon={t.icon} size={36} /><span className="flex-1">{t.title}</span><ChevronRight aria-hidden className="text-k" /></button>}
                            </li>
                        ))}
                    </ul>
                </Card>
            )}
            <div className="mt-4 grid gap-4 lg:grid-cols-2">
                {week && <ChartCard title="Steps per day" note="Sign-ins and changes, last 7 days" labels={week.labels} series={[{ name: 'Steps', values: week.values }]}><ColumnChart label="Steps per day" labels={week.labels} series={[{ name: 'Steps', values: week.values }]} /></ChartCard>}
                <Card title="People per role" note="Only people with access now"><BarList rows={roles} /></Card>
                {frame.can.activity && <Card title="Latest" className="lg:col-span-2" action={<Button quiet className="!min-h-11 !px-3 !text-base" onClick={() => router.visit('/centre/activity')}>See all</Button>}><ActivityLines lines={latest} /></Card>}
            </div>
        </CentreShell>
    );
}
