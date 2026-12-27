import { ApiError, type Api, type Message } from '@bwm/api';
import { cardPoints, cardStart, spacedCode, tripRules, type CardPart, type CardPerson, type MyCards, type NewCard } from '@bwm/domain/trips';
import { say, t } from '@bwm/domain/words';
import { Button, Card, Chips, Field, Panel, Screen, T, Tiles, dayText, useArea, useLoad, useSession } from '@bwm/mobile';
import { Eye, HeartPulse, Pencil, Phone, Pill, Plus, ShieldCheck, Siren, Square, SquareCheckBig, X } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Pressable, View } from 'react-native';
import { SvgXml } from 'react-native-svg';

const parts: Record<CardPart, { title: string; ask: string; hint: string }> = {
    allergies: { title: 'You must not get', ask: 'What must you not get?', hint: 'For example: penicillin' },
    medicines: { title: 'You take', ask: 'Which medicines do you take?', hint: 'Only what a crew should know' },
    illnesses: { title: 'You have', ask: 'Which long illnesses do you have?', hint: 'In your own words' },
};
const keys = Object.keys(parts) as CardPart[];

function Tick({ on, label, onPress }: { on: boolean; label: string; onPress: () => void }) {
    const c = useArea();
    return <Pressable accessibilityRole="checkbox" accessibilityLabel={label} accessibilityState={{ checked: on }} aria-checked={on} onPress={onPress} style={{ minHeight: 54, flexDirection: 'row', alignItems: 'center', gap: 12, borderRadius: 18, borderWidth: 2, borderColor: on ? c.base : '#dfe3ee', padding: 12 }}>{on ? <SquareCheckBig size={24} color={c.base} /> : <Square size={24} color="#5b6278" />}<T look="strong" style={{ flex: 1 }}>{label}</T></Pressable>;
}

/** One list, line by line. What stands in the passport is only offered. */
function Lines({ part, lines, offers, onChange }: { part: CardPart; lines: string[]; offers: string[]; onChange: (lines: string[]) => void }) {
    const [text, setText] = useState('');
    const add = (line: string) => { const l = line.trim(); if (l && !lines.includes(l) && lines.length < tripRules.mostRows) onChange([...lines, l]); setText(''); };
    const left = offers.filter((o) => !lines.includes(o));
    return (
        <Card title={say(parts[part].ask)}>
            {lines.map((l) => <View key={l} style={{ flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: '#e7ebff', borderRadius: 16, paddingLeft: 14 }}><T look="strong" style={{ flex: 1 }}>{l}</T><Pressable accessibilityRole="button" accessibilityLabel={t`Take away ${l}`} onPress={() => onChange(lines.filter((x) => x !== l))} style={{ width: 48, height: 48, alignItems: 'center', justifyContent: 'center' }}><X size={20} /></Pressable></View>)}
            {left.length > 0 && <><T look="mute">{t`From your passport. Tap what a crew may read:`}</T>{left.map((o) => <Button key={o} quiet icon={Plus} label={o} onPress={() => add(o)} />)}</>}
            <Field label={t`One more`} placeholder={say(parts[part].hint)} value={text} onChangeText={setText} maxLength={100} autoComplete="off" returnKeyType="done" onSubmitEditing={() => add(text)} />
            <Button quiet icon={Plus} label={t`Add`} about={say(parts[part].title)} onPress={() => add(text)} />
        </Card>
    );
}

function Write({ p, busy, wrong, onSave, onBack }: { p: CardPerson; busy: boolean; wrong: Record<string, string>; onSave: (c: NewCard) => void; onBack: () => void }) {
    const [d, setD] = useState<NewCard>(cardStart(p));
    const person = (i: number, now: Partial<NewCard['contacts'][number]>) => setD({ ...d, contacts: d.contacts.map((c, n) => (n === i ? { ...c, ...now } : c)) });
    const first = Object.values(wrong)[0];
    return (
        <>
            <View style={{ backgroundColor: '#fff1cf', borderRadius: 18, padding: 13 }}><T>{t`Something is private, for example HIV or your mental health? It stands on the card only when you write it. The name of a medicine can say it too.`}</T></View>
            {keys.map((k) => <Lines key={k} part={k} lines={d[k]} offers={k === 'illnesses' ? [] : p.offers[k]} onChange={(l) => setD({ ...d, [k]: l })} />)}
            <Field label={t`Something else a crew has to know?`} placeholder={t`For example: I do not hear well`} value={d.more} onChangeText={(more) => setD({ ...d, more })} maxLength={300} multiline />
            <Card title={t`Whom should they call?`} note={t`Ask these people first.`}>
                {d.contacts.map((c, i) => <View key={i} style={{ gap: 10 }}><Field label={t`Name`} value={c.name} onChangeText={(name) => person(i, { name })} autoComplete="off" /><Field label={t`Who is it?`} placeholder={t`For example: my sister`} value={c.who} onChangeText={(who) => person(i, { who })} autoComplete="off" /><Field label={t`Phone`} value={c.phone} onChangeText={(phone) => person(i, { phone })} keyboardType="phone-pad" autoComplete="off" /><Button quiet icon={X} label={t`Take away`} onPress={() => setD({ ...d, contacts: d.contacts.filter((_, n) => n !== i) })} /></View>)}
                {d.contacts.length < tripRules.mostContacts && <Button quiet icon={Plus} label={t`Add a person to call`} onPress={() => setD({ ...d, contacts: [...d.contacts, { name: '', who: '', phone: '' }] })} />}
            </Card>
            <Card title={t`Before you say yes`}>
                {cardPoints.map((x) => <T key={x}>{`•  ${say(x)}`}</T>)}
                {p.private && <T look="strong">{t`${p.name} is 12 years or older. Decide this together. You will see that the card was opened, not where.`}</T>}
                <Tick on={d.yes} label={t`I have read it, and I say yes`} onPress={() => setD({ ...d, yes: !d.yes })} />
                {p.adult && <Tick on={d.asked} label={t`${p.name} is an adult. I asked, and the answer is yes.`} onPress={() => setD({ ...d, asked: !d.asked })} />}
                {!!first && <T look="strong" accessibilityRole="alert" style={{ color: '#a3122a' }}>{first}</T>}
            </Card>
            <Button icon={ShieldCheck} label={t`Save the card`} busy={busy} onPress={() => onSave(d)} />
            <Button quiet label={t`Back`} onPress={onBack} />
        </>
    );
}

/** What a crew may read when you cannot speak. */
export default function Emergency() {
    const { api, signOut } = useSession();
    const router = useRouter();
    const { data, setData, message, busy, again } = useLoad((a) => a.myCards());
    const [who, setWho] = useState('');
    const [at, setAt] = useState<'write' | 'off' | 'number' | null>(null);
    const [told, setTold] = useState<Message | null>(null);
    const [wrong, setWrong] = useState<Record<string, string>>({});
    const [working, setWorking] = useState(false);
    const step = async (work: (a: Api) => Promise<{ mine: MyCards }>, done: Message) => {
        setWorking(true); setTold(null); setWrong({});
        try { setData(await work(api)); setTold(done); setAt(null); } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else if (Object.keys(e.fields).length) setWrong(e.fields); else setTold(e.shown);
        } finally { setWorking(false); }
    };
    const people = data?.mine.people ?? [];
    const p = people.find((x) => x.id === who) ?? people[0];
    const c = p?.card;
    if (!data) return <Screen under={t`One moment`} title={t`Emergency card`} message={message} busy={busy} again={again}>{!busy && <Button label={t`Try again`} onPress={() => void again()} />}</Screen>;
    if (!p) return <Screen under={t`First step`} title={t`Emergency card`}><Panel><T look="title">{t`First tell us who you are`}</T><Button label={t`Start`} onPress={() => router.navigate('/add')} /></Panel></Screen>;
    return (
        <Screen under={t`What a crew may read when you cannot speak`} title={t`Emergency card`} message={told ?? message} busy={busy} again={again}>
            {people.length > 1 && at !== 'write' && <Chips name={t`Whose card`} options={Object.fromEntries(people.map((x) => [x.id, x.name]))} value={p.id} onChange={(k) => { setWho(k); setAt(null); setTold(null); }} />}
            {at === 'write' ? <Write key={p.id} p={p} busy={working} wrong={wrong} onBack={() => setAt(null)} onSave={(card) => void step((a) => a.saveCard(p.id, card), { kind: 'done', title: t`The card is ready`, text: t`Keep a picture of it on your phone, or print it from the website. A crew needs the number.` })} />
                : !c ? <Panel area="store"><T look="title">{t`Help a crew to help you`}</T><T style={{ fontSize: 18 }}>{t`You choose what stands on the card. It opens only with its number, and you see who opened it.`}</T><Button icon={Siren} label={t`Make the card`} onPress={() => { setTold(null); setAt('write'); }} /></Panel>
                : <>
                    <View style={{ borderWidth: 3, borderColor: '#c81c37', borderRadius: 26, padding: 16, gap: 10, backgroundColor: '#fff' }}>
                        <T look="title">{p.name}</T><T>{t`Born ${dayText(p.birthDate)}`}</T>
                        <View accessible accessibilityRole="image" accessibilityLabel={t`Code of the card`} style={{ alignSelf: 'center', width: 190, height: 190 }}><SvgXml xml={atob(c.picture.split(',')[1]!).replace(/^<\?xml[^>]*\?>/, '')} width="100%" height="100%" /></View>
                        <T testID="card-code" look="title" style={{ fontSize: 30, textAlign: 'center' }}>{spacedCode(c.code)}</T>
                        {keys.map((k) => <View key={k} accessible><T look="mute">{say(parts[k].title)}</T><T look="strong">{c[k].length ? c[k].join('; ') : t`Nothing is written`}</T></View>)}{!!c.more && <T>{c.more}</T>}
                        {c.contacts.map((x) => <View key={x.phone} accessible><T look="mute">{t`Call`}</T><T look="strong">{`${x.name}${x.who ? `, ${x.who}` : ''}: ${x.phone}`}</T></View>)}
                    </View>
                    <Tiles tiles={[{ area: 'store', icon: HeartPulse, value: String(c.allergies.length), label: t`Must not get` }, { area: 'money', icon: Pill, value: String(c.medicines.length), label: t`Medicines` }, { area: 'centres', icon: Phone, value: String(c.contacts.length), label: t`To call` }, { area: 'control', icon: Eye, value: String(p.looks.length), label: t`Opened` }]} />
                    <Card title={t`Who opened it`}>{p.looks.length ? p.looks.map((l) => <View key={l.id} accessible><T look="strong">{`${dayText(l.at.slice(0, 10))}, ${l.at.slice(11)}`}</T><T>{l.by ? `${l.by}. ${say(l.reason ?? '')}` : t`Opened. Where and why is private.`}</T></View>) : <T>{t`Nobody yet.`}</T>}</Card>
                    {at === null && <><Button icon={Pencil} label={t`Change the card`} onPress={() => { setTold(null); setAt('write'); }} /><Button quiet label={t`I lost the card`} onPress={() => setAt('number')} /><Button quiet label={t`Delete the card`} onPress={() => setAt('off')} /></>}
                    {at === 'number' && <Card title={t`I lost the card`}><T>{t`The card gets a new number. The old one opens nothing any more. Then print it again.`}</T><Button label={t`Give it a new number`} busy={working} onPress={() => void step((a) => a.newCardNumber(p.id), { kind: 'done', title: t`The card has a new number`, text: t`The old one opens nothing any more. Throw old papers away.` })} /><Button quiet label={t`Back`} onPress={() => setAt(null)} /></Card>}
                    {at === 'off' && <Card title={t`Delete the card`}><T>{t`Nobody can open it any more, and the words are erased here.`}</T><Button label={t`Yes, delete it`} busy={working} onPress={() => void step((a) => a.deleteCard(p.id), { kind: 'done', title: t`The card is deleted`, text: t`Nobody can open it any more. A paper with your words still says them.` })} /><Button quiet label={t`Keep it`} onPress={() => setAt(null)} /></Card>}
                    <T look="mute">{t`Fill in the emergency information of your phone too. Any crew can read that from the locked screen, also without our program.`}</T>
                </>}
        </Screen>
    );
}
