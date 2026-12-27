import { ApiError, type Api, type Message } from '@bwm/api';
import { ink } from '@bwm/design';
import { exchangeRules, firstTicks, inOrder, kindWords, whatWords, type ExchangeKind, type MySystem, type MySystems } from '@bwm/domain/exchange';
import { fileParts } from '@bwm/domain/inspect';
import { say, t } from '@bwm/domain/words';
import { Button, Card, Panel, Screen, T, useArea, useLoad, useSession } from '@bwm/mobile';
import { Check, Square, SquareCheckBig, X } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Pressable, View } from 'react-native';

function Tick({ on, kind, onPress }: { on: boolean; kind: ExchangeKind; onPress: () => void }) {
    const c = useArea();
    const careful = exchangeRules.kinds[kind].own;
    return <Pressable accessibilityRole="checkbox" accessibilityLabel={say(kindWords[kind].title)} accessibilityState={{ checked: on }} aria-checked={on} onPress={onPress} style={{ minHeight: 54, flexDirection: 'row', alignItems: 'center', gap: 12, borderRadius: 18, borderWidth: 2, borderColor: on ? c.base : careful ? '#ffb020' : ink.line, backgroundColor: on ? c.tint : careful ? '#fffaf0' : '#fff', paddingHorizontal: 13, paddingVertical: 9 }}>{on ? <SquareCheckBig size={25} color={c.base} /> : <Square size={25} color={ink.mute} />}<View style={{ flex: 1 }}><T look="strong">{say(kindWords[kind].title)}</T><T look="mute">{say(kindWords[kind].words)}</T></View></Pressable>;
}

const spoken = (at: string) => `${Number(at.slice(8, 10))}.${Number(at.slice(5, 7))}.${at.slice(0, 4)}`;

function One({ s, busy, yes, stop }: { s: MySystem; busy: boolean; yes: (kinds: ExchangeKind[]) => void; stop: () => void }) {
    const [ask, setAsk] = useState(false);
    const [kinds, setKinds] = useState<ExchangeKind[]>(firstTicks(s.offers));
    return (
        <Card title={s.name}>
            <T>{t`${s.company}. For ${s.who}, from the file at ${s.centre}`}</T>
            <T><T look="strong">{t`Why:`}</T> {s.why}</T>
            {s.yes ? <><T><T look="strong">{t`They can read:`}</T> {s.yes.kinds.map((k) => say(kindWords[k].title)).join(', ')}. {t`Until ${spoken(s.until)}. Your name and birth date go with it.`}</T><Button icon={X} label={t`Stop it now`} busy={busy} onPress={stop} /></>
                : s.state !== 'on' ? <T look="mute">{t`Closed by the centre`}</T>
                    : ask ? <View style={{ gap: 10 }}>
                        <T look="strong">{t`What may they read?`}</T>
                        {s.offers.map((k) => <Tick key={k} kind={k} on={kinds.includes(k)} onPress={() => setKinds((o) => (o.includes(k) ? o.filter((x) => x !== k) : [...o, k]))} />)}
                        <T>{t`Your name and birth date go with it. It ends by itself on ${spoken(s.until)}. You can stop it at any time, but what they have read stays with them.`}</T>
                        <Button icon={Check} label={t`I say yes`} busy={busy || kinds.length === 0} onPress={() => yes(kinds)} /><Button quiet label={t`Back`} onPress={() => setAsk(false)} />
                    </View> : <><T>{t`You do not have to. Your care stays the same.`}</T><Button quiet label={t`Choose what they may read`} onPress={() => setAsk(true)} /></>}
            {(s.yes || s.reads.length > 0) && <View style={{ gap: 4 }}><T look="strong">{t`What they have read`}</T>{s.reads.length === 0 ? <T>{t`Nothing yet.`}</T> : s.reads.slice(0, 8).map((r) => <T key={r.id}>{say(whatWords[r.what])}, {spoken(r.at)}, {r.at.slice(11)}</T>)}</View>}
        </Card>
    );
}

/** Other computer systems: the same rules and words as on the website. */
export default function Systems() {
    const { api, signOut } = useSession();
    const router = useRouter();
    const { data, setData, message, busy, again } = useLoad((a) => a.systems());
    const [told, setTold] = useState<Message | null>(null);
    const [working, setWorking] = useState(false);
    const step = async (work: (a: Api) => Promise<MySystems>, done: Message) => {
        setWorking(true); setTold(null);
        try { setData(await work(api)); setTold(done); } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else setTold(e.shown);
        } finally { setWorking(false); }
    };
    if (!data) return <Screen under={t`You decide`} title={t`Other systems`} message={message} busy={busy} again={again}>{!busy && <Button label={t`Try again`} onPress={() => void again()} />}</Screen>;
    const rows = inOrder(data.rows);
    const open = rows.filter((s) => s.yes).length;
    return (
        <Screen under={t`You decide`} title={t`Other systems`} message={told ?? message} busy={busy} again={again}>
            <Panel><T look="title">{open === 0 ? t`No other system reads about you` : open === 1 ? t`1 other system can read about you` : t`${open} other systems can read about you`}</T><T>{t`A hospital or another clinic can work with its own computer. It reads here only what you allow.`}</T></Panel>
            {data.young.length > 0 && <Card title={t`Stays here`}><T>{t`Nothing about ${data.young.join(', ')} goes to another system. From 12 to 17 years it stays here.`}</T></Card>}
            {rows.map((s) => <One key={`${s.link}${s.id}${s.yes?.at}`} s={s} busy={working} yes={(k) => void step((a) => a.systemYes(s.link, s.id, k), { kind: 'done', title: t`You said yes`, text: t`You can stop it here at any time.` })} stop={() => void step((a) => a.systemStop(s.link, s.id), { kind: 'done', title: t`It is stopped`, text: t`They read nothing more here. What they have read already stays with them.` })} />)}
            {rows.length === 0 && <Card title={t`Nothing to decide`}><T>{t`None of your centres has let another system in. If one does, it stands here, and nothing is read before you say yes.`}</T></Card>}
            {!!data.inspectors?.length && <Card title={t`Inspectors`} note={t`An office checked your centre. The law lets it read parts of a file. You need not do anything.`}>{data.inspectors.map((i) => <View key={i.id} style={{ gap: 4, borderBottomWidth: 1, borderColor: '#dfe3ee', paddingBottom: 10 }}><T look="strong">{i.office}</T><T>{t`About ${i.who}, from the file at ${i.centre}`}</T><T>{`${t`They could read:`} ${i.parts.map((x) => say(fileParts[x])).join(', ')}. ${i.named ? t`With the name.` : t`Without the name.`}`}</T><T>{`${t`Why:`} ${i.why}`}</T><T look="strong">{i.looks.length ? i.looks.map((l) => t`Read on ${`${spoken(l)}, ${l.slice(11)}`}`).join('. ') : t`Nobody has read it yet.`}</T></View>)}</Card>}
            <Button quiet label={t`Back to sharing`} onPress={() => router.navigate('/share')} />
        </Screen>
    );
}
