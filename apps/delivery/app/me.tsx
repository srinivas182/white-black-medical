import { dutyTitle } from '@bwm/domain/delivery';
import { Button, Card, Panel, Screen, T } from '@bwm/mobile';
import { ArrowLeftRight, CircleQuestionMark, Phone, Trash2, WifiOff } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';
import { call } from '../map';
import { useSteps } from '../steps';
import { useWork } from '../work';

export default function Me() {
    const { place, home, leave } = useWork();
    const { waiting, refused, again, drop } = useSteps();
    const router = useRouter();
    const [sure, setSure] = useState('');
    const [busy, setBusy] = useState(false);
    const at = (iso: string) => { const d = new Date(iso); return `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`; };
    return (
        <Screen under={`${place.vendor}, ${place.branch}`} title="Me" message={waiting.length > 0 ? { kind: 'stopped', title: `${waiting.length} ${waiting.length === 1 ? 'step waits' : 'steps wait'} for internet`, text: 'Do not sign out before they are sent.' } : null}>
            <Panel><T look="title">{home.me}</T><T style={{ fontSize: 18 }}>{place.duties.map(dutyTitle).join(', ')}</T></Panel>
            {waiting.length > 0 && <Card title="Wait for internet" note="They go out by themselves">{waiting.map((s) => <View key={s.key}><T look="head">{s.title}</T><T look="mute">{`At ${at(s.at)}`}</T></View>)}<Button icon={WifiOff} label="Send them now" busy={busy} onPress={() => { setBusy(true); void again().finally(() => setBusy(false)); }} /></Card>}
            {refused.map((s) => <Card key={s.key} title={`Not taken: ${s.title}`} note={`At ${at(s.at)}`}><T>{s.no}</T><Button icon={Phone} label="Call the office" onPress={() => call(home.office)} />{sure === s.key ? <Button quiet icon={Trash2} label="Yes, the office knows it" onPress={() => drop(s.key)} /> : <Button quiet label="Take it off this list" onPress={() => setSure(s.key)} />}</Card>)}
            <Card title="What others see of you"><T>The office sees your name, your work and each step you did. The centre reads your first name.</T><T>Nobody sees where you are. The app writes a place down only when you tap it, for one door, and deletes it after 90 days.</T></Card>
            <Button quiet icon={Phone} label="Call the office" onPress={() => call(home.office)} />
            <Button quiet icon={CircleQuestionMark} label="Help" onPress={() => router.navigate('/help')} />
            <Button quiet icon={ArrowLeftRight} label="Change workplace" onPress={leave} />
        </Screen>
    );
}
