import { say, t } from '@bwm/domain/words';
import { ApiError, type Message, type MyVisit } from '@bwm/api';
import { areas, ink } from '@bwm/design';
import { visitStates } from '@bwm/domain/visit';
import { BarList, Button, Card, Chips, Choice, Field, Flower, Panel, Screen, shortDay, T, Tiles, useLoad, useSession, visitLooks } from '@bwm/mobile';
import { Building2, CalendarCheck, CalendarPlus, ClipboardList, KeyRound, Package, Users } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { Pressable, View } from 'react-native';

function Row({ visit: v }: { visit: MyVisit }) {
    const router = useRouter();
    const [area, Icon] = visitLooks[v.state];
    const c = areas[area];
    return (
        <Pressable accessibilityRole="button" accessibilityLabel={t`Open the visit of ${v.who} on ${shortDay(v.day)}`} onPress={() => router.push({ pathname: '/visit', params: { link: v.link, id: v.id } })} style={({ pressed }) => [{ flexDirection: 'row', gap: 13, borderRadius: 22, borderWidth: 1.5, borderColor: ink.line, padding: 12 }, pressed && { opacity: 0.6 }]}>
            <View style={{ alignSelf: 'flex-start', minWidth: 78, alignItems: 'center', borderRadius: 14, backgroundColor: c.tint, paddingHorizontal: 8, paddingVertical: 8 }}><T look="head" style={{ fontSize: 20, color: c.ink }}>{v.time}</T><T style={{ fontSize: 15, color: c.ink }}>{shortDay(v.day)}</T></View>
            <View style={{ flex: 1, gap: 2 }}>
                <T look="head">{v.who}</T><T look="mute">{v.service}, {v.staff}</T><T look="mute">{v.centre}</T>
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6 }}><Icon size={18} color={c.ink} /><T look="strong" style={{ color: c.ink }}>{say(visitStates[v.state])}</T></View>
            </View>
        </Pressable>
    );
}

export default function Visits() {
    const { told, code } = useLocalSearchParams<{ told?: string; code?: string }>();
    return <All key={`${told}${code}`} told={told} code={code} />;
}

function All({ told, code }: { told?: string; code?: string }) {
    const { data, message, busy, again } = useLoad(async (api) => { const [visits, family] = await Promise.all([api.myVisits(), api.people()]); return { ...visits, family: family.people }; });
    const { api, signOut } = useSession();
    // The desk writes down that somebody has arrived. The phone shows it without a tap.
    const look = useRef(again);
    useEffect(() => { look.current = again; });
    useEffect(() => { const timer = setInterval(() => void look.current(), 20_000); return () => clearInterval(timer); }, []);
    const router = useRouter();
    const [typing, setTyping] = useState(!!code);
    const [form, setForm] = useState({ who: '', code: '' });
    // One person needs no question.
    const who = form.who || (data?.family.length === 1 ? data.family[0]!.id : '');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [said, setSaid] = useState<Message | null>(told === 'cancelled' ? { kind: 'done', title: t`Your visit is cancelled`, text: t`Somebody else can have the time now. Thank you for telling us.` } : null);
    const [working, setWorking] = useState(false);
    const connect = async () => {
        setWorking(true); setErrors({}); setSaid(null);
        try {
            const { centre, all } = await api.connectFile(who, form.code);
            setTyping(false); setSaid({ kind: 'done', title: t`${centre} is connected`, text: all ? t`Visits, values and treatments show in the passport.` : t`You see what you booked. The rest is private: from 12 years on it belongs to the person.` });
            await again();
        } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else { setErrors(e.fields); setSaid(e.shown); }
        } finally { setWorking(false); }
    };
    if (!data) return <Screen under={t`You and your family`} title={t`Visits`} message={message} busy={busy} again={again}>{!busy && <Button label={t`Try again`} onPress={() => void again()} />}</Screen>;
    const first = data.next[0];
    const all = [...data.next, ...data.before].filter((v) => v.state !== 'cancelled');
    const people = [...new Set(all.map((v) => v.who))].map((name) => ({ name, value: all.filter((v) => v.who === name).length }));
    return (
        <Screen under={t`You and your family`} title={t`Visits`} message={said ?? message} busy={busy} again={again}>
            <Panel>
                <T look="title">{first ? `${shortDay(first.day)}, ${first.time}` : t`Need a doctor?`}</T>
                <T style={{ fontSize: 18 }}>{first ? t`${first.who} sees ${first.staff} at ${first.centre}.` : t`Choose a free time for you or your family. No phone call.`}</T>
                <Button icon={CalendarPlus} label={t`Book a visit`} onPress={() => router.navigate('/places')} />
                <Flower size={190} value={String(data.next.length)} caption={data.next.length === 1 ? t`visit ahead` : t`visits ahead`} petals={(['booked', 'arrived', 'inside', 'done', 'missed'] as const).map((s) => ({ icon: visitLooks[s][1], area: visitLooks[s][0], label: say(visitStates[s]), done: all.some((v) => v.state === s) }))} />
            </Panel>
            {typing && (
                <Card title={t`I have a code`} note={t`From the desk of your centre, after they looked at the ID. It works for 15 minutes.`}>
                    <Chips name={t`Whose file is it?`} options={Object.fromEntries(data.family.map((f) => [f.id, f.name]))} value={who} onChange={(who) => setForm((f) => ({ ...f, who }))} error={errors.who} />
                    <Field big label={t`Code`} value={form.code} onChangeText={(code) => setForm((f) => ({ ...f, code }))} error={errors.code} keyboardType="number-pad" autoComplete="off" placeholder="1234 5678" />
                    <Button label={t`Connect the file`} busy={working} onPress={() => void connect()} />
                    <Button quiet label={t`Back`} onPress={() => setTyping(false)} />
                </Card>
            )}
            {data.ahead && <Choice title={t`Visits paid ahead`} note={t`What you have left, and what you can buy`} icon={Package} area="money" onPress={() => router.navigate('/packages')} />}
            <Tiles tiles={[
                { area: 'centres', icon: CalendarCheck, value: String(data.next.length), label: t`Coming up`, note: first ? t`Next: ${shortDay(first.day)}` : t`None booked` },
                { area: 'money', icon: ClipboardList, value: String(data.before.filter((v) => v.state === 'done').length), label: t`Done` },
                { area: 'support', icon: Users, value: String(people.length), label: t`People`, note: t`With a visit` },
                { area: 'store', icon: Building2, value: String(new Set(data.links.map((l) => l.centre)).size), label: t`Centres`, note: t`Where you have been` },
            ]} />
            <T look="head" style={{ fontSize: 21 }}>{t`Coming up`}</T>
            {data.next.length ? data.next.map((v) => <Row key={v.id} visit={v} />) : <T>{t`Nothing booked.`}</T>}
            {data.before.length > 0 && <T look="head" style={{ fontSize: 21 }}>{t`Before`}</T>}
            {data.before.map((v) => <Row key={v.id} visit={v} />)}
            {people.length > 0 && <Card title={t`Visits per person`} note={t`Without cancelled ones`}><BarList rows={people} /></Card>}
            {!typing && data.family.length > 0 && <Button quiet icon={KeyRound} label={t`I have a code from my centre`} onPress={() => { setTyping(true); setSaid(null); }} />}
            <T look="mute">{t`You see what you booked here. A visit that the desk booked shows after you type a code from the desk.`}</T>
        </Screen>
    );
}
