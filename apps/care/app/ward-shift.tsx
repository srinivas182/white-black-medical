import { clockWords, scoreSign, shiftHead, shiftOrder, wantsDoctor, whenOf, whenWords, type ShiftPerson, type ShiftTask, type When } from '@bwm/domain/ward-nurse';
import { dues } from '@bwm/domain/ward-round';
import { Button, Card, Chips, Panel, Screen, T, Tiles, useLoad } from '@bwm/mobile';
import { CalendarClock, Check, Clock, HeartPulse, PhoneCall, UserRound } from '@bwm/mobile/icons';
import { useFocusEffect, useRouter } from 'expo-router';
import { useCallback, useState } from 'react';
import { View } from 'react-native';
import { box } from '../follow';
import { NotTheAlarm } from '../ward-call';
import { WardTaskItem } from '../ward-task';
import { useRefused, useWork } from '../work';

/** The list of the shift: late, now, later. It asks again by itself while somebody looks. */
export default function WardShift() {
    const { place } = useWork();
    const router = useRouter();
    const { data, message, busy, again } = useLoad((a) => a.wardShift(place.id), useRefused());
    useFocusEffect(useCallback(() => { void again(); const t = setInterval(() => void again(), 30_000); return () => clearInterval(t); }, [])); // eslint-disable-line react-hooks/exhaustive-deps
    const [who, setWho] = useState<'mine' | 'all' | ''>('');
    const b = data?.page;
    const mine = b?.people.filter((p) => p.nurse?.id === b.me || p.offered?.id === b.me) ?? [];
    const shows = who || (mine.length ? 'mine' : 'all');
    const people = b ? (shows === 'mine' ? mine : b.people) : [];
    const by = new Map(people.map((p) => [p.id, p]));
    const tasks = b?.tasks.filter((t) => by.has(t.stay)) ?? [];
    const of = (w: When) => tasks.filter((t) => whenOf(t) === w);
    const head = b && shiftHead({ people, tasks, me: b.me });
    const call = people.find((p) => wantsDoctor(p.score));
    const open = (stay: string, does = '') => router.push({ pathname: '/ward-chart', params: { stay, does } });
    const hour = (t: ShiftTask) => (t.at === null ? dues[t.due] : `${t.at.slice(11)}, ${clockWords(t)}`);
    const says = (p: ShiftPerson) => (p.offered?.id === b?.me ? `Offered to you by ${p.offered!.by}` : p.nurse === null ? 'Nobody looks after this person' : p.nurse.id === b?.me ? 'You look after this person' : p.nurse.name);
    return (
        <Screen under={place.name} title="Tasks by the hour" message={message} busy={busy && !b} again={again}>
            {b && head && <>
                <Panel area={call ? 'store' : 'centres'}><T look="title">{head.title}</T><T>{head.text}</T><T look="mute">{`Fresh at ${b.at}`}</T>{call && <Button icon={PhoneCall} label="Call a doctor" onPress={() => open(call.id, 'call')} />}</Panel>
                <Chips name="Whose tasks?" options={{ mine: `My people (${mine.length})`, all: `Everybody (${b.people.length})` }} value={shows} onChange={(v) => setWho(v as 'mine' | 'all')} />
                <Tiles tiles={[{ area: 'store', icon: CalendarClock, value: String(of('late').length), label: 'Late' }, { area: 'day', icon: Clock, value: String(of('now').length), label: 'Now', note: 'Within the next hour' }, { area: 'centres', icon: UserRound, value: String(people.filter((p) => p.nurse === null).length), label: 'Without a nurse' }, { area: 'money', icon: Check, value: String(b.done), label: 'Done', note: 'All of the ward, 12 hours' }]} />
                {(['late', 'now', 'next', 'none'] as When[]).filter((w) => w === 'now' || of(w).length > 0).map((w) => <Card key={w} title={whenWords[w].title} note={whenWords[w].note}>
                    {of(w).length === 0 && <T>{whenWords[w].empty}</T>}
                    {of(w).slice(0, 20).map((t) => { const p = by.get(t.stay)!; return <WardTaskItem key={t.id} t={t} stay={t.stay} hour={hour(t)} late={w === 'late'} who={[p.name, p.place].filter(Boolean).join(', ')} now={b.now} onMeasure={() => open(t.stay, 'measure')} onDone={() => void again()} />; })}
                    {of(w).length > 20 && <T look="mute">{`${of(w).length - 20} more. Open the person.`}</T>}</Card>)}
                <Card title="People">{people.length === 0 && <T>Nobody here.</T>}{shiftOrder(people, b.me).map((p) => <View key={p.id} style={box}><T look="head">{p.name}</T><T>{p.place ?? 'No bed'}</T><T look={p.nurse ? 'mute' : 'strong'}>{says(p)}</T>{p.score && <T look="strong">{scoreSign(p.score).words}{p.score.high ? `. ${p.score.called ? 'A doctor was called' : p.score.words}` : ''}</T>}<Button quiet icon={HeartPulse} label="Open" about={p.name} onPress={() => open(p.id)} /></View>)}
                    {b.elsewhere > 0 && <T look="mute">{`${b.elsewhere} more on other wards.`}</T>}</Card>
                <NotTheAlarm />
            </>}
            {!b && message && <Button label="Try again" onPress={() => void again()} />}
        </Screen>
    );
}
