import { hospitalButton } from '@bwm/domain/hospital-app';
import { say, t } from '@bwm/domain/words';
import type { Relation } from '@bwm/api';
import { areas } from '@bwm/design';
import { AskedBar, Button, Flower, IconBox, Panel, Screen, T, Tiles, shortDay, useLoad , LanguageChoice } from '@bwm/mobile';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { Hospital, Pill, HeartPulse, Luggage, Bone, UtensilsCrossed, Baby, CalendarHeart, HandHeart, CalendarCheck, CalendarDays, CalendarPlus, ReceiptText, Siren, FileText, ListChecks, Pencil, Plus, TestTubes, Users, UserPlus } from '@bwm/mobile/icons';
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
        <Screen under={t`Your care`} title={me ? t`Hello, ${me.name.split(' ')[0]}` : t`Hello`} busy={busy} again={again} message={message ?? (added ? { kind: 'done', title: t`${added} is added`, text: t`You can add another person at any time.` } : saved ? { kind: 'done', title: t`${saved} is saved`, text: t`The correction is in your history.` } : null)}>
            {data && (
                <>
                    {!!data.asked && <AskedBar n={data.asked} />}
                    {data.hospital && <Button quiet={data.hospital.now !== 'inside' && data.hospital.open === 0 && data.hospital.answers === 0} icon={Hospital} label={hospitalButton(data.hospital)} onPress={() => router.navigate('/my-hospital')} />}
                    {!data.hospital && !!data.medicineLists && <Button icon={Pill} label={t`My medicines from the hospital`} onPress={() => router.navigate('/stay-medicines')} />}
                    {!data.hospital && data.goingHome != null && <Button quiet={data.goingHome === 0} icon={HeartPulse} label={t`My page for home`} onPress={() => router.navigate('/going-home')} />}
                    {!data.hospital && data.hospitalDay != null && <Button icon={HeartPulse} label={t`My day in hospital`} onPress={() => router.navigate('/hospital-day')} />}
                    {!data.hospital && data.inside != null && <Button quiet={data.inside > 0} icon={UserPlus} label={data.inside === 0 ? t`Who may be told that you are in hospital?` : t`Your family gets news from the hospital`} onPress={() => router.navigate('/family-news')} />}
                    {!data.hospital && data.says != null && <Button quiet={data.says === 0} icon={HeartPulse} label={data.says > 0 ? t`The centre has answered you` : t`Tell us how it was`} onPress={() => router.navigate('/says')} />}
                    {!data.hospital && data.stayNow && <Button quiet icon={ReceiptText} label={t`What the stay in hospital costs until now`} onPress={() => router.navigate('/stay')} />}
                    {!data.hospital && data.operation != null && <Button quiet={data.operation === 0} icon={UtensilsCrossed} label={data.operation > 0 ? t`Read and answer before the operation, and see until when to eat` : t`You are ready for the operation. See until when to eat`} onPress={() => router.navigate('/operation')} />}
                    {!data.hospital && data.stay != null && <Button quiet={data.stay === 0} icon={Luggage} label={data.stay > 0 ? t`Prepare at home for your stay` : t`You are ready for your stay`} onPress={() => router.navigate('/stay')} />}
                    {!!data.money && <Button icon={ReceiptText} label={data.money === 1 ? t`1 bill waits for you` : t`${data.money} bills wait for you`} onPress={() => router.navigate('/money')} />}
                    {!!data.results && <Button icon={TestTubes} label={data.results === 1 ? t`1 new result` : t`${data.results} new results`} onPress={() => router.navigate('/results')} />}
                    <Panel>
                        <T look="title">{next ? `${shortDay(next.day)}, ${next.time}` : people.length ? t`Need a doctor?` : t`Tell us who you are`}</T>
                        <T style={{ fontSize: 18 }}>{next ? t`${next.who} sees ${next.staff} at ${next.centre}.` : people.length ? t`Choose a free time for you or your family. No phone call.` : t`It takes less than a minute.`}</T>
                        {next ? <Button icon={CalendarCheck} label={t`Open this visit`} onPress={() => router.navigate({ pathname: '/visit', params: { link: next.link, id: next.id } })} /> : people.length ? <Button icon={CalendarPlus} label={t`Book a visit`} onPress={() => router.navigate('/places')} /> : <Button icon={Plus} label={t`Start`} onPress={() => router.navigate('/add')} />}
                        <Flower value={String(people.length)} caption={people.length === 1 ? t`person` : t`people`} petals={(Object.keys(relations) as Relation[]).map((r) => ({ icon: relations[r].icon, area: relations[r].area, label: say(relations[r].title), done: people.some((p) => p.relation === r) }))} />
                    </Panel>
                    <Tiles tiles={[
                        { area: 'centres', icon: Users, value: String(people.length), label: t`People`, note: t`Under your number` },
                        { area: 'support', icon: Baby, value: String(people.filter((p) => p.age < 18).length), label: t`Children`, note: t`You decide for them` },
                        { area: 'store', icon: CalendarDays, value: String(data.next.length), label: t`Visits`, note: data.next.length ? t`Coming up` : t`None booked` },
                        { area: 'control', icon: FileText, value: String(data.records ?? 0), label: t`In your passport`, note: data.records ? t`Written by you` : t`Add medicines` },
                    ]} />
                    {people.map((p) => (
                        <Pressable key={p.id} accessibilityRole="button" accessibilityLabel={t`Correct ${p.name}`} onPress={() => router.navigate({ pathname: '/add', params: { id: p.id } })} style={{ flexDirection: 'row', alignItems: 'center', gap: 14, padding: 14, borderRadius: 24, backgroundColor: areas[relations[p.relation].area].tint }}>
                            <IconBox icon={relations[p.relation].icon} area={relations[p.relation].area} />
                            <View style={{ flex: 1 }}><T look="head">{p.name}</T><T>{say(relations[p.relation].title)}, {p.age} {p.age === 1 ? t`year` : t`years`}</T></View>
                            <Pencil size={20} color={areas[relations[p.relation].area].base} />
                        </Pressable>
                    ))}
                    {people.length > 0 && <Button quiet icon={CalendarHeart} label={t`What comes next`} onPress={() => router.navigate('/next')} />}
                    {data.implants != null && <Button quiet icon={Bone} label={t`What I carry in my body`} onPress={() => router.navigate('/implants')} />}
                    {data.cards != null && people.length > 0 && <Button quiet icon={Siren} label={data.cards > 0 ? t`Emergency card` : t`Make an emergency card`} onPress={() => router.navigate('/emergency')} />}
                    {data.money === 0 && <Button quiet icon={ReceiptText} label={t`My bills`} onPress={() => router.navigate('/money')} />}
                    {data.results === 0 && <Button quiet icon={TestTubes} label={t`My results`} onPress={() => router.navigate('/results')} />}
                    {people.length > 0 && <Button quiet icon={ListChecks} label={t`My treatment`} onPress={() => router.navigate('/treatment')} />}
                    <Button quiet icon={HandHeart} label={t`Help at home`} onPress={() => router.navigate('/home-care')} />
                    {people.length > 0 && <Button quiet icon={Plus} label={t`Add a person`} onPress={() => router.navigate('/add')} />}
                    <LanguageChoice />
                </>
            )}
            {!data && message && <Button label={t`Try again`} onPress={() => void again()} />}
        </Screen>
    );
}
