import { piles, whenWords } from '@bwm/domain/follow';
import { sampleSays } from '@bwm/domain/lab';
import { Button, Card, Panel, Screen, T, Tiles, useLoad } from '@bwm/mobile';
import { CalendarClock, CalendarDays, Clock, TestTubes } from '@bwm/mobile/icons';
import { useFocusEffect, useRouter } from 'expo-router';
import { useCallback } from 'react';
import { View } from 'react-native';
import { box, FollowItem, ReportItem } from '../follow';
import { day } from '../patient-words';
import { useRefused, useWork } from '../work';

/** Everything that this person has to do for patients. */
export default function Follow() {
    const { place } = useWork();
    const router = useRouter();
    const { data, message, busy, again } = useLoad((a) => a.followUps(place.id), useRefused());
    // Back from a story: the list can have changed.
    useFocusEffect(useCallback(() => { void again(); }, [])); // eslint-disable-line react-hooks/exhaustive-deps
    const p = data?.page;
    const mine = p?.urgent.filter((u) => u.mine) ?? [];
    const reports = p?.reports ?? [];
    const needs = mine.length + reports.filter((r) => r.call && r.mine).length;
    const now = p ? p.numbers.late + p.numbers.today : 0;
    return (
        <Screen under={place.name} title="Follow-up" message={message} busy={busy} again={again}>
            {p && <>
                <Panel area="day"><T look="title">{needs ? `${needs} ${needs === 1 ? 'result needs' : 'results need'} you now` : now ? `${now} to do today` : reports.length ? `${reports.length} ${reports.length === 1 ? 'report' : 'reports'} to read` : 'Nothing waits today'}</T><T>New ones come from your notes, your orders and the results that you show to patients.</T></Panel>
                {p.urgent.map((u) => <View key={u.id} accessibilityRole="alert" style={{ ...box, borderColor: '#c81c37', backgroundColor: '#fff5f6' }}><T look="head">{u.patient}</T><T>{`${u.test}, out for ${u.minutes} min. ${u.mine ? 'It stands with you now' : `With ${u.holder || 'nobody'}`}`}</T><Button label="Read it now" about={u.patient} onPress={() => router.push({ pathname: '/story', params: { patient: u.patientId } })} /></View>)}
                {reports.map((r) => <ReportItem key={r.id} r={r} onDone={() => void again()} />)}
                <Tiles tiles={[{ area: 'support', icon: Clock, value: String(p.numbers.late), label: 'Late' }, { area: 'day', icon: CalendarClock, value: String(p.numbers.today), label: 'Today' }, { area: 'centres', icon: CalendarDays, value: String(p.numbers.later), label: 'Later' }, { area: 'setup', icon: TestTubes, value: String(p.numbers.tests), label: 'No result yet' }]} />
                {piles(p.rows, p.today).map((x) => <Card key={x.when} title={whenWords[x.when]}>{x.rows.map((r) => <FollowItem key={r.id} r={r} people={p.people} today={p.today} onDone={() => void again()} />)}</Card>)}
                {p.tests.length > 0 && <Card title="Tests without a result" note="What you ordered in the last 90 days">{p.tests.map((t) => <View key={t.id} style={box}><T look="head">{t.patient}</T><T>{t.tests.join(', ')}</T><T look="mute">{`${sampleSays({ state: t.state, late: false })}, ordered ${day(t.ordered)}`}</T></View>)}</Card>}
            </>}
            {!p && message && <Button label="Try again" onPress={() => void again()} />}
        </Screen>
    );
}
