import { ApiError, type Message } from '@bwm/api';
import { newKey } from '@bwm/domain/bill';
import { dial, homeAloud, myTopics, topicKeys, type HomeKind, type HomeLine, type HomeText, type HomeTopic, type MyHomeRow } from '@bwm/domain/going-home';
import type { TalkLang } from '@bwm/domain/plain';
import { lineWords } from '@bwm/domain/stay-medicines';
import { spoken, t } from '@bwm/domain/words';
import { Button, Card, Field, Panel, Screen, T, Tiles, shortDay, useLoad, useSession } from '@bwm/mobile';
import { CalendarDays, Check, Phone, Pill } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Linking, View } from 'react-native';
import { HowAreYou, Report, Things, type Step } from '../afterhome';
import { ReadAloud } from '../voice';

const box = { gap: 6, borderWidth: 1.5, borderColor: '#dbe1ec', borderRadius: 18, padding: 14 } as const;
const note = { backgroundColor: '#fff1cf', borderRadius: 18, padding: 14, gap: 4 } as const;
const sign = { gap: 10, borderWidth: 3, borderRadius: 22, padding: 16 } as const;
const clock = (at: string) => `${shortDay(at.slice(0, 10))}, ${at.slice(11)}`;
const of = (r: MyHomeRow, k: HomeKind) => r.lines.filter((l) => l.kind === k);

const Lines = ({ lines, x, big }: { lines: HomeLine[]; x: HomeText; big: boolean }) => <>{lines.map((l) => <View key={l.key} style={{ gap: 2 }}>{l.day && <T look="strong">{shortDay(l.day)}{l.time ? `, ${l.time}` : ''}</T>}<T style={big ? { fontSize: 28, lineHeight: 36 } : { fontSize: 19, lineHeight: 27 }}>• {x[l.key]}</T></View>)}</>;

function SayBack({ r, busy, step }: { r: MyHomeRow; busy: boolean; step: Step }) {
    const [does, setDoes] = useState<{ topic: HomeTopic; words: string; key: string } | null>(null);
    const topics = myTopics();
    if (!r.inside && Object.keys(r.said).length === 0) return null;
    const send = async () => { if (does && await step((a) => a.homeSay(r.link, r.id, 'said', { ...does }), { kind: 'done', title: t`Thank you`, text: t`Somebody of the hospital reads it and talks with you about it.` })) setDoes(null); };
    return (
        <Card title={t`Say it in your own words`} note={t`This is no test. It shows us if we explained it well`}>{topicKeys.map((k) => { const s = r.said[k]; return (s || r.inside) && (
            <View key={k} style={box}><T look="head">{topics[k].title}</T>{s && <T>"{s.words}"</T>}{s && <T look="strong">{s.right ? t`${s.heard!} has heard it. It is clear.` : s.right === null ? t`Somebody of the hospital talks with you about it.` : t`Somebody explains it to you once more. We did not say it well enough.`}</T>}
                {r.inside && (does?.topic === k ? <View style={{ gap: 10 }}><Field multiline label={topics[k].ask} value={does.words} onChangeText={(words) => setDoes({ ...does, words })} maxLength={600} /><Button label={t`Send it`} busy={busy} onPress={() => void send()} /><Button quiet label={t`Back`} onPress={() => setDoes(null)} /></View>
                    : <Button quiet label={s ? t`Say it again` : t`Say it`} about={topics[k].title} onPress={() => setDoes({ topic: k, words: '', key: newKey() })} />)}</View>); })}</Card>
    );
}

function One({ r, busy, step }: { r: MyHomeRow; busy: boolean; step: Step }) {
    const mine = spoken();
    const [lang, setLang] = useState(r.langs.some((l) => l.key === mine) ? mine : 'en');
    const [big, setBig] = useState(false);
    const [q, setQ] = useState(() => ({ words: '', key: newKey() }));
    const x = r.texts[lang] ?? r.texts.en!;
    const m = r.medicines;
    const next = of(r, 'next').filter((l) => l.day).sort((a, b) => `${a.day}${a.time ?? ''}`.localeCompare(`${b.day}${b.time ?? ''}`))[0];
    const call = (title: string, number: string, quiet: boolean) => <Button key={`${title}${number}`} quiet={quiet} icon={Phone} label={`${title}: ${number}`} onPress={() => void Linking.openURL(dial(number))} />;
    const part = (k: HomeKind) => of(r, k).length > 0 && <Card title={x[`title.${k}`]!}><Lines lines={of(r, k)} x={x} big={big} /></Card>;
    const ask = async () => { if (await step((a) => a.homeSay(r.link, r.id, 'ask', q), { kind: 'done', title: t`Your question is there`, text: t`The hospital answers here. Do you feel worse? Then do not wait, call.` })) setQ({ words: '', key: newKey() }); };
    return (
        <>
            {r.after && <HowAreYou a={r.after} link={r.link} paper={r.id} busy={busy} step={step} numbers={[...r.emergency, ...of(r, 'contact').map((c) => ({ title: x[c.key]!, number: c.phone! }))]} />}
            <Panel><T look="title">{r.inside ? t`${r.who} goes home soon` : t`${r.who} is at home`}</T><T>{t`Written by ${r.centre} for you. Signed by ${r.signed.by}, ${shortDay(r.signed.at.slice(0, 10))}.`}</T><ReadAloud text={homeAloud(r.lines, x)} lang={lang as TalkLang} /><Button quiet label={big ? t`Smaller letters` : t`Bigger letters`} onPress={() => setBig(!big)} /></Panel>
            {r.langs.length > 1 && <Card title={t`In which language do you want to read it?`}>{r.langs.map((l) => <Button key={l.key} quiet={l.key !== lang} icon={l.key === lang ? Check : undefined} label={l.title} onPress={() => setLang(l.key)} />)}</Card>}
            {of(r, 'now').length > 0 && <View style={[sign, { borderColor: '#c81c37', backgroundColor: '#fff5f6' }]}><T look="head">{x['title.now']}</T><Lines lines={of(r, 'now')} x={x} big={big} />{r.emergency.map((e) => call(e.title, e.number, false))}</View>}
            {of(r, 'call').length > 0 && <View style={[sign, { borderColor: '#f0b429', backgroundColor: '#fffaf0' }]}><T look="head">{x['title.call']}</T><Lines lines={of(r, 'call')} x={x} big={big} /></View>}
            {of(r, 'contact').map((c) => call(x[c.key]!, c.phone!, true))}
            <Tiles tiles={[{ area: 'control', icon: Pill, value: m ? String(m.lines.filter((l) => l.state !== 'stopped').length) : t`Ask`, label: t`Medicines to take` }, { area: 'centres', icon: CalendarDays, value: next ? shortDay(next.day!) : t`None`, label: t`Next visit`, note: next?.time ?? undefined }]} />
            {part('home')}
            <Card title={t`Your medicines`}>{!m ? <><T look="strong">{t`There is no list yet.`}</T><T>{r.inside ? t`Ask before you go which medicines you take at home.` : t`Call the hospital and ask which medicines you take.`}</T></> : <>{m.old && <View style={note}><T look="strong">{t`The ward has changed something since.`}</T><T>{t`Ask your nurse which list counts now.`}</T></View>}{m.lines.map((l, i) => <View key={i} style={box}><T look="head">{l.name}</T><T>{l.state === 'stopped' ? lineWords('stopped') : l.how}</T><T look="mute">{l.for}</T></View>)}</>}</Card>
            {part('next')}
            {r.read ? <T look="strong">{t`You have read it. Language: ${r.read}`}</T> : <Button icon={Check} label={t`I have read it`} busy={busy} onPress={() => void step((a) => a.homeSay(r.link, r.id, 'read', { lang, key: newKey() }), { kind: 'done', title: t`Written down that you have read it`, text: t`The page stays here. Look at it as often as you like.` })} />}
            {r.after && <Report a={r.after} link={r.link} paper={r.id} busy={busy} step={step} />}{r.after && <Things a={r.after} />}
            <SayBack r={r} busy={busy} step={step} />
            <Card title={t`Your questions`} note={r.mayAsk && r.asksUntil ? t`The hospital answers here until ${shortDay(r.asksUntil)}` : undefined}>{r.mayAsk ? <><View style={note}><T look="strong">{t`Do you feel worse, or do you see a warning sign?`}</T><T>{t`Do not write here. Call.`}</T></View><Field multiline label={t`Your question`} value={q.words} onChangeText={(words) => setQ({ ...q, words })} maxLength={400} /><Button quiet label={t`Ask the hospital`} busy={busy} onPress={() => void ask()} /></> : <T>{t`Please call. The number stands on this page.`}</T>}
                {r.asks.map((a) => <View key={a.id} style={box}><T look="head">{a.words}</T>{a.reply ? <><T>{a.reply.words ?? t`You talked about it.`}</T><T look="mute">{a.reply.by}, {clock(a.reply.at)}</T></> : <T look="mute">{t`The hospital has not answered yet.`}</T>}</View>)}</Card>
            {part('why')}{part('done')}
        </>
    );
}

/** Going home: the same rules and words as on the website. */
export default function GoingHome() {
    const { api, signOut } = useSession();
    const router = useRouter();
    const { data, setData, message, busy, again } = useLoad((a) => a.myGoingHome());
    const [told, setTold] = useState<Message | null>(null);
    const [working, setWorking] = useState(false);
    const step: Step = async (work, done) => {
        setWorking(true); setTold(null);
        try { setData(await work(api)); setTold(done); return true; } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else setTold(e.shown);
            return false;
        } finally { setWorking(false); }
    };
    return (
        <Screen under={t`Your page for home`} title={t`Going home`} message={told ?? message} busy={busy && !data} again={again}>
            {!data && !busy && <Button label={t`Try again`} onPress={() => void again()} />}
            {data?.rows.map((r) => <One key={r.id} r={r} busy={working} step={step} />)}
            {data?.rows.length === 0 && <Card title={t`There is no page yet`}><T>{t`When you go home from a hospital, you read here what to do, which signs mean help, and whom to call. For that you need a code from the hospital once.`}</T></Card>}
            {data && <Button quiet label={t`My visits`} onPress={() => router.navigate('/visits')} />}
        </Screen>
    );
}
