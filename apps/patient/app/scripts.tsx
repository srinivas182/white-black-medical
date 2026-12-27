import { say, t } from '@bwm/domain/words';
import { areas } from '@bwm/design';
import { shownCode, stateWords, type MyScript } from '@bwm/domain/script';
import { ApiError, type Message } from '@bwm/api';
import { Button, Card, Chips, CodePicture, Field, Panel, Screen, T, useLoad, useSession } from '@bwm/mobile';
import { newKey } from '@bwm/domain/bill';
import { myOrder, spoken } from '@bwm/domain/repeat';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Linking, View } from 'react-native';

const day = (iso: string) => new Date(`${iso}T12:00:00Z`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });

type Send = (work: (api: ReturnType<typeof useSession>['api']) => Promise<{ scripts: MyScript[] }>) => Promise<boolean>;
const box = (color: string) => ({ gap: 9, borderRadius: 22, backgroundColor: color, padding: 15 });

/** What lies ready or is on the way, with the code that only the patient sees. */
function Parcel({ s, send, busy }: { s: MyScript; send: Send; busy: boolean }) {
    const p = s.parcel!;
    const [other, setOther] = useState(false);
    const [name, setName] = useState(p.receiver);
    const head = p.state === 'ready' ? t`Ready at ${p.pharmacy}` : p.state === 'sent' ? t`${p.bringer} brings it to you` : p.state === 'miss' ? t`It could not be handed over` : p.state === 'done' ? t`You have it` : t`It went back to the pharmacy`;
    const save = (who: string) => void send((api) => api.whoTakes(s.link, s.id, who)).then((ok) => ok && setOther(false));
    return (
        <View style={box((p.state === 'miss' ? areas.support : p.state === 'done' ? areas.money : areas.centres).tint)}>
            <T look="head">{head}</T><T>{p.names.join(', ')}</T>
            {p.state === 'miss' && <T>{t`It goes back and is kept safe. Call the pharmacy and say when you are at home.`}</T>}
            {p.state === 'done' && !!p.taker && <T>{t`${p.taker} took it for you.`}</T>}
            {!!p.code && <>
                <T>{t`Say this code only when you get it`}</T><T look="title" style={{ fontSize: 34, lineHeight: 42 }}>{spoken(p.code)}</T>
                {!!p.receiver && !other && <T>{t`${p.receiver} may take it for you too.`}</T>}
                {other ? <><Field label={t`Who may take it for you?`} value={name} onChangeText={setName} maxLength={80} autoComplete="off" /><T>{t`With this you say yes in writing. This person sees that you get medicine.`}</T><Button label={t`Yes, this person may`} busy={busy} onPress={() => save(name)} />{!!p.receiver && <Button quiet label={t`Only me`} onPress={() => save('')} />}<Button quiet label={t`Back`} onPress={() => setOther(false)} /></>
                    : <Button quiet label={t`Somebody else takes it`} onPress={() => setOther(true)} />}
            </>}
            {!!p.phone && p.state !== 'done' && <Button quiet label={t`Call ${p.pharmacy}`} onPress={() => void Linking.openURL(`tel:${p.phone.replace(/\s/g, '')}`)} />}
        </View>
    );
}

/** Asks the centre for a new one. A person answers. */
function AskAgain({ s, send, busy }: { s: MyScript; send: Send; busy: boolean }) {
    const router = useRouter();
    const free = (s.repeat ?? []).flatMap((r, n) => (r.can === 'ask' ? [n] : []));
    const [open, setOpen] = useState(false);
    const [lines, setLines] = useState(free);
    const [changed, setChanged] = useState<'' | 'yes' | 'no'>('');
    const [words, setWords] = useState('');
    const [key] = useState(newKey);
    const a = s.asked;
    if (a && a.state !== 'yes') return (
        <View style={box((a.state === 'open' ? areas.day : areas.support).tint)}><T look="head">{a.state === 'open' ? t`You have asked for a new one` : a.state === 'come' ? t`Please come first` : t`Not this time`}</T>
            {a.state === 'open' ? <><T>{t`Your centre answers until ${day(a.until.slice(0, 10))}. Nothing left, or do you feel ill? Then call them now.`}</T><Button quiet label={t`I do not need it any more`} busy={busy} onPress={() => void send((api) => api.askBack(s.link, s.id))} /></> : <><T>{`“${a.answer ?? ''}”`}</T><Button label={t`Book a visit`} onPress={() => router.navigate('/book')} /></>}</View>
    );
    if (free.length === 0 || a?.state === 'yes') return null;
    if (!open) return <Button label={t`Ask for a new one`} onPress={() => setOpen(true)} />;
    return (
        <View style={box(areas.money.tint)}>
            {free.length > 1 && <><T look="strong">{t`What do you need?`}</T>{free.map((n) => <Button key={n} quiet={!lines.includes(n)} label={s.items[n]?.name ?? ''} onPress={() => setLines(lines.includes(n) ? lines.filter((x) => x !== n) : [...lines, n].sort())} />)}</>}
            <Chips name={t`Has something changed since the last time?`} options={{ no: t`No`, yes: t`Yes` }} value={changed} onChange={(k) => setChanged(k as 'yes' | 'no')} />
            <T look="mute">{t`For example another medicine, an allergy, a baby on the way, or you feel different.`}</T>
            {changed === 'yes' && <Field label={t`What has changed?`} multiline value={words} onChangeText={setWords} maxLength={300} />}
            {!!changed && <Button label={t`Send it to my centre`} busy={busy} onPress={() => void send((api) => api.askAgain(s.link, s.id, { lines, changed: changed === 'yes', words, key })).then((ok) => ok && setOpen(false))} />}
            <Button quiet label={t`Back`} onPress={() => setOpen(false)} />
        </View>
    );
}

/** One line under a medicine: what happens next. */
const next = (s: MyScript, n: number): string => {
    const r = s.repeat?.[n];
    return !r ? '' : r.can === 'left' && r.due && !s.parcel?.code ? t`The next one from ${day(r.due)}` : r.can === 'visit' ? t`For this one you need a visit each time.` : r.can === 'newer' ? t`There is a newer prescription for this.` : '';
};
function One({ s, send, busy }: { s: MyScript; send: Send; busy: boolean }) {
    const [open, setOpen] = useState(false);
    return (
        <Card title={s.items.map((i) => i.name).join(', ')} note={t`For ${s.who}, ${day(s.day)}, ${s.by}, ${s.centre}`}>
            <T look="strong">{say(stateWords[s.state])}</T>
            {s.items.map((i, n) => <View key={i.name} style={{ gap: 2 }}><T look="strong">{i.name}</T><T>{i.how}</T>{!!s.code && <T look="mute">{i.left === 0 ? t`All collected` : t`${i.left} ${i.unit} left, until ${day(i.until)}`}{i.last ? t`. Last time ${day(i.last)}` : ''}</T>}{!!next(s, n) && <T look="strong">{next(s, n)}</T>}</View>)}
            {s.signed === 'practice' && <T look="strong">{t`Practice only. No pharmacy may use it.`}</T>}
            {s.parcel && <Parcel key={s.parcel.state + s.parcel.receiver} s={s} send={send} busy={busy} />}
            <AskAgain key={s.asked?.state ?? 'none'} s={s} send={send} busy={busy} />
            {!!s.code && (open ? (
                <View style={{ gap: 10, borderRadius: 22, backgroundColor: areas.money.tint, padding: 16 }}>
                    <CodePicture svg={s.picture} />
                    <T look="title" style={{ textAlign: 'center' }}>{shownCode(s.code)}</T>
                    <T style={{ textAlign: 'center' }}>{t`Show this and tell the birth date. ${s.signed === 'paper' ? t`Bring the paper with the signature too.` : t`You need no paper.`}`}</T>
                    {s.state === 'open' && <T style={{ textAlign: 'center' }}>{t`Go before ${day(s.present)}. After that you need a new one.`}</T>}
                    <Button quiet label={t`Hide the code`} onPress={() => setOpen(false)} />
                </View>
            ) : <Button quiet={!!s.parcel?.code} label={s.parcel?.code ? t`Code for the next time` : t`Show the code`} onPress={() => setOpen(true)} />)}
        </Card>
    );
}

/** The codes for the pharmacy. */
export default function Scripts() {
    const router = useRouter();
    const { data, message, busy, again } = useLoad((a) => a.myScripts());
    const { api, signOut } = useSession();
    const [told, setTold] = useState<Message | null>(null);
    const [working, setWorking] = useState(false);
    const sorted = [...(data?.scripts ?? [])].sort((a, b) => myOrder(a) - myOrder(b));
    const now = sorted.filter((s) => myOrder(s) < 7);
    const old = sorted.filter((s) => myOrder(s) >= 7);
    const first = now[0]?.parcel;
    const send: Send = async (work) => {
        setWorking(true); setTold(null);
        try { await work(api); await again(); return true; } catch (e) { if (!(e instanceof ApiError)) throw e; if (e.signedOut) await signOut(); else setTold(Object.keys(e.fields).length ? { ...e.shown, text: Object.values(e.fields)[0] ?? e.shown.text } : e.shown); return false; } finally { setWorking(false); }
    };
    return (
        <Screen under={t`For any pharmacy you like`} title={t`My prescriptions`} message={told ?? message} busy={busy} again={again}>
            {data && <Panel><T look="title">{first?.state === 'sent' ? t`Something is on the way to you` : first?.state === 'ready' ? t`Something is ready for you` : now.length === 0 ? t`Nothing to collect` : now.length === 1 ? t`One prescription is open` : t`${now.length} prescriptions are open`}</T><T>{first?.code ? t`Keep the six numbers ready.` : now.length === 0 ? t`A new prescription of your doctor stands here at once.` : t`You choose the pharmacy, also another one for the next time.`}</T></Panel>}
            {now.map((s) => <One key={s.id} s={s} send={send} busy={working} />)}
            {old.length > 0 && <T look="head" style={{ fontSize: 21 }}>{t`Before`}</T>}
            {old.map((s) => <One key={s.id} s={s} send={send} busy={working} />)}
            <View style={{ backgroundColor: areas.centres.tint, borderRadius: 20, padding: 15 }}><T>{t`Whoever has the code and the birth date can collect the medicine. Do not send it to people you do not know. We tell you each time a pharmacy uses it.`}</T></View>
            <Button quiet label={t`Health passport`} onPress={() => router.navigate('/passport')} />
        </Screen>
    );
}
