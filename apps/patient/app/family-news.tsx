import { ApiError, type Api, type Message } from '@bwm/api';
import { daysInWords, newsText, newsTopics, shownNewsCode, topicWords, visitsOn, type MyFamilyPage, type MyFamilyRow, type MyRelative, type NewsTopic, type Visits } from '@bwm/domain/family-news';
import { t } from '@bwm/domain/words';
import { Button, Card, Field, Panel, Screen, T, shortDay, useLoad, useSession } from '@bwm/mobile';
import { Check, KeyRound, UserPlus, X } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Pressable, View } from 'react-native';

type Step = (work: (a: Api) => Promise<MyFamilyPage>, done: Message) => Promise<boolean>;

function Topics({ value, onChange }: { value: NewsTopic[]; onChange: (v: NewsTopic[]) => void }) {
    return (
        <View style={{ gap: 4 }}><T look="strong">{t`What may this person know?`}</T>{newsTopics.map((k) => { const on = value.includes(k); return (
            <Pressable key={k} accessibilityRole="checkbox" accessibilityLabel={topicWords(k)} accessibilityState={{ checked: on }} aria-checked={on} onPress={() => onChange(on ? value.filter((x) => x !== k) : [...value, k])} style={{ flexDirection: 'row', alignItems: 'center', gap: 12, minHeight: 48 }}>
                <View style={{ width: 28, height: 28, borderRadius: 8, borderWidth: 2, borderColor: '#0b7450', backgroundColor: on ? '#0b7450' : '#fff', alignItems: 'center', justifyContent: 'center' }}>{on && <Check size={18} color="#fff" />}</View><View style={{ flex: 1 }}><T>{topicWords(k)}</T></View>
            </Pressable>); })}</View>
    );
}

function Add({ r, busy, step, onDone }: { r: MyFamilyRow; busy: boolean; step: Step; onDone: () => void }) {
    const [f, setF] = useState({ name: '', phone: '', who: '' });
    const [topics, setTopics] = useState<NewsTopic[]>([]);
    const set = (k: keyof typeof f) => (v: string) => setF((x) => ({ ...x, [k]: v }));
    return (
        <Card title={t`Somebody may know`}><View style={{ gap: 14 }}>
            <Field label={t`Name of this person`} value={f.name} onChangeText={set('name')} maxLength={80} autoComplete="off" />
            <Field label={t`Phone of this person`} value={f.phone} onChangeText={set('phone')} maxLength={30} keyboardType="phone-pad" autoComplete="off" />
            <Field label={t`Who is it?`} value={f.who} onChangeText={set('who')} maxLength={40} autoComplete="off" />
            <Topics value={topics} onChange={setTopics} />
            <T>{t`The hospital never writes about your illness or your results. You can take this back at any time.`}</T>
            <Button label={t`Yes, this person may know`} busy={busy} onPress={() => void step((a) => a.familyAdd(r.link, { for: r.id, ...f, topics }), { kind: 'done', title: t`Written down`, text: t`Tell this person the code. Without it nobody can read the news.` }).then((ok) => { if (ok) onDone(); })} />
            <Button quiet label={t`Back`} onPress={onDone} />
        </View></Card>
    );
}

function One({ r, p, busy, step }: { r: MyFamilyRow; p: MyRelative; busy: boolean; step: Step }) {
    const [change, setChange] = useState(false);
    const [topics, setTopics] = useState(p.topics);
    const [all, setAll] = useState(false);
    const changed: Message = { kind: 'done', title: t`Changed`, text: t`It counts from this moment.` };
    return (
        <Card title={p.name} note={[p.who, p.phone].filter(Boolean).join(', ')}><View style={{ gap: 10 }}>
            <T look="strong">{p.yes ? t`Gets news` : t`Gets no news`}</T>
            {p.yes && !change && p.topics.map((k) => <T key={k}>{topicWords(k)}</T>)}
            {p.yes && !change && (p.stopped ? <T>{t`Closed after five wrong codes. Make a new code.`}</T> : p.code && <><T>{t`Tell ${p.name} this code, best by voice:`}</T><T look="title">{shownNewsCode(p.code)}</T></>)}
            {change ? <><Topics value={topics} onChange={setTopics} />{topics.length > 0 && <Button label={t`Save`} busy={busy} onPress={() => void step((a) => a.familyChange(r.link, p.id, topics), changed).then((ok) => { if (ok) setChange(false); })} />}<Button quiet label={t`Back`} onPress={() => setChange(false)} /></> : (
                <>
                    {p.yes && <Button quiet icon={X} label={t`No more news`} about={p.name} busy={busy} onPress={() => void step((a) => a.familyStop(r.link, p.id), { kind: 'done', title: t`No more news`, text: t`The page of this person is closed now.` })} />}
                    <Button quiet label={p.yes ? t`Change` : t`Yes again`} about={p.name} onPress={() => setChange(true)} />
                    {p.yes && <Button quiet icon={KeyRound} label={t`New code`} about={p.name} busy={busy} onPress={() => void step((a) => a.familyCode(r.link, p.id), { kind: 'done', title: t`There is a new code`, text: t`The old code and the old link do not work any more. The next message brings a new link.` })} />}
                </>)}
            {p.told.length > 0 && <Button quiet label={`${t`What ${p.name} was told`} (${p.told.length})`} onPress={() => setAll(!all)} />}
            {all && p.told.map((n) => <View key={n.id}><T>{newsText(n, r.who)}</T><T look="mute">{shortDay(n.at.slice(0, 10))}, {n.at.slice(11)}</T></View>)}
        </View></Card>
    );
}

function Visiting({ v, today }: { v: Visits; today: string }) {
    const now = visitsOn(v, today);
    return (
        <Card title={t`When people may visit`}><View style={{ gap: 6 }}>
            <T look="strong">{t`Today`}: {now.different ?? (now.hours.length ? now.hours.map((h) => `${h.from}–${h.until}`).join(', ') : v.hours.length ? t`No visits today` : t`Ask the ward`)}</T>
            {v.hours.map((h, i) => <T key={i}>{daysInWords(h.days)}: {h.from}–{h.until}</T>)}
            {v.people !== null && <T>{v.people === 1 ? t`One visitor at a time.` : t`At most ${v.people} visitors at a time.`}</T>}
            {!!v.words && <T>{v.words}</T>}
            {v.breaks.map((b, i) => <T key={i}><T look="strong">{b.from === b.until ? shortDay(b.from) : t`${shortDay(b.from)} to ${shortDay(b.until)}`}</T> {b.words}</T>)}
        </View></Card>
    );
}

/** Who may be told while I am in hospital: the same rules and words as on the website. */
export default function FamilyNews() {
    const { api, signOut } = useSession();
    const router = useRouter();
    const { data, setData, message, busy, again } = useLoad((a) => a.familyNews());
    const [told, setTold] = useState<Message | null>(null);
    const [working, setWorking] = useState(false);
    const [adds, setAdds] = useState('');
    const step: Step = async (work, done) => {
        setWorking(true); setTold(null);
        try { setData(await work(api)); setTold(done); return true; } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else setTold(e.shown);
            return false;
        } finally { setWorking(false); }
    };
    return (
        <Screen under={t`Your stay`} title={t`Who may be told`} message={told ?? message} busy={busy} again={again}>
            {!data && !busy && <Button label={t`Try again`} onPress={() => void again()} />}
            {data?.rows.map((r) => { const many = r.people.filter((p) => p.yes).length; return (
                <View key={r.id} style={{ gap: 16 }}>
                    <Panel><T look="title">{many === 0 ? t`Nobody is told anything` : many === 1 ? t`One person gets news` : t`${many} people get news`}</T><T>{r.day ? shortDay(r.day) : t`now`}, {r.centre}</T><T>{t`${r.centre} tells your family only what you allow. Without your yes, not even that ${r.who} is there.`}</T></Panel>
                    {r.people.map((p) => <One key={`${p.id}${p.yes}${p.topics.join()}`} r={r} p={p} busy={working} step={step} />)}
                    {adds === r.id ? <Add r={r} busy={working} step={step} onDone={() => setAdds('')} /> : r.people.length < data.most ? <Button icon={UserPlus} label={t`Somebody may know`} onPress={() => setAdds(r.id)} /> : <T>{t`At most ${data.most} people. Ask them to tell the others.`}</T>}
                    {r.visits && <Visiting v={r.visits} today={r.today} />}
                </View>); })}
            {data?.rows.length === 0 && <Card title={t`Nothing to decide now`}><T>{t`When you are in hospital, or a day is planned, and the hospital sends news to families, you decide here who may be told. For that you need a code from the hospital once.`}</T></Card>}
            {data && <Button quiet label={t`Your stay`} onPress={() => router.navigate('/stay')} />}
        </Screen>
    );
}
