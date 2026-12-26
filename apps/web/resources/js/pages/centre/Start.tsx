import type { Guide, GuideStep } from '@bwm/domain/start';
import { router } from '@inertiajs/react';
import { CalendarDays, Check, Clock, FileUp, Footprints, GraduationCap, HeartPulse, MessageSquareText, ReceiptText, Smile, Users, Wallet, type LucideIcon } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { Flower } from '@/kit/Flower';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, IconBox, Pill } from '@/kit/ui';

const icons: Record<string, LucideIcon> = { team: Users, prices: Wallet, address: ReceiptText, hours: Clock, messages: MessageSquareText, practice: GraduationCap, patients: FileUp, visit: CalendarDays, seen: HeartPulse };
const go = (s: GuideStep, frame: CentreFrame) => router.visit(s.key === 'patients' && !frame.new.includes('import') ? '/centre/patients?new=1' : s.key === 'practice' && !frame.new.includes('practice') ? '/centre' : s.path);

export default function Start({ guide: g, ...frame }: CentreFrame & { guide: Guide }) {
    const now = g.steps.findIndex((s) => s === g.next || s.key === g.next?.key);
    return (
        <CentreShell at="start" title="Setup guide" frame={frame}>
            <section className="hero grid items-center gap-5 rounded-3xl p-5 lg:grid-cols-[1fr_16rem] lg:p-7">
                <div><h2 className="text-3xl">{g.next ? g.next.title : 'Your centre is ready'}</h2><p className="mt-1 text-lg">{g.next ? g.next.why : 'You have seen your first patient. From now on My day shows what is next.'}</p>
                    {g.next && <Button icon={icons[g.next.key] ?? Footprints} className="mt-4 min-h-14 max-sm:w-full" onClick={() => go(g.next!, frame)}>{g.next.button}</Button>}</div>
                <Flower className="mx-auto w-48 lg:w-full" petals={g.steps.map((s) => ({ icon: icons[s.key] ?? Check, label: s.title, area: s.area, done: s.done || s.skipped }))} now={now} value={`${g.done} of ${g.of}`} caption="steps are done" />
            </section>
            <Tiles tiles={[
                { area: 'money', icon: Check, value: `${g.done} of ${g.of}`, label: 'Steps done' }, { area: 'day', icon: Footprints, value: String(g.of - g.done), label: 'Still to do' },
                { area: 'centres', icon: CalendarDays, value: g.days === 0 ? 'Today' : `${g.days} ${g.days === 1 ? 'day' : 'days'}`, label: 'Since you opened', note: day(g.opened) }, { area: 'store', icon: Smile, value: g.hours === null ? 'Not yet' : g.hours < 48 ? `${g.hours} h` : `${Math.round(g.hours / 24)} days`, label: 'To the first patient', note: 'The aim is one day' },
            ]} />
            <Card title="All steps" note="We look what is there. You never have to tick a box" className="mt-4">
                <ol className="grid gap-3 lg:grid-cols-2">{g.steps.map((s, i) => (
                    <li key={s.key} data-area={s.area} aria-current={i === now ? 'step' : undefined} className={`flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] p-3.5 ${i === now ? 'border-k bg-k-tint' : 'border-line'}`}>
                        {s.done ? <span className="grid size-11 shrink-0 place-items-center rounded-2xl bg-[#e2f5ec] text-[#0b6b45]"><Check size={24} aria-hidden /></span> : <IconBox icon={icons[s.key] ?? Check} area={s.area} />}
                        <div className="min-w-40 flex-1"><b className="font-head text-lg break-words">{i + 1}. {s.title}</b><p className="text-mute">{s.why}</p></div>
                        {s.done ? <Pill area="money">Done</Pill> : (
                            <span className="flex flex-wrap gap-2">{!s.skipped && <Button quiet={i !== now} className={small} aria-label={`${s.button}: ${s.title}`} onClick={() => go(s, frame)}>{s.button}</Button>}
                                {s.skip && <Button quiet className={small} aria-label={`${s.skipped ? 'Put back' : 'Not now'}: ${s.title}`} onClick={() => router.post(`/centre/start/${s.key}`, { skip: !s.skipped }, { preserveScroll: true })}>{s.skipped ? 'Put back' : 'Not now'}</Button>}</span>
                        )}
                    </li>))}</ol>
                <p className="mt-4 text-mute">Our support sees which step you have reached, so they can call and help. They see nothing of your patients.</p>
            </Card>
        </CentreShell>
    );
}
