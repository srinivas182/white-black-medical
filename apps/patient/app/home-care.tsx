import { daysFor, doneOf, homeTimes, listWords, whenWords, withTicks, type HomeList, type HomeRow } from '@bwm/domain/home-care';
import { Button, Card, Field, Panel, Screen, T, dayText, useSession } from '@bwm/mobile';
import { Check, CircleStop, HandHeart, Phone, Send, X } from '@bwm/mobile/icons';
import { useState } from 'react';
import { Linking, View } from 'react-native';
import { useHome } from '../ticks';

const box = { gap: 9, borderWidth: 1.5, borderColor: '#dfe3ee', borderRadius: 18, padding: 13 } as const;
const call = (n: string) => void Linking.openURL(`tel:${n.replace(/[^\d+]/g, '')}`).catch(() => undefined);
/** The day on this phone. */
const dayNow = () => { const d = new Date(); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };

function Line({ r, onSay }: { r: HomeRow; onSay: (state: 'done' | 'not', note: string) => void }) {
    const [open, setOpen] = useState(false);
    const [note, setNote] = useState('');
    const name = `${r.what}, ${homeTimes[r.time].toLowerCase()}`;
    const say = (state: 'done' | 'not') => { onSay(state, note.trim()); setOpen(false); setNote(''); };
    return (
        <View style={box}>
            <T look="head">{r.what}</T>
            <T look="mute">{`${homeTimes[r.time]}${r.state ? `. ${r.state === 'done' ? 'Done' : 'Not done'}${r.at ? ` at ${r.at}` : ''}` : ''}`}</T>
            {!!r.note && <T>{r.note}</T>}
            {open ? <>
                <Field label="A short note, if you want" value={note} onChangeText={setNote} maxLength={300} />
                <Button icon={Check} label="It is done" onPress={() => say('done')} /><Button quiet icon={X} label="It was not done" onPress={() => say('not')} /><Button quiet label="Back" onPress={() => setOpen(false)} />
            </> : <>{r.state !== 'done' && <Button icon={Check} label="Done" about={name} onPress={() => say('done')} />}<Button quiet label={r.state ? 'Change' : 'Note'} about={name} onPress={() => setOpen(true)} /></>}
        </View>
    );
}

/** Lists of people whom I help, also without internet. Lists that I gave can be seen and closed here. */
export default function HomeCare() {
    const { api } = useSession();
    const home = useHome();
    const [sure, setSure] = useState<string | null>(null);
    const h = home.page;
    const helping = (l: HomeList) => {
        if (l.state === 'asked') return <Panel key={l.id} area="day"><T look="title">{`${l.person} asks for your help`}</T><T>{`You get a list for each day, until ${dayText(l.until)}. You see nothing else: no illness, no papers, no visits. You can stop at any time.`}</T><Button icon={HandHeart} label="Yes, I help" onPress={() => void home.run(() => api.answerHome(l.id, true))} /><Button quiet label="No, thank you" onPress={() => void home.run(() => api.answerHome(l.id, false))} /></Panel>;
        const list = withTicks({ ...l, days: daysFor(l, dayNow()) }, home.waiting.filter((w) => w.list === l.id));
        const today = list.days[0];
        const n = doneOf(today);
        return (
            <View key={l.id} style={{ gap: 14 }}>
                <Panel area="money"><T look="title">{n.all > 0 && n.done === n.all ? 'All done. Thank you' : `${n.done} of ${n.all} done`}</T><T style={{ fontSize: 18 }}>{`Today with ${l.person}. The list runs until ${dayText(l.until)}.`}</T></Panel>
                <Card title="When to call for help" note="Breathes badly, does not wake up, falls, has strong pain, or you are not sure">
                    {h?.emergency.map((e) => <Button key={e.number} icon={Phone} label={`${e.title} ${e.number}`} onPress={() => call(e.number)} />)}
                    {l.call && <Button quiet icon={Phone} label={`Then ${l.call.name}`} onPress={() => call(l.call!.phone)} />}
                </Card>
                <Card title="Today">{today && today.rows.length > 0 ? today.rows.map((r) => <Line key={r.task + r.time} r={r} onSay={(state, note) => void home.tick(l.id, { task: r.task, day: today.day, time: r.time, state, note })} />) : <T>Nothing stands here for today.</T>}</Card>
                {sure === l.id ? <Card title="Do you stop?" note="The family sees it. Tell them too, so nobody waits"><Button icon={CircleStop} label="Yes, I stop" onPress={() => { setSure(null); void home.run(() => api.stopHome(l.id)); }} /><Button quiet label="Go on helping" onPress={() => setSure(null)} /></Card> : <Button quiet label="I cannot help any more" onPress={() => setSure(l.id)} />}
            </View>
        );
    };
    return (
        <Screen under="A list for each day" title="Help at home" busy={home.busy} again={home.again} message={home.told ?? (home.offline ? { kind: 'stopped', title: 'No internet now', text: 'Go on. We keep each tap and send it later.' } : null)}>
            {home.waiting.length > 0 && <View accessible style={{ flexDirection: 'row', gap: 10, backgroundColor: '#e7ebff', borderRadius: 18, padding: 13 }}><Send size={20} /><T look="strong" style={{ flex: 1 }}>{`${home.waiting.length} ${home.waiting.length === 1 ? 'tap waits' : 'taps wait'} for internet`}</T></View>}
            {home.refused.map((w) => <Card key={w.key} title="This was not taken" note={w.no ?? ''}><Button quiet label="I have read it" onPress={() => { home.drop(w.key); }} /></Card>)}
            {h?.helping.map(helping)}
            {h && h.helping.length === 0 && h.given.length === 0 && <Panel area="money"><T look="title">No list yet</T><T>When somebody asks for your help at home, the list stands here. To give a list yourself, open your pages on the website.</T></Panel>}
            {h?.given.map((l) => (
                <Card key={l.id} title={`${l.helper?.name} helps ${l.person}`} note={`${listWords[l.state]}, until ${dayText(l.until)}`}>
                    {l.state === 'on' && <T look="strong">{`Today: ${doneOf(l.days[0]).done} of ${doneOf(l.days[0]).all} done`}</T>}
                    {l.days[0]?.rows.filter((r) => r.note || r.state === 'not').map((r) => <T key={r.task + r.time}>{`${r.what}. ${r.state === 'not' ? 'Not done. ' : ''}${r.note ?? ''}`}</T>)}
                    {l.tasks.map((t) => <T key={t.id} look="mute">{`${t.what}. ${whenWords(t)}`}</T>)}
                    {['asked', 'on'].includes(l.state) && (sure === l.id ? <><Button icon={CircleStop} label="Yes, close it" onPress={() => { setSure(null); void home.run(() => api.stopHome(l.id)); }} /><Button quiet label="Keep it" onPress={() => setSure(null)} /></> : <Button quiet icon={CircleStop} label={`Close the list of ${l.helper?.name}`} onPress={() => setSure(l.id)} />)}
                </Card>
            ))}
        </Screen>
    );
}
