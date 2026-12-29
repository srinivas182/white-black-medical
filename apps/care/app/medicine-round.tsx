import { closedWords, dueTime, givingHead, isLateSlot, openSlot, roundHours, roundNow, sinceWords, slotLook, type RoundRow, type RoundSlot } from '@bwm/domain/medicine-round';
import { Button, Card, Chips, Panel, Screen, T, Tiles, useLoad } from '@bwm/mobile';
import { CalendarClock, Check, CircleHelp, Eye } from '@bwm/mobile/icons';
import { useFocusEffect, useRouter } from 'expo-router';
import { useCallback, useState } from 'react';
import { View } from 'react-native';
import { box } from '../follow';
import { useRefused, useWork } from '../work';
import { Prepared } from './give';

const slotSays = (s: RoundSlot, now: string) => `${s.title}, ${s.how}. ${dueTime(s.due, now)}${openSlot(s) ? `, ${sinceWords(s.minutes)}${isLateSlot(s) ? `, ${slotLook[s.state].words.toLowerCase()}` : ''}` : ''}${s.later ? `. Later: ${s.later}` : ''}${s.closed ? `. ${closedWords[s.closed].title}` : ''}`;

/** Who gets what: now, and by the hour. */
export default function MedicineRound() {
    const { place } = useWork();
    const router = useRouter();
    const { data, message, busy, again } = useLoad((a) => a.medicineRound(place.id), useRefused());
    useFocusEffect(useCallback(() => { void again(); }, [])); // eslint-disable-line react-hooks/exhaustive-deps
    const [who, setWho] = useState<'' | 'mine' | 'all'>('');
    const b = data?.page;
    const mine = b?.rows.filter((r) => r.mine) ?? [];
    const whose = who || (mine.length > 0 ? 'mine' : 'all');
    const rows = whose === 'mine' ? mine : b?.rows ?? [];
    const now = rows.flatMap((r) => r.slots.filter(openSlot));
    const head = b && givingHead(rows, b.ready);
    const open = (r: RoundRow) => router.push({ pathname: '/give', params: { stay: r.id } });
    const seconds = b?.ready.filter((r) => (r.mine ? r.second !== null : r.second === null)) ?? [];
    return (
        <Screen under={place.name} title="Medicine round" message={message} busy={busy && !b} again={again}>
            {b && head && <>
                <Panel area={now.some(isLateSlot) ? 'store' : 'centres'}><T look="title">{head.title}</T><T>{head.text}</T><T look="mute">{`Fresh at ${b.at.slice(11)}`}</T></Panel>
                <Chips name="Whose patients?" options={{ mine: `Mine (${mine.length})`, all: `Everybody (${b.rows.length})` }} value={whose} onChange={(v) => setWho(v as 'mine' | 'all')} />
                {seconds.length > 0 && <Card title="Prepared" note="Two people, before it is given">{seconds.map((g) => <Prepared key={g.id} g={g} stay={g.stay} title={g.name} text={`${g.medicine}${g.place ? `. ${g.place}` : ''}`} onDone={() => void again()} />)}</Card>}
                <Card title="Now" note="The longest wait first">{now.length === 0 && <T>Nobody waits for a medicine.</T>}
                    {roundNow(rows).map((r) => <View key={r.id} style={{ ...box, ...(r.slots.some(isLateSlot) && { borderColor: '#c81c37', backgroundColor: '#fff5f6' }) }}><T look="head">{r.name}</T><T look="mute">{[r.place, r.nurse ?? 'nobody looks after this person'].filter(Boolean).join(', ')}</T>{r.nothing && <T look="strong">Nothing by mouth</T>}
                        {r.slots.filter(openSlot).map((s) => <T key={`${s.medicine}${s.due}`}>{slotSays(s, b.at)}</T>)}<Button label={b.can.give ? 'Go to this patient' : 'Open'} about={r.name} onPress={() => open(r)} /></View>)}</Card>
                <Card title="By the hour" note="The next 12 hours">{roundHours(rows).length === 0 && <T>Nothing more comes.</T>}
                    {roundHours(rows).map((h) => <View key={h.hour} style={{ gap: 8 }}><T look="head">{dueTime(`${h.hour}:00`, b.at)}</T>{h.people.map(({ row: r, slots }) => <View key={r.id} style={box}><T look="strong">{`${r.name}${r.place ? `, ${r.place}` : ''}`}</T>{slots.map((s) => <T key={`${s.medicine}${s.due}`}>{slotSays(s, b.at)}</T>)}<Button quiet label="Open" about={`${r.name}, ${dueTime(`${h.hour}:00`, b.at)}`} onPress={() => open(r)} /></View>)}</View>)}</Card>
                <Tiles tiles={[{ area: 'day', icon: CalendarClock, value: String(now.length), label: 'To give now' }, { area: 'control', icon: Eye, value: String(b.ready.length), label: 'Prepared' }, { area: 'money', icon: Check, value: String(b.day.given), label: 'Given in 24 hours' }, { area: 'setup', icon: CircleHelp, value: String(b.day.refused + b.day.not), label: 'Refused or not given' }]} />
                {!b.rule && <T look="mute">Your hospital has signed no rule. So nothing is called late here.</T>}
            </>}
            {!b && message && <Button label="Try again" onPress={() => void again()} />}
        </Screen>
    );
}
