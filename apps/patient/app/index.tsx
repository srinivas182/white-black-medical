import type { Relation } from '@bwm/api';
import { areas } from '@bwm/design';
import { AskedBar, Button, Flower, IconBox, Panel, Screen, T, Tiles, shortDay, useLoad } from '@bwm/mobile';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { Baby, CalendarHeart, HandHeart, CalendarCheck, CalendarDays, CalendarPlus, FileText, ListChecks, Pencil, Plus, Users } from '@bwm/mobile/icons';
import { Pressable, View } from 'react-native';
import { relations } from '../relations';

export default function Home() {
    const { data, message, busy, again } = useLoad(async (api) => { const [family, visits] = await Promise.all([api.people(), api.myVisits()]); return { ...family, next: visits.next }; });
    const next = data?.next[0];
    const { added, saved } = useLocalSearchParams<{ added?: string; saved?: string }>();
    const router = useRouter();
    const people = data?.people ?? [];
    const me = people.find((p) => p.relation === 'self');
    return (
        <Screen under="Your care" title={me ? `Hello, ${me.name.split(' ')[0]}` : 'Hello'} busy={busy} again={again} message={message ?? (added ? { kind: 'done', title: `${added} is added`, text: 'You can add another person at any time.' } : saved ? { kind: 'done', title: `${saved} is saved`, text: 'The correction is in your history.' } : null)}>
            {data && (
                <>
                    {!!data.asked && <AskedBar n={data.asked} />}
                    <Panel>
                        <T look="title">{next ? `${shortDay(next.day)}, ${next.time}` : people.length ? 'Need a doctor?' : 'Tell us who you are'}</T>
                        <T style={{ fontSize: 18 }}>{next ? `${next.who} sees ${next.staff} at ${next.centre}.` : people.length ? 'Choose a free time for you or your family. No phone call.' : 'It takes less than a minute.'}</T>
                        {next ? <Button icon={CalendarCheck} label="Open this visit" onPress={() => router.navigate({ pathname: '/visit', params: { link: next.link, id: next.id } })} /> : people.length ? <Button icon={CalendarPlus} label="Book a visit" onPress={() => router.navigate('/places')} /> : <Button icon={Plus} label="Start" onPress={() => router.navigate('/add')} />}
                        <Flower value={String(people.length)} caption={people.length === 1 ? 'person' : 'people'} petals={(Object.keys(relations) as Relation[]).map((r) => ({ icon: relations[r].icon, area: relations[r].area, label: relations[r].title, done: people.some((p) => p.relation === r) }))} />
                    </Panel>
                    <Tiles tiles={[
                        { area: 'centres', icon: Users, value: String(people.length), label: 'People', note: 'Under your number' },
                        { area: 'support', icon: Baby, value: String(people.filter((p) => p.age < 18).length), label: 'Children', note: 'You decide for them' },
                        { area: 'store', icon: CalendarDays, value: String(data.next.length), label: 'Visits', note: data.next.length ? 'Coming up' : 'None booked' },
                        { area: 'control', icon: FileText, value: String(data.records ?? 0), label: 'In your passport', note: data.records ? 'Written by you' : 'Add medicines' },
                    ]} />
                    {people.map((p) => (
                        <Pressable key={p.id} accessibilityRole="button" accessibilityLabel={`Correct ${p.name}`} onPress={() => router.navigate({ pathname: '/add', params: { id: p.id } })} style={{ flexDirection: 'row', alignItems: 'center', gap: 14, padding: 14, borderRadius: 24, backgroundColor: areas[relations[p.relation].area].tint }}>
                            <IconBox icon={relations[p.relation].icon} area={relations[p.relation].area} />
                            <View style={{ flex: 1 }}><T look="head">{p.name}</T><T>{relations[p.relation].title}, {p.age} {p.age === 1 ? 'year' : 'years'}</T></View>
                            <Pencil size={20} color={areas[relations[p.relation].area].base} />
                        </Pressable>
                    ))}
                    {people.length > 0 && <Button quiet icon={CalendarHeart} label="What comes next" onPress={() => router.navigate('/next')} />}
                    {people.length > 0 && <Button quiet icon={ListChecks} label="My treatment" onPress={() => router.navigate('/treatment')} />}
                    <Button quiet icon={HandHeart} label="Help at home" onPress={() => router.navigate('/home-care')} />
                    {people.length > 0 && <Button quiet icon={Plus} label="Add a person" onPress={() => router.navigate('/add')} />}
                </>
            )}
            {!data && message && <Button label="Try again" onPress={() => void again()} />}
        </Screen>
    );
}
