import { answers } from '@bwm/domain/help';
import { router } from '@inertiajs/react';
import { PlugZap, MessageCircleHeart, DoorOpen, ListChecks, House, BedDouble, Slice, ClipboardPenLine, Timer, Inbox, Ambulance, Building2, FileCheck2, Baby, FlaskConical, GraduationCap, LogOut, BadgeCheck, Palmtree, Phone, LockKeyhole, MapPinned, Boxes, CalendarDays, CalendarHeart, ChartColumn, Eye, Dumbbell, Footprints, Glasses, HandCoins, HeartPulse, History, Landmark, LibraryBig, ListOrdered, MessageSquareText, MessagesSquare, Package, Pill as PillIcon, ReceiptText, ScanLine, Settings, ShieldCheck, Smile, Sparkles, Store, Sun, TestTubes, TrendingUp, Users, Video, Wallet, WifiOff, Wrench, ClipboardCheck, Siren, Microscope, Repeat, Scale } from 'lucide-react';
import type { ReactNode } from 'react';
import { DeskBar } from './offline';
import { day } from './money';
import { useNightPage } from './night';
import { useMessage, type CentreFrame } from './page';
import { Shell, type MenuGroup, type MenuItem } from './Shell';
import { Button, Notice } from './ui';

type Key = 'integrations' | 'library' | 'begin' | 'says' | 'jobs' | 'leaving' | 'beds' | 'results' | 'repeats' | 'collect' | 'employers' | 'ambulances' | 'firstHour' | 'operations' | 'goingHome' | 'theatre' | 'afterCare' | 'stayBills' | 'labQuality' | 'labTrial' | 'claims' | 'follow' | 'imaging' | 'home' | 'quality' | 'online' | 'queue' | 'desk' | 'diary' | 'steps' | 'talks' | 'patients' | 'scripts' | 'bills' | 'income' | 'finance' | 'share' | 'prices' | 'shelf' | 'machines' | 'programmes' | 'tests' | 'teeth' | 'eyes' | 'therapy' | 'counsel' | 'births' | 'rounds' | 'trips' | 'calls' | 'work' | 'mine' | 'bench' | 'start' | 'practice' | 'import' | 'reports' | 'store' | 'safety' | 'team' | 'activity' | 'messages' | 'package' | 'settings';
const paths: Record<Key, string> = { integrations: '/centre/integrations', library: '/centre/library', begin: '/centre/begin', says: '/centre/family-says', jobs: '/centre/jobs', leaving: '/centre/jobs/leaving', beds: '/centre/beds', results: '/centre/results', repeats: '/centre/repeats', collect: '/centre/collect', employers: '/centre/employers', theatre: '/centre/theatre', ambulances: '/centre/ambulances', firstHour: '/centre/first-hour', operations: '/centre/operations', goingHome: '/centre/going-home', afterCare: '/centre/after-care', stayBills: '/centre/stay-bills', labQuality: '/centre/lab-quality', labTrial: '/centre/lab-trial', claims: '/centre/claims', follow: '/centre/follow-ups', imaging: '/centre/imaging', home: '/centre', quality: '/centre/quality', counsel: '/centre/counsel', births: '/centre/births', rounds: '/centre/rounds', trips: '/centre/trips', calls: '/centre/calls', work: '/centre/work', mine: '/centre/mine', bench: '/centre/bench', start: '/centre/start', practice: '/centre/practice', import: '/centre/import', online: '/centre/online', queue: '/centre/queue', desk: '/centre/desk', diary: '/centre/diary', steps: '/centre/steps', talks: '/centre/talks', patients: '/centre/patients', scripts: '/centre/scripts', bills: '/centre/bills', income: '/centre/income', finance: '/centre/finance', share: '/centre/my-share', prices: '/centre/prices', shelf: '/centre/shelf', machines: '/centre/machines', reports: '/centre/reports', programmes: '/centre/programmes', tests: '/centre/tests', teeth: '/centre/teeth', eyes: '/centre/eyes', therapy: '/centre/therapy', store: '/centre/store', safety: '/centre/safety', team: '/centre/team', activity: '/centre/activity', messages: '/centre/messages', package: '/centre/package', settings: '/centre/settings' };

/** Long menus are read in groups. The order here is the order on the screen. */
const groups: MenuGroup<Key>[] = [
    { title: 'Daily work', keys: ['begin', 'home', 'queue', 'online', 'calls', 'diary', 'steps'] },
    { title: 'Care', keys: ['patients', 'follow', 'results', 'programmes', 'scripts', 'repeats', 'talks', 'says'] },
    { title: 'Hospital', keys: ['beds', 'firstHour', 'ambulances', 'theatre', 'operations', 'jobs', 'leaving', 'goingHome'] },
    { title: 'Tests and pictures', keys: ['tests', 'bench', 'imaging', 'collect', 'labTrial', 'labQuality'] },
    { title: 'Special care', keys: ['teeth', 'eyes', 'therapy', 'counsel', 'births', 'rounds', 'trips'] },
    { title: 'Money', keys: ['bills', 'claims', 'stayBills', 'afterCare', 'income', 'finance', 'share', 'prices', 'employers', 'reports'] },
    { title: 'Stock and store', keys: ['shelf', 'machines', 'store'] },
    { title: 'Staff and quality', keys: ['team', 'work', 'mine', 'practice', 'quality', 'safety', 'library', 'activity'] },
    { title: 'Set-up', keys: ['integrations', 'messages', 'package', 'desk', 'settings'] },
];

/** Nobody of HQ looks in without everybody here seeing it. */
function LookBar({ look }: { look: NonNullable<CentreFrame['support']> }) {
    const asked = look.state === 'asked';
    return (
        <section aria-label="HQ and your centre" className="mb-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#fff1cf] p-4">
            <span className="grid size-11 shrink-0 place-items-center rounded-2xl bg-warn text-ink"><Eye size={24} aria-hidden /></span>
            <div className="min-w-48 flex-1"><p className="font-head text-lg font-bold">{asked ? `${look.who} of HQ asks to look inside` : `${look.who} of HQ can look inside until ${look.until}`}</p><p>{look.areas.join(', ')}. Never at patient files.</p></div>
            {asked ? <Button onClick={() => router.visit('/centre/help')}>Answer</Button> : look.mayStop && <Button onClick={() => router.post(`/centre/help/looks/${look.id}/stop`)}>Stop it now</Button>}
        </section>
    );
}

/** On every page and on every paper: nobody may take a made-up patient for a real one. */
function PracticeBar() {
    return (
        <section aria-label="Practice" className="mb-4 flex flex-wrap items-center gap-3 rounded-3xl border-2 border-dashed border-ink bg-warn p-4 text-ink">
            <GraduationCap size={28} aria-hidden className="shrink-0" />
            <div className="min-w-48 flex-1"><p className="font-head text-lg font-bold">Practice. Nobody here is real</p><p>Nothing is sent. Never type a real patient here.</p></div>
            <Button quiet icon={LogOut} onClick={() => router.post('/practice/leave')}>Leave practice</Button>
        </section>
    );
}

/** Nobody may type a real patient before somebody has checked the doctor. */
function TryingBar() {
    return <section aria-label="Set-up" className="mb-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#e2f6ec] p-4"><Footprints aria-hidden className="shrink-0" /><p className="min-w-48 flex-1"><b className="font-head text-lg">You are setting up</b><span className="block">What you save here stays. Real patients come after our check.</span></p><Button quiet onClick={() => router.visit('/centre/begin')}>Your steps</Button></section>;
}

/** Only the owner sees it, until there is a yes or a no. */
function FreeBar({ until }: { until: string }) {
    return <section aria-label="Free days" className="mb-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#e2f6ec] p-4"><HandCoins aria-hidden className="shrink-0" /><p className="min-w-48 flex-1"><b className="font-head text-lg">Free until {day(until)}</b><span className="block">Without your yes there is no invoice. Look at the price when you have time.</span></p><Button quiet onClick={() => router.visit('/centre/begin')}>Look at it</Button></section>;
}

/** The frame for everyone who works in a centre. The menu shows only what the role may do. */
export function CentreShell({ at, title, frame, children, night = false }: { /** A page of the ward behind another menu. */ night?: boolean;  at: Key | 'help'; title: string; frame: CentreFrame; children: ReactNode }) {
    const whole: MenuItem<Key>[] = [
        ...(frame.trying || frame.freeUntil || at === 'begin' ? [{ key: 'begin', label: frame.trying ? 'Begin' : 'First days', icon: Footprints, area: 'money' } as const] : []),
        { key: 'home', label: 'My day', icon: Sun, area: 'centres' },
        ...(frame.can.queue ? [{ key: 'queue', label: 'Queue', icon: ListOrdered, area: 'support' } as const] : []),
        ...(frame.can.online ? [{ key: 'online', label: 'Online', icon: Video, area: 'money', count: frame.online } as const] : []),
        ...(frame.callsWait != null ? [{ key: 'calls', label: 'Calls', icon: Phone, area: 'support', count: frame.callsWait } as const] : []),
        ...(frame.can.diary ? [{ key: 'diary', label: 'Diary', icon: CalendarDays, area: 'control' } as const] : []),
        ...(frame.can.diary && frame.new.includes('own-steps') ? [{ key: 'steps', label: 'Steps', icon: Footprints, area: 'day' } as const] : []),
        ...(frame.beds != null ? [{ key: 'beds', label: 'Beds', icon: BedDouble, area: 'centres', count: frame.beds } as const] : []),
        ...(frame.can.patients ? [{ key: 'patients', label: 'Patients', icon: HeartPulse, area: 'store' } as const] : []),
        ...(frame.follow != null ? [{ key: 'follow', label: 'Follow-up', icon: ClipboardCheck, area: 'day', count: frame.follow } as const] : []),
        ...(frame.inbox != null ? [{ key: 'results', label: 'Results', icon: Inbox, area: 'store', count: frame.inbox } as const] : []),
        ...(frame.collect != null ? [{ key: 'collect', label: 'Home samples', icon: TestTubes, area: 'setup', count: frame.collect } as const] : []),
        ...(frame.lab != null ? [{ key: 'tests', label: 'Tests', icon: TestTubes, area: 'setup', count: frame.lab } as const] : []),
        ...(frame.bench != null ? [{ key: 'bench', label: 'Laboratory', icon: FlaskConical, area: 'money', count: frame.bench } as const] : []),
        ...(frame.labTrial != null ? [{ key: 'labTrial', label: 'Compare lab', icon: Scale, area: 'centres', count: frame.labTrial } as const] : []),
        ...(frame.labQuality != null ? [{ key: 'labQuality', label: 'Lab quality', icon: Microscope, area: 'control', count: frame.labQuality } as const] : []),
        ...(frame.imaging != null ? [{ key: 'imaging', label: 'Imaging', icon: ScanLine, area: 'control', count: frame.imaging } as const] : []),
        ...(frame.special.teeth != null ? [{ key: 'teeth', label: 'Teeth', icon: Smile, area: 'centres', count: frame.special.teeth } as const] : []),
        ...(frame.special.eyes != null ? [{ key: 'eyes', label: 'Eyes', icon: Glasses, area: 'setup', count: frame.special.eyes } as const] : []),
        ...(frame.special.counsel != null ? [{ key: 'counsel', label: 'Private talks', icon: LockKeyhole, area: 'support', count: frame.special.counsel } as const] : []),
        ...(frame.special.births != null ? [{ key: 'births', label: 'Mothers', icon: Baby, area: 'day', count: frame.special.births } as const] : []),
        ...(frame.special.rounds != null ? [{ key: 'rounds', label: 'Home visits', icon: MapPinned, area: 'control', count: frame.special.rounds } as const] : []),
        ...(frame.special.trips != null ? [{ key: 'trips', label: 'Emergencies', icon: Siren, area: 'store', count: frame.special.trips } as const] : []),
        ...(frame.special.therapy != null ? [{ key: 'therapy', label: 'Therapy', icon: Dumbbell, area: 'money', count: frame.special.therapy } as const] : []),
        ...(frame.overdue != null ? [{ key: 'programmes', label: 'Programmes', icon: CalendarHeart, area: 'support', count: frame.overdue } as const] : []),
        ...(frame.talks != null && !frame.practising ? [{ key: 'talks', label: 'Ask others', icon: MessagesSquare, area: 'support', count: frame.talks } as const] : []),
        ...(frame.afterCare != null ? [{ key: 'afterCare', label: 'After care', icon: HandCoins, area: 'money', count: frame.afterCare } as const] : []),
        ...(frame.stayBills != null ? [{ key: 'stayBills', label: 'Bills of stays', icon: ReceiptText, area: 'money', count: frame.stayBills } as const] : []),
        ...(frame.theatre != null ? [{ key: 'theatre', label: 'Theatre', icon: Slice, area: 'store', count: frame.theatre } as const] : []),
        ...(frame.jobs != null ? [{ key: 'jobs', label: 'Jobs', icon: ListChecks, area: 'day', count: frame.jobs } as const] : []),
        ...(frame.leaving != null ? [{ key: 'leaving', label: 'Leaving', icon: DoorOpen, area: 'centres', count: frame.leaving } as const] : []),
        ...(frame.goingHome != null ? [{ key: 'goingHome', label: 'Going home', icon: House, area: 'money', count: frame.goingHome } as const] : []),
        ...(frame.operations != null ? [{ key: 'operations', label: 'Operations', icon: ClipboardPenLine, area: 'control', count: frame.operations } as const] : []),
        ...(frame.firstHour != null ? [{ key: 'firstHour', label: 'First hour', icon: Timer, area: 'store', count: frame.firstHour } as const] : []),
        ...(frame.ambulances != null ? [{ key: 'ambulances', label: 'Ambulances', icon: Ambulance, area: 'store', count: frame.ambulances } as const] : []),
        ...(frame.employers != null ? [{ key: 'employers', label: 'Employers', icon: Building2, area: 'centres', count: frame.employers } as const] : []),
        ...(frame.can.scripts ? [{ key: 'scripts', label: 'Prescriptions', icon: PillIcon, area: 'money', count: frame.asks } as const] : []),
        ...(frame.repeats != null ? [{ key: 'repeats', label: 'Repeats', icon: Repeat, area: 'day', count: frame.repeats } as const] : []),
        ...(frame.can.bills ? [{ key: 'bills', label: 'Bills', icon: ReceiptText, area: 'day', count: frame.owed ?? 0 } as const] : []),
        ...(frame.claims != null ? [{ key: 'claims', label: 'Claims', icon: FileCheck2, area: 'support', count: frame.claims } as const] : []),
        ...(frame.can.income ? [{ key: 'income', label: 'Income', icon: TrendingUp, area: 'centres' } as const] : []),
        ...(frame.finance != null ? [{ key: 'finance', label: 'Finance', icon: Landmark, area: 'money', count: frame.finance } as const] : []),
        ...(frame.myShare != null ? [{ key: 'share', label: 'My share', icon: HandCoins, area: 'day', count: frame.myShare } as const] : []),
        ...(frame.can.reports && frame.new.includes('reports') ? [{ key: 'reports', label: 'Reports', icon: ChartColumn, area: 'support' } as const] : []),
        ...(frame.can.library && frame.new.includes('library') && !frame.practising ? [{ key: 'library', label: 'Library', icon: LibraryBig, area: 'centres' } as const] : []),
        { key: 'prices', label: 'Prices', icon: Wallet, area: 'money' },
        ...(frame.shelf != null ? [{ key: 'shelf', label: 'Shelf', icon: Boxes, area: 'centres', count: frame.shelf } as const] : []),
        ...(frame.machines != null ? [{ key: 'machines', label: 'Machines', icon: Wrench, area: 'money', count: frame.machines } as const] : []),
        ...(frame.can.store ? [{ key: 'store', label: 'Store', icon: Store, area: 'store' } as const] : []),
        ...(frame.can.register && frame.new.includes('desk-offline') ? [{ key: 'desk', label: 'Without internet', icon: WifiOff, area: 'support' } as const] : []),
        ...(frame.new.includes('practice') ? [{ key: 'practice', label: 'Practice', icon: GraduationCap, area: 'day' } as const] : []),
        ...(frame.practising ? [] : [{ key: 'safety', label: 'Safety', icon: ShieldCheck, area: 'control', count: frame.safety } as const]),
        ...(frame.says != null ? [{ key: 'says', label: 'Families', icon: MessageCircleHeart, area: 'support', count: frame.says } as const] : []),
        ...(frame.quality != null ? [{ key: 'quality', label: 'Quality', icon: Sparkles, area: 'money', count: frame.quality } as const] : []),
        ...(frame.leaveAsks != null ? [{ key: 'work', label: 'People', icon: Palmtree, area: 'money', count: frame.leaveAsks } as const] : []),
        ...(frame.new.includes('staff') && !frame.practising ? [{ key: 'mine', label: 'My work', icon: BadgeCheck, area: 'day' } as const] : []),
        ...(frame.can.team ? [{ key: 'team', label: 'Team', icon: Users, area: 'support' } as const] : []),
        ...(frame.can.activity ? [{ key: 'activity', label: 'Activity', icon: History, area: 'control' } as const] : []),
        ...(frame.can.messages ? [{ key: 'messages', label: 'Messages', icon: MessageSquareText, area: 'support' } as const] : []),
        ...(frame.can.package && !frame.can.connect ? [{ key: 'package', label: 'Package', icon: Package, area: 'setup' } as const] : []),
        ...(frame.can.connect ? [{ key: 'integrations', label: 'Integrations', icon: PlugZap, area: 'day' } as const, { key: 'settings', label: 'Settings', icon: Settings, area: 'setup' } as const] : []),
    ];
    // Before our check only the set-up is open.
    const menu = frame.trying ? whole.filter((m) => ['begin', 'prices', 'bills', 'diary', 'activity'].includes(m.key)) : whole;
    useNightPage((at === 'beds' || night) && frame.new.includes('ward-ease'));
    return (
        <Shell ask="centre" brand={frame.centre.name} look={frame.look} menu={menu} groups={groups} at={at as Key} go={(k) => router.visit(paths[k])} title={title} under={frame.me.roles.join(', ')} place={frame.centre.name} person={frame.me.name} help={answers.centre} askAt="/centre/help">
            {frame.support && !(at === 'help' && frame.support.state === 'asked') && <LookBar look={frame.support} />}
            {frame.practising && <PracticeBar />}
            {!frame.practising && !frame.trying && <DeskBar frame={frame} />}
            {frame.trying && at !== 'begin' && <TryingBar />}
            {frame.freeUntil && at === 'home' && <FreeBar until={frame.freeUntil} />}
            <Notice message={useMessage()} />
            {children}
        </Shell>
    );
}
