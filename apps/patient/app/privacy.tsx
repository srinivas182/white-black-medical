import { say as sayIt, t } from '@bwm/domain/words';
import { ApiError, type Api, type Message, type Privacy } from '@bwm/api';
import { areas, ink, type Area } from '@bwm/design';
import { Button, Card, Flower, IconBox, Panel, Screen, T, Tiles, useLoad, useSession } from '@bwm/mobile';
import { useRouter } from 'expo-router';
import { Bell, Check, History, LogOut, Megaphone, NotebookPen, PieChart, ShieldCheck, Smartphone, Square, SquareCheckBig, X, type LucideIcon } from '@bwm/mobile/icons';
import { MyAccount } from '@bwm/mobile/account';
import { useState } from 'react';
import { Pressable, View } from 'react-native';
import config from '../app.json';

const look: Record<string, { icon: LucideIcon; area: Area }> = { reminders: { icon: Bell, area: 'centres' }, ai_notes: { icon: NotebookPen, area: 'control' }, reports: { icon: PieChart, area: 'setup' }, news: { icon: Megaphone, area: 'store' } };
const shown = (key: string) => look[key] ?? { icon: ShieldCheck, area: 'money' as const };

function Say({ yes, on, label, area, onPress }: { yes: boolean; on: boolean; label: string; area: Area; onPress: () => void }) {
    const Icon = yes ? Check : X;
    const colour = on ? '#fff' : ink.text;
    return (
        <Pressable accessibilityRole="button" accessibilityLabel={label} accessibilityState={{ selected: on }} onPress={onPress} style={({ pressed }) => ({ flex: 1, minHeight: 50, borderRadius: 17, borderWidth: 2, flexDirection: 'row', gap: 7, alignItems: 'center', justifyContent: 'center', borderColor: on ? areas[area].base : ink.line, backgroundColor: on ? areas[area].base : '#fff', opacity: pressed ? 0.6 : 1 })}>
            <Icon size={20} color={colour} /><T look="head" style={{ color: colour }}>{yes ? t`Yes` : t`No`}</T>
        </Pressable>
    );
}

export default function PrivacyScreen() {
    const { api, signOut } = useSession();
    const { data, setData, message: loading, busy, again } = useLoad((a) => a.privacy());
    const [id, setId] = useState<string | null>(null);
    const [agreed, setAgreed] = useState(false);
    const [message, setMessage] = useState<Message | null>(null);
    const router = useRouter();
    const person = data?.people.find((p) => p.id === id) ?? data?.people[0];

    const step = async (work: (a: Api) => Promise<Privacy>, title: string, text: string) => {
        try { setData(await work(api)); setMessage({ kind: 'done', title, text }); } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else setMessage(e.shown);
        }
    };
    const all = data ? data.people.flatMap((p) => data.questions.map((q) => p.answers[q.key])) : [];
    const count = (a: string) => String(all.filter((x) => x === a).length);

    return (
        <Screen under={t`You decide`} title={t`Privacy`} message={message ?? loading} busy={busy} again={again}>
            {data && !person && <Card title={t`First tell us who you are`} note={t`Then you can answer the questions.`}><Button label={t`Start`} onPress={() => router.navigate('/add')} /></Card>}
            {!busy && !person && <MyAccount app="patient" version={config.expo.version} say={setMessage} />}
            {data && person && (
                <>
                    <Panel>
                        <T look="title">{count('open') === '0' ? t`Everything is answered` : t`${count('open')} ${count('open') === '1' ? t`question` : t`questions`} for you`}</T>
                        <T style={{ fontSize: 18 }}>{t`A no is fine. Your care stays the same, and you can change your mind at any time.`}</T>
                        <Flower size={190} petals={data.questions.map((q) => ({ ...shown(q.key), label: sayIt(q.title), done: person.answers[q.key] !== 'open' }))} value={`${data.questions.filter((q) => person.answers[q.key] !== 'open').length} of ${data.questions.length}`} caption={t`answered for ${person.name}`} />
                    </Panel>
                    <Tiles tiles={[
                        { area: 'money', icon: Check, value: count('yes'), label: t`Said yes` },
                        { area: 'store', icon: X, value: count('no'), label: t`Said no` },
                        { area: 'centres', icon: Smartphone, value: String(data.phones.length), label: t`Phones signed in` },
                        { area: 'control', icon: History, value: count('open'), label: t`Not answered`, note: t`Counts as no` },
                    ]} />
                    {data.people.length > 1 && (
                        <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
                            {data.people.map((p) => { const on = p.id === person.id; return <Pressable key={p.id} accessibilityRole="button" accessibilityLabel={t`Answers for ${p.name}`} accessibilityState={{ selected: on }} onPress={() => { setId(p.id); setAgreed(false); }} style={{ minHeight: 46, paddingHorizontal: 20, borderRadius: 23, justifyContent: 'center', backgroundColor: on ? areas.control.base : areas.control.tint }}><T look="strong" style={{ color: on ? '#fff' : areas.control.ink }}>{p.name}</T></Pressable>; })}
                        </View>
                    )}
                    {person.otherAdult && (
                        <Pressable accessibilityRole="checkbox" accessibilityState={{ checked: agreed }} aria-checked={agreed} accessibilityLabel={t`I asked ${person.name}`} onPress={() => setAgreed(!agreed)} style={{ flexDirection: 'row', gap: 12, alignItems: 'center', backgroundColor: '#fff1cf', borderRadius: 20, padding: 15 }}>
                            {agreed ? <SquareCheckBig size={26} color={ink.text} /> : <Square size={26} color={ink.text} />}
                            <T style={{ flex: 1 }}>{t`${person.name} is an adult. I asked ${person.name}, and this is what ${person.name} wants.`}</T>
                        </Pressable>
                    )}
                    {data.questions.map((q) => {
                        const { icon, area } = shown(q.key);
                        const say = (yes: boolean) => void step((a) => a.answer(person.id, q.key, yes, agreed), t`Saved for ${person.name}`, t`You can change your mind at any time.`);
                        return (
                            <View key={q.key} style={{ backgroundColor: areas[area].tint, borderRadius: 24, padding: 16, gap: 12 }}>
                                <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}><IconBox icon={icon} area={area} /><View style={{ flex: 1 }}><T look="head">{sayIt(q.title)}</T>{person.answers[q.key] === 'open' && <T look="mute">{t`Not answered`}</T>}</View></View>
                                <T>{sayIt(q.text)}</T><T look="mute">{sayIt(q.no)}</T>
                                <View style={{ flexDirection: 'row', gap: 10 }}><Say yes on={person.answers[q.key] === 'yes'} label={t`Yes to ${sayIt(q.title)}`} area={area} onPress={() => say(true)} /><Say yes={false} on={person.answers[q.key] === 'no'} label={t`No to ${sayIt(q.title)}`} area={area} onPress={() => say(false)} /></View>
                            </View>
                        );
                    })}
                    <Card title={t`Phones signed in`}>
                        {data.phones.map((p) => (
                            <View key={p.id} style={{ gap: 8 }}><T>{p.name}{p.here ? t`, this phone` : ''}</T><T look="mute">{p.last}</T>{!p.here && <Button quiet label={t`Sign out ${p.name}`} onPress={() => void step((a) => a.endPhone(p.id), t`The phone is signed out`, t`It needs a new code to sign in again.`)} />}</View>
                        ))}
                        <Button quiet icon={LogOut} label={t`Sign out everywhere else`} onPress={() => void step((a) => a.endAllOthers(), t`You are signed out everywhere else`, t`Only this phone is still signed in.`)} />
                    </Card>
                    <MyAccount app="patient" version={config.expo.version} say={setMessage} />
                    <Card title={t`What happened`} note={t`The app cannot change or delete a line`}>{data.history.slice(0, 10).map((h) => <View key={h.id}><T>{h.text}</T><T look="mute">{h.at}</T></View>)}</Card>
                    <T look="mute">{t`To download your data, sign in on the website and open Privacy.`}</T>
                </>
            )}
        </Screen>
    );
}
