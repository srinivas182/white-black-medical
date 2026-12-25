import { talkStates, tookWords, type TalkRow } from '@bwm/domain/talk';
import { Button, Card, Panel, Screen, T, Tiles, useLoad } from '@bwm/mobile';
import { CheckCheck, Clock, HeartPulse, MessageCircle, UserRound } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { View } from 'react-native';
import { useRefused, useWork } from '../work';

/** Questions between doctors: to me, and mine. */
export default function Talks() {
    const { place } = useWork();
    const router = useRouter();
    const { data, message, busy, again } = useLoad((a) => a.talks(place.id), useRefused());
    const b = data?.board;
    const list = (rows: TalkRow[], mine: boolean) => rows.map((t) => (
        <View key={t.id} style={{ gap: 7, borderWidth: 1.5, borderColor: t.late ? '#c81e3a' : '#dfe3ee', borderRadius: 18, padding: 13 }}>
            <T look="head">{t.patient}</T><T look="strong">{`${talkStates[t.state].title}${t.urgent && t.state !== 'over' ? '. Cannot wait' : ''}${t.late ? '. Too long' : ''}`}</T>
            <T>{t.start}</T><T look="mute">{mine ? `You asked ${t.who.join(', ')}` : `${t.by} asks`}</T>
            <Button quiet icon={MessageCircle} label={`Open the question about ${t.patient}`} onPress={() => router.push({ pathname: '/talk', params: { id: t.id } })} />
        </View>
    ));
    return (
        <Screen under={place.name} title="Ask others" message={message} busy={busy} again={again}>
            {b && <>
                <Panel><T look="title">{b.numbers.toMe > 0 ? `${b.numbers.toMe} ${b.numbers.toMe === 1 ? 'question waits' : 'questions wait'} for you` : 'Two heads know more'}</T><T>Not for an emergency. Then call.</T></Panel>
                <Tiles tiles={[{ area: 'support', icon: UserRound, value: String(b.numbers.toMe), label: 'Wait for you' }, { area: 'centres', icon: MessageCircle, value: String(b.numbers.open), label: 'Your open questions' }, { area: 'day', icon: Clock, value: tookWords(b.numbers.hours), label: 'Until an answer' }, { area: 'money', icon: CheckCheck, value: b.numbers.used === null ? 'None yet' : `${b.numbers.used}%`, label: 'Advice was used' }]} />
                {b.toMe.length > 0 && <Card title="You are asked">{list(b.toMe, false)}</Card>}
                {b.mine.length > 0 && <Card title="You asked">{list(b.mine, true)}</Card>}
                <Button quiet icon={HeartPulse} label="Ask about a patient" onPress={() => router.push('/patients')} />
            </>}
        </Screen>
    );
}
