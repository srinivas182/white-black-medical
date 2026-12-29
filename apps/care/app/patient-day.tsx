import { bellFirst, boardHead, needOrder, needTitles } from '@bwm/domain/hospital-day';
import { minutesWords } from '@bwm/domain/ward-nurse';
import { Button, Card, Chips, Panel, Screen, T, Tiles, useLoad, useSession } from '@bwm/mobile';
import { Check, Clock, HeartPulse, MessageCircle, UserRound } from '@bwm/mobile/icons';
import { useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { View } from 'react-native';
import { box } from '../follow';
import { useStep } from '../step';
import { NotTheAlarm } from '../ward-call';
import { useRefused, useWork } from '../work';

/** What patients need: I come, done. The patient reads the answer on the phone. */
export default function PatientDay() {
    const { place } = useWork();
    const { api } = useSession();
    const { data, message, busy, again } = useLoad((a) => a.patientDay(place.id), useRefused());
    const { step, told, working } = useStep();
    useFocusEffect(useCallback(() => { void again(); const t = setInterval(() => void again(), 20_000); return () => clearInterval(t); }, [])); // eslint-disable-line react-hooks/exhaustive-deps
    const [who, setWho] = useState('');
    const b = data?.page;
    const shows = who || (b?.people.some((p) => p.nurse?.id === b.me) ? 'mine' : 'all');
    const people = b?.people.filter((p) => shows === 'all' || p.nurse === null || p.nurse.id === b.me) ?? [];
    const by = new Map(people.map((p) => [p.id, p]));
    const needs = needOrder(b?.needs.filter((n) => by.has(n.stay)) ?? []);
    const asks = people.reduce((n, p) => n + p.questions, 0);
    const head = b && boardHead(needs, asks);
    const send = (stay: string, id: string, s: 'coming' | 'done') => void step(() => api.patientNeed(place.id, stay, id, s), s === 'coming' ? { kind: 'done', title: 'The patient knows that you come', text: 'Your name stands there.' } : { kind: 'done', title: 'Done', text: 'With your name and the time.' }).then((ok) => { if (ok) void again(); });
    return (
        <Screen under={place.name} title="Wishes of patients" message={told ?? message} busy={busy && !b} again={again}>
            {b && head && <>
                <Panel area={needs.some((n) => bellFirst(n.kind) && !n.coming) ? 'store' : 'support'}><T look="title">{head.title}</T><T>{head.text}</T><T look="mute">{`Fresh at ${b.at}`}</T></Panel>
                <Chips name="Whose wishes?" options={{ mine: 'My people, and those without a nurse', all: `Everybody (${b.people.length}), ${needOrder(b.needs).length} open` }} value={shows} onChange={(v) => setWho(v)} />
                {needs.length === 0 && <Card title="Nothing is open"><T>Nobody needs anything now.</T></Card>}
                {needs.map((n) => { const p = by.get(n.stay)!; const title = needTitles[n.kind].title; return (
                    <View key={n.id} style={{ ...box, ...(bellFirst(n.kind) && !n.coming && { borderColor: '#c81c37', backgroundColor: '#fff5f6' }) }}><T look="head">{title}</T><T>{[p.name, p.place].filter(Boolean).join(', ')}</T>{!!n.words && <T>{n.words}</T>}{!p.eats && n.kind === 'water' && <T look="strong">Nothing by mouth now. Bring nothing to drink.</T>}<T look="mute">{`${n.minutes < 1 ? 'Just now' : `${minutesWords(n.minutes)} ago`}${n.coming ? `. ${n.coming.by} comes` : ''}`}</T>
                        {!n.coming && <Button label="I come" about={`${title}, ${p.name}`} busy={working} onPress={() => send(n.stay, n.id, 'coming')} />}<Button quiet={!n.coming} icon={Check} label="Done" about={`${title}, ${p.name}`} busy={working} onPress={() => send(n.stay, n.id, 'done')} /></View>); })}
                <Tiles tiles={[{ area: 'support', icon: HeartPulse, value: String(needs.length), label: 'Open wishes' }, { area: 'control', icon: MessageCircle, value: String(asks), label: 'Questions for the round' }, { area: 'day', icon: Clock, value: b.middle === null ? 'None' : `${b.middle} min`, label: 'Until somebody comes', note: '7 days' }, { area: 'money', icon: UserRound, value: String(people.filter((p) => !p.chosen).length), label: 'Have not chosen a meal' }]} />
                <NotTheAlarm />
                <T look="mute">Meals, and what a patient may know about the day, stand on the website.</T>
            </>}
            {!b && message && <Button label="Try again" onPress={() => void again()} />}
        </Screen>
    );
}
