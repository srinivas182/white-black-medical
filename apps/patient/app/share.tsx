import { t } from '@bwm/domain/words';
import { ApiError, type Api, type Message } from '@bwm/api';
import { ink } from '@bwm/design';
import { shareHours, shareRules, spoken, type NewShare, type ShareLine, type SharePage, type SharePart } from '@bwm/domain/share';
import { Button, Card, Chips, Panel, Screen, T, Tiles, useArea, useLoad, useSession } from '@bwm/mobile';
import { Eye, Hand, KeyRound, LockKeyhole, ShieldCheck, Square, SquareCheckBig, X } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Pressable, View } from 'react-native';

function Tick({ on, label, onPress }: { on: boolean; label: string; onPress: () => void }) {
    const c = useArea();
    return <Pressable accessibilityRole="checkbox" accessibilityLabel={label} accessibilityState={{ checked: on }} aria-checked={on} onPress={onPress} style={{ minHeight: 54, flexDirection: 'row', alignItems: 'center', gap: 12, borderRadius: 18, borderWidth: 2, borderColor: on ? c.base : ink.line, backgroundColor: on ? c.tint : '#fff', paddingHorizontal: 13, paddingVertical: 9 }}>{on ? <SquareCheckBig size={25} color={c.base} /> : <Square size={25} color={ink.mute} />}<T look="strong" style={{ flex: 1 }}>{label}</T></Pressable>;
}

function Choose({ people, question, busy, wrong, send, onBack }: { people: SharePage['people']; question?: ShareLine; busy: boolean; wrong: Record<string, string>; send: (s: NewShare) => void; onBack: () => void }) {
    const [d, setD] = useState<NewShare>({ who: question?.person ?? people[0]!.id, shows: Object.keys(shareRules.shows) as SharePart[], hides: [], hours: 1, agreed: false, question: question?.id ?? null });
    const who = people.find((p) => p.id === d.who) ?? people[0]!;
    const turn = <L extends string>(list: L[], one: L): L[] => (list.includes(one) ? list.filter((x) => x !== one) : [...list, one]);
    return (
        <>
            {question && <T>{question.by}: {question.reason}</T>}
            {!question && people.length > 1 && <Chips name={t`Whose passport?`} options={Object.fromEntries(people.map((p) => [p.id, p.name]))} value={d.who} onChange={(w) => setD((o) => ({ ...o, who: w, hides: [], agreed: false }))} />}
            <Card title={t`What may the doctor read?`}>
                {(Object.keys(shareRules.shows) as SharePart[]).map((k) => <Tick key={k} on={d.shows.includes(k)} label={shareRules.shows[k]} onPress={() => setD((o) => ({ ...o, shows: turn(o.shows, k) }))} />)}
                {!d.shows.includes('basics') && <View style={{ backgroundColor: '#fff1cf', borderRadius: 18, padding: 13 }}><T>{t`Without your allergies a doctor can give you something that hurts you. Tell them yourself.`}</T></View>}
                {!!wrong.shows && <T look="strong" accessibilityRole="alert" style={{ color: '#c81c37' }}>{wrong.shows}</T>}
            </Card>
            {who.centres.length > 0 && <Card title={t`From which centres?`} note={t`Take one out, and the doctor does not see that something is missing.`}>{who.centres.map((c) => <Tick key={c.id} on={!d.hides.includes(c.id)} label={c.name} onPress={() => setD((o) => ({ ...o, hides: turn(o.hides, c.id) }))} />)}</Card>}
            <Chips name={t`For how long?`} options={Object.fromEntries(shareHours.map((h) => [`h${h.hours}`, h.words]))} value={`h${d.hours}`} onChange={(k) => setD((o) => ({ ...o, hours: Number(k.slice(1)) }))} />
            <T look="mute">{t`Then it closes by itself. You can stop it earlier.`}</T>
            {who.private && <T>{t`Only what you wrote about ${who.name} is shared. What a centre wrote stays private.`}</T>}
            {who.adult && <Tick on={d.agreed} label={t`${who.name} is an adult. I asked, and ${who.name} says yes.`} onPress={() => setD((o) => ({ ...o, agreed: !o.agreed }))} />}
            <Button icon={KeyRound} label={t`Make the code`} busy={busy} onPress={() => send(d)} />
            <Button quiet label={t`Back`} onPress={onBack} />
        </>
    );
}

export default function Share() {
    const { api, signOut } = useSession();
    const router = useRouter();
    const { data, setData, message, busy, again } = useLoad((a) => a.shares());
    const [form, setForm] = useState<ShareLine | 'new' | null>(null);
    const [told, setTold] = useState<Message | null>(null);
    const [wrong, setWrong] = useState<Record<string, string>>({});
    const [working, setWorking] = useState(false);
    const step = async (work: (a: Api) => Promise<SharePage>, done: Message | null) => {
        setWorking(true); setTold(null); setWrong({});
        try { setData(await work(api)); setTold(done); setForm(null); } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else if (Object.keys(e.fields).length) setWrong(e.fields); else setTold(e.shown);
        } finally { setWorking(false); }
    };
    if (!data) return <Screen under={t`You decide`} title={t`Share`} message={message} busy={busy} again={again}>{!busy && <Button label={t`Try again`} onPress={() => void again()} />}</Screen>;
    if (data.people.length === 0) return <Screen under={t`First step`} title={t`Share`}><Panel><T look="title">{t`First tell us who you are`}</T><Button label={t`Start`} onPress={() => router.navigate('/add')} /></Panel></Screen>;
    if (form) return <Screen under={t`You choose`} title={form === 'new' ? t`Share my passport` : t`${form.centre} asks`} message={told}><Choose people={data.people} question={form === 'new' ? undefined : form} busy={working} wrong={wrong} send={(s) => void step((a) => a.share(s), null)} onBack={() => { setForm(null); setTold(null); }} /></Screen>;
    return (
        <Screen under={t`You decide`} title={t`Share`} message={told ?? message} busy={busy} again={again}>
            {!!data.code && <Panel><T look="head" style={{ fontSize: 21 }}>{t`Tell this code to your doctor`}</T><T testID="share-code" look="title" style={{ fontSize: 46, lineHeight: 56, textAlign: 'center' }}>{spoken(data.code)}</T><T>{t`It works once, for ${shareRules.minutes} minutes. Only tell it to somebody who gives you care now. We never ask you for it.`}</T></Panel>}
            {data.asked.map((s) => <View key={s.id} style={{ backgroundColor: '#fff1cf', borderRadius: 24, padding: 16, gap: 11 }}><T look="head" style={{ fontSize: 21 }}>{t`${s.centre} asks for the passport of ${s.who}`}</T><T>{t`${s.by}: ${s.reason}. A no is fine. Your care stays the same.`}</T><Button label={t`Choose what to share`} onPress={() => setForm(s)} /><Button quiet icon={X} label={t`Say no`} busy={working} onPress={() => void step((a) => a.shareNo(s.id), { kind: 'done', title: t`You said no`, text: t`The centre sees nothing. Your care stays the same.` })} /></View>)}
            {!data.code && data.asked.length === 0 && <Panel><T look="title">{t`Show a doctor your story`}</T><T style={{ fontSize: 18 }}>{t`You choose what and for how long. You see who looked.`}</T><Button icon={KeyRound} label={t`Share my passport`} onPress={() => setForm('new')} /></Panel>}
            <Tiles tiles={[
                { area: 'money', icon: ShieldCheck, value: String(data.open.filter((s) => s.state === 'open').length), label: t`Open now`, note: t`You can stop it` },
                { area: 'day', icon: Hand, value: String(data.asked.length), label: t`Ask you`, note: t`For one day` },
                { area: 'centres', icon: Eye, value: String(data.looks), label: t`Looks`, note: t`In 30 days` },
                { area: 'control', icon: LockKeyhole, value: String(data.old.length), label: t`Closed` },
            ]} />
            <Card title={t`Who can read it now`}>
                {data.open.length === 0 && <T>{t`Nobody. Your passport is closed.`}</T>}
                {data.open.map((s) => (
                    <View key={s.id} style={{ borderRadius: 18, borderWidth: 1.5, borderColor: ink.line, padding: 13, gap: 8 }}>
                        <T look="head">{s.centre ?? t`Whoever has your code`}</T><T>{s.who}: {s.shows.join(', ')}</T>{s.hides.length > 0 && <T look="mute">{t`Not from ${s.hides.join(', ')}`}</T>}
                        <T look="mute">{s.state === 'ready' ? t`The code works until` : t`${s.by} opened it. Open until`} {s.until}</T>
                        {s.looks.map((l) => <T key={l.id}>{t`${l.name} looked, ${l.at}`}</T>)}
                        <Button icon={X} label={s.state === 'ready' ? t`Take the code back` : t`Stop it now`} busy={working} onPress={() => void step((a) => a.shareStop(s.id), { kind: 'done', title: t`It is stopped`, text: t`The centre sees nothing of it any more. What a doctor wrote down stays with the doctor.` })} />
                    </View>
                ))}
                {(!!data.code || data.asked.length > 0) && <Button quiet label={t`Share with somebody else`} onPress={() => setForm('new')} />}
            </Card>
            {data.old.length > 0 && <Card title={t`Before`}>{data.old.map((s) => <View key={s.id}><T look="strong">{s.centre ?? t`Code not used`}</T><T look="mute">{s.who}, {s.at}. {s.state === 'refused' ? t`You said no` : s.looks.length === 1 ? t`1 look` : t`${s.looks.length} looks`}</T></View>)}</Card>}
            <Button quiet label={t`Papers for work`} onPress={() => router.navigate('/work')} />
            <Button quiet label={t`Other computer systems`} onPress={() => router.navigate('/systems')} />
            <Button quiet label={t`Back to my passport`} onPress={() => router.navigate('/passport')} />
        </Screen>
    );
}
