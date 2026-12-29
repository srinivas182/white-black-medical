import { bellFirst, boardHead, needOrder, type DayBoard, type DayPerson } from '@bwm/domain/hospital-day';
import { router } from '@inertiajs/react';
import { HandHeart, MessageCircleQuestion, Timer, UserRoundX, UsersRound, Utensils } from 'lucide-react';
import { useState } from 'react';
import { BedTabs, FreshLine } from '@/kit/beds';
import { NotTheAlarm } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { NeedCard } from '@/kit/needs';
import type { CentreFrame } from '@/kit/page';
import { Chips, small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';
import { useLive } from '@/kit/useLive';

/** What patients need and ask, for the ward. */
export default function PatientDay({ board: b, ...frame }: CentreFrame & { board: DayBoard }) {
    const { stale } = useLive('board', b, 15);
    const mine = b.people.filter((p) => p.nurse?.id === b.me);
    const [who, setWho] = useState<'mine' | 'all'>(mine.length ? 'mine' : 'all');
    // Nobody looks after them: then they are everybody's.
    const people = who === 'mine' ? b.people.filter((p) => p.nurse === null || p.nurse.id === b.me) : b.people;
    const by = new Map(people.map((p) => [p.id, p]));
    const needs = b.needs.filter((n) => by.has(n.stay));
    const open = needOrder(needs);
    const asks = people.reduce((n, p) => n + p.questions, 0);
    const head = boardHead(needs, asks);
    const hungry = people.filter((p) => !p.chosen).length;
    const series = [{ name: 'Wishes', values: b.chart.asked }];
    const rows = [...people].sort((x, y) => y.questions - x.questions || Number(x.chosen) - Number(y.chosen));
    return (
        <CentreShell at="beds" title="Wishes and questions" frame={frame}>
            <BedTabs at="day" medicines={!!frame.can.stayMedicines && frame.new.includes('stay-medicines')} can={{ ask: false, setup: false }} shift={!!frame.can.wardShift} round={!!frame.can.round && frame.new.includes('ward-round')} kitchen={!!frame.can.meals} />
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p><FreshLine at={b.at} stale={stale} /></section>
            <Tiles tiles={[
                { area: 'support', icon: HandHeart, value: String(open.length), label: 'Open wishes', note: `${open.filter((n) => bellFirst(n.kind)).length} with pain or worse` }, { area: 'control', icon: MessageCircleQuestion, value: String(asks), label: 'Questions for the round' },
                { area: 'day', icon: Timer, value: b.middle === null ? 'None' : `${b.middle} min`, label: 'Until somebody comes', note: 'Usual, 7 days' }, { area: 'money', icon: Utensils, value: b.next ? String(hungry) : 'No menu', label: 'Have not chosen', note: b.next ? `${b.next.name}, ${b.next.at}` : 'The hospital has written none' },
            ]} />
            <div className="mt-4"><Chips label="Whose wishes?" options={[['mine', 'My people, and those without a nurse'], ['all', `Everybody (${b.people.length}), ${needOrder(b.needs).length} open`]] as ['mine' | 'all', string][]} value={who} onPick={setWho} /></div>
            <Card area="support" title="What patients need" note="Pain and feeling worse first, then the oldest. The patient reads your answer" className="mt-4">
                {open.length === 0 ? <p>Nobody needs anything now.</p> : <ul className="grid gap-3 lg:grid-cols-2 xl:grid-cols-3">{open.map((n) => <NeedCard key={n.id} n={n} stay={n.stay} name={by.get(n.stay)!.name} place={by.get(n.stay)!.place} eats={by.get(n.stay)!.eats} />)}</ul>}
                <p className="mt-3 text-mute">Patients read on every page that this is not the bell. Somebody without a phone needs you too.</p>
            </Card>
            <Card area="centres" title="People" className="mt-4">
                <List rows={rows} id={(p) => p.id} caption="People on the ward" empty="Nobody has a bed now." columns={[
                    { title: 'Patient', cell: (p: DayPerson) => <span><b className="font-head text-lg break-words">{p.name}</b><span className="block text-mute">{p.place ?? 'No bed'}</span></span> },
                    { title: 'Nurse', cell: (p) => p.nurse === null ? <Pill area="store" icon={UserRoundX}>Nobody</Pill> : p.nurse.id === b.me ? 'You' : p.nurse.name },
                    { title: 'Questions', cell: (p) => p.questions ? <b>{p.questions}</b> : <span className="text-mute">None</span> },
                    { title: b.next?.name ?? 'Meal', cell: (p) => !p.eats ? <Pill area="store">Nothing to eat</Pill> : !b.next ? <span className="text-mute">No menu</span> : p.chosen ? 'Chosen' : <b>Not chosen</b> },
                    { title: '', right: true, cell: (p) => <Button quiet className={small} aria-label={`Open the day of ${p.name}`} onClick={() => router.visit(`/centre/stays/${p.id}/day`)}>Open</Button> },
                ]} />
                {b.elsewhere > 0 && <p className="mt-3 flex items-center gap-2 text-mute"><UsersRound size={20} aria-hidden />{b.elsewhere === 1 ? 'One person lies' : `${b.elsewhere} people lie`} on other wards. You work here now.</p>}
            </Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="Wishes each hour" note="The last 12 hours, all of the ward" first="Hour" labels={b.chart.labels} series={series}><ColumnChart label="Wishes each hour" labels={b.chart.labels} series={series} /></ChartCard>
                <div className="grid gap-4"><NotTheAlarm />{b.can.menu && <Card area="money" title="Menu" note="Written by your hospital"><Button quiet icon={Utensils} className="max-sm:w-full" onClick={() => router.visit('/centre/beds/menu')}>{b.menu ? 'Change the menu' : 'Write the menu'}</Button></Card>}</div>
            </div>
        </CentreShell>
    );
}
