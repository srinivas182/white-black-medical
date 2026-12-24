import type { Message } from '@bwm/api';
import { addDays } from '@bwm/domain/visit';
import { BarList, Button, Card, Columns, DayStrip, Panel, Screen, T, Tiles, useLoad } from '@bwm/mobile';
import { CalendarPlus, Clock, Hourglass, Stethoscope, UserX } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';
import { day as dayText } from '../patient-words';
import { VisitRow } from '../visit-parts';
import { useRefused, useWork } from '../work';

export default function Diary() {
    const { day } = useLocalSearchParams<{ day?: string }>();
    return <Day key={day ?? ''} asked={day} />;
}

function Day({ asked }: { asked?: string }) {
    const { place, home } = useWork();
    const router = useRouter();
    const { data, message, busy, again } = useLoad((api) => api.diary(place.id, asked), useRefused());
    const [mine, setMine] = useState(true);
    const go = (day: string) => router.setParams({ day });
    const n = data?.numbers;
    // A doctor opens the app to see the own patients first.
    const own = data?.people.some((p) => p.id === home.me.id) && data.people.length > 1;
    const shown = data?.visits.filter((v) => !own || !mine || v.personId === home.me.id) ?? [];
    const empty: Message | null = data && !data.hasHours ? { kind: 'stopped', title: 'No working hours yet', text: 'The owner or practice manager sets them on the website: Diary, Hours and rooms.' } : null;
    return (
        <Screen under={place.name} title="Diary" message={message ?? empty} busy={busy} again={again}>
            {data && n && (
                <>
                    <Panel>
                        <T look="title">{data.day === data.today ? 'Today' : dayText(data.day)}</T>
                        <T style={{ fontSize: 18 }}>{n.visits === 0 ? 'Nothing is booked.' : `${n.visits} ${n.visits === 1 ? 'visit' : 'visits'}, ${n.done} done.`}</T>
                        {home.can.book && <Button icon={CalendarPlus} label="Book a visit" onPress={() => router.push('/patients')} />}
                    </Panel>
                    <DayStrip area="control" on={data.day} days={data.week.map((d) => ({ ...d, label: `${dayText(d.day)}, ${d.count} visits` }))} onDay={go} onWeek={(by) => go(addDays(data.day, by))} />
                    {own && <Button quiet label={mine ? 'Show everybody' : 'Show only my visits'} onPress={() => setMine(!mine)} />}
                    <View style={{ gap: 10 }}>
                        {shown.length === 0 && <T>{own && mine && data.visits.length > 0 ? 'You have no visits on this day. Others do.' : 'Nothing is booked on this day.'}</T>}
                        {shown.map((v) => <VisitRow key={v.id} visit={v} />)}
                    </View>
                    <Tiles tiles={[
                        { area: 'day', icon: Hourglass, value: String(n.waiting), label: 'Waiting now', note: n.wait === null ? 'No waits measured yet' : `${n.wait} min on average` },
                        { area: 'money', icon: Clock, value: String(n.free), label: 'Free times', note: 'Of 15 minutes' },
                        { area: 'support', icon: Stethoscope, value: `${n.done} of ${n.visits}`, label: 'Visits done' },
                        { area: 'store', icon: UserX, value: String(n.missed), label: 'Did not come', note: 'This week' },
                    ]} />
                    <Card title="Visits" note="Per day, this week"><Columns labels={data.week.map((d) => d.name)} values={data.week.map((d) => d.count)} name="visits" /></Card>
                    {data.full.length > 0 && <Card title="How full is this day?" note="Booked part of the working hours"><BarList rows={data.full} max={100} format={(v) => `${v}%`} /></Card>}
                </>
            )}
        </Screen>
    );
}
