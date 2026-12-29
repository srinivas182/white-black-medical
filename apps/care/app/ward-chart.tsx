import { callWords, clockWords, inOrder, olderScore, partTitle, scoreSign, silentWords, wantsDoctor, whenOf } from '@bwm/domain/ward-nurse';
import { dues } from '@bwm/domain/ward-round';
import { newKey } from '@bwm/domain/bill';
import { numberText, shownValues, trendFrom, trendOf, trends } from '@bwm/domain/vitals';
import { ApiError, type Message } from '@bwm/api';
import { Button, Card, Chips, Field, Panel, Screen, T, Trend, useLoad, useSession } from '@bwm/mobile';
import { HeartPulse, PhoneCall } from '@bwm/mobile/icons';
import { useFocusEffect, useLocalSearchParams, useRouter } from 'expo-router';
import { useCallback, useState } from 'react';
import { View } from 'react-native';
import { box } from '../follow';
import { MeasureForm } from '../measure-form';
import { useStep } from '../step';
import { at, CallForm, NotTheAlarm } from '../ward-call';
import { WardTaskItem } from '../ward-task';
import { useRefused, useWork } from '../work';

function One({ stay, start }: { stay: string; start: string }) {
    const { place } = useWork();
    const { api, signOut } = useSession();
    const router = useRouter();
    const refused = useRefused();
    const { data, message, busy, again } = useLoad((a) => a.stayChart(place.id, stay), refused);
    const { step, told, working, errors, fixed } = useStep();
    const [said, setSaid] = useState<Message | null>(null);
    const [saves, setSaves] = useState(false);
    const [does, setDoes] = useState(start);
    const [gives, setGives] = useState<{ key: string; to: string; words: string } | null>(null);
    const [picked, setPicked] = useState('');
    useFocusEffect(useCallback(() => { void again(); }, [])); // eslint-disable-line react-hooks/exhaustive-deps
    const c = data?.page;
    const s = c?.score ?? null;
    const live = c?.sets.filter((x) => !x.old && !x.gone) ?? [];
    const todo = c?.tasks.filter((t) => t.end === null) ?? [];
    const drawable = c ? Object.entries(trends).filter(([, t]) => trendOf(c.sets, t.keys).labels.length > 1) : [];
    const shown = drawable.find(([k]) => k === picked) ?? drawable[0];
    const line = c && shown && trendOf(c.sets, shown[1].keys);
    const care = async (kind: 'take' | 'give', more: { to?: string; words?: string; key: string }) => { if (await step(() => api.wardCare(place.id, stay, kind, more), kind === 'take' ? { kind: 'done', title: 'You look after this person now', text: 'Your name stands on the list.' } : { kind: 'done', title: 'Offered to your colleague', text: 'It stays with you until your colleague takes it.' })) { setGives(null); void again(); } };
    return (
        <Screen under={place.name} title="Chart of the ward" message={said ?? told ?? message} busy={busy && !c} again={again}>
            {c && <>
                <Panel area={wantsDoctor(s) ? 'store' : 'centres'}><T look="title">{c.patient.name}</T><T>{`${c.patient.age} years old, file ${c.patient.number}`}</T><T look="strong">{c.place ?? (c.open ? 'No bed' : 'This stay is over')}</T>
                    {s ? <><T look="head">{scoreSign(s).words}</T><T look="strong">{s.words}</T><T look="mute">{`Measured at ${s.at.slice(11)}. ${s.rule}${s.high && s.called ? '. A doctor was called after it' : ''}`}</T>{olderScore(s, c.sets) && <T look="strong">The newest measurement was not complete, so this score is older.</T>}</>
                        : c.silent ? <T><T look="strong">{silentWords[c.silent].title}. </T>{silentWords[c.silent].text}</T>
                        : <T>{live.length === 0 ? 'Nothing was measured yet.' : `No score. Missing: ${inOrder(c.missing).map(partTitle).join(', ')}.`}</T>}
                    {c.open && !does && <><Button quiet={wantsDoctor(s)} icon={HeartPulse} label="Measure" onPress={() => { setSaid(null); setDoes('measure'); }} /><Button quiet={!wantsDoctor(s)} icon={PhoneCall} label="Call a doctor" onPress={() => { setSaid(null); setDoes('call'); }} /></>}</Panel>
                {does === 'measure' && c.open && <MeasureForm asksPregnancy={c.asksPregnancy} note="Without an answer there is no score." ward={{ needs: c.rule ? inOrder(c.rule.needs).map(partTitle).join(', ') : '' }} busy={saves} onBack={() => setDoes('')} save={async (v) => {
                    setSaves(true); setSaid(null);
                    try { setSaid((await api.stayVitals(place.id, stay, v)).message); await again(); return null; } catch (e) {
                        if (!(e instanceof ApiError)) throw e;
                        if (e.signedOut) await signOut(); else if (!refused(e)) setSaid(e.shown);
                        return Object.keys(e.fields).length ? e.fields : { other: e.shown.text };
                    } finally { setSaves(false); }
                }} />}
                {does === 'call' && c.open && <CallForm stay={c.id} doctors={c.doctors.filter((d) => d.id !== c.me)} start={s ? callWords(s, live.find((x) => x.total !== null)) : undefined} onBack={() => setDoes('')} onDone={() => { setDoes(''); void again(); }} />}
                <NotTheAlarm />
                <Card title="What is to do">{todo.length === 0 && <T>Nothing is planned.</T>}{todo.map((t) => <WardTaskItem key={t.id} t={t} stay={c.id} hour={t.at === null ? dues[t.due] : `${at(t.at)}, ${clockWords(t)}`} late={whenOf(t) === 'late'} now={c.now} onDone={() => void again()} />)}</Card>
                <Card title="Who looks after this person"><T>{c.nurse ? (c.nurse.id === c.me ? 'You' : c.nurse.name) : 'Nobody'}{c.offered ? `. Offered to ${c.offered.id === c.me ? 'you' : c.offered.name}` : ''}</T>{c.told && <T>{`${c.told.by} says: ${c.told.words}`}</T>}
                    {c.open && c.nurse?.id !== c.me && <Button quiet={!!c.nurse && c.offered?.id !== c.me} label={c.offered?.id === c.me ? 'I take over' : 'I look after this person'} busy={working} onPress={() => void care('take', { key: newKey() })} />}
                    {c.open && c.nurse?.id === c.me && c.team.length > 0 && (gives ? <><Chips name="To whom?" options={Object.fromEntries(c.team.map((t) => [t.id, t.name]))} value={gives.to} onChange={(to) => { setGives({ ...gives, to }); fixed('to'); }} error={errors.to} /><Field label="What does your colleague have to know?" value={gives.words} onChangeText={(words) => { setGives({ ...gives, words }); fixed('words'); }} maxLength={500} multiline error={errors.words} /><Button label="Offer it" busy={working} onPress={() => void care('give', { ...gives, to: gives.to || undefined })} /><Button quiet label="Back" onPress={() => setGives(null)} /></> : <Button quiet label="Hand over" onPress={() => setGives({ key: newKey(), to: '', words: '' })} />)}</Card>
                {line && shown && <Card title={shown[1].title} note={shown[1].unit}><Chips name="Show over time" options={Object.fromEntries(drawable.map(([k, t]) => [k, t.title]))} value={shown[0]} onChange={setPicked} /><Trend key={shown[0] + line.labels.length} labels={line.labels} lines={line.lines} names={shown[1].keys.length > 1 ? ['Upper', 'Lower'] : [shown[1].title]} from={trendFrom(line.lines)} format={numberText} /></Card>}
                <Card title="Measurements" note="Correct one on the website">{live.length === 0 && <T>Nothing was measured in this stay.</T>}{live.slice(0, 6).map((x) => <View key={x.id} style={box}><T look="head">{at(x.at)}</T><T look="mute">{`${x.by}${x.total === null ? '' : `, score ${x.total}`}`}</T>{shownValues(x.values).map((v) => <T key={v.key}>{`${v.title}: ${v.text}`}</T>)}{x.note && <T>{x.note}</T>}</View>)}</Card>
            </>}
            <Button quiet label="All tasks" onPress={() => router.navigate('/ward-shift')} />
        </Screen>
    );
}

export default function WardChart() {
    const { stay, does } = useLocalSearchParams<{ stay: string; does?: string }>();
    return stay ? <One key={stay} stay={stay} start={does ?? ''} /> : null;
}
