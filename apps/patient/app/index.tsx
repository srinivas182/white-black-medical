import type { Relation } from '@bwm/api';
import { areas } from '@bwm/design';
import { Button, Flower, IconBox, Panel, Screen, T, Tiles, useLoad } from '@bwm/mobile';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { Baby, CalendarDays, FileText, Pencil, Plus, Users } from '@bwm/mobile/icons';
import { Pressable, View } from 'react-native';
import { relations } from '../relations';

export default function Home() {
    const { data, message, busy, again } = useLoad((api) => api.people());
    const { added, saved } = useLocalSearchParams<{ added?: string; saved?: string }>();
    const router = useRouter();
    const people = data?.people ?? [];
    const me = people.find((p) => p.relation === 'self');
    return (
        <Screen under="Your care" title={me ? `Hello, ${me.name.split(' ')[0]}` : 'Hello'} busy={busy} again={again} message={message ?? (added ? { kind: 'done', title: `${added} is added`, text: 'You can add another person at any time.' } : saved ? { kind: 'done', title: `${saved} is saved`, text: 'The correction is in your history.' } : null)}>
            {data && (
                <>
                    <Panel>
                        <T look="title">{people.length ? 'Your family, one number' : 'Tell us who you are'}</T>
                        <T style={{ fontSize: 18 }}>{people.length ? 'Booking and records come to this app next.' : 'It takes less than a minute.'}</T>
                        <Button icon={Plus} label={people.length ? 'Add a person' : 'Start'} onPress={() => router.navigate('/add')} />
                        <Flower value={String(people.length)} caption={people.length === 1 ? 'person' : 'people'} petals={(Object.keys(relations) as Relation[]).map((r) => ({ icon: relations[r].icon, area: relations[r].area, label: relations[r].title, done: people.some((p) => p.relation === r) }))} />
                    </Panel>
                    <Tiles tiles={[
                        { area: 'centres', icon: Users, value: String(people.length), label: 'People', note: 'Under your number' },
                        { area: 'support', icon: Baby, value: String(people.filter((p) => p.age < 18).length), label: 'Children', note: 'You decide for them' },
                        { area: 'store', icon: CalendarDays, value: '0', label: 'Visits', note: 'Opens in sprint 4' },
                        { area: 'control', icon: FileText, value: '0', label: 'Records', note: 'Open in sprint 5' },
                    ]} />
                    {people.map((p) => (
                        <Pressable key={p.id} accessibilityRole="button" accessibilityLabel={`Correct ${p.name}`} onPress={() => router.navigate({ pathname: '/add', params: { id: p.id } })} style={{ flexDirection: 'row', alignItems: 'center', gap: 14, padding: 14, borderRadius: 24, backgroundColor: areas[relations[p.relation].area].tint }}>
                            <IconBox icon={relations[p.relation].icon} area={relations[p.relation].area} />
                            <View style={{ flex: 1 }}><T look="head">{p.name}</T><T>{relations[p.relation].title}, {p.age} {p.age === 1 ? 'year' : 'years'}</T></View>
                            <Pencil size={20} color={areas[relations[p.relation].area].base} />
                        </Pressable>
                    ))}
                </>
            )}
            {!data && message && <Button label="Try again" onPress={() => void again()} />}
        </Screen>
    );
}
