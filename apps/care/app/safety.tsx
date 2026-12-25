import { harmTitle, kindTitle, stageWords } from '@bwm/domain/safety';
import { Button, Card, Panel, Screen, T, useLoad } from '@bwm/mobile';
import { CircleAlert, ShieldAlert } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { View } from 'react-native';
import { day } from '../patient-words';
import { useRefused, useWork } from '../work';

export default function Safety() {
    const { place } = useWork();
    const router = useRouter();
    const { data: d, message, busy, again } = useLoad((a) => a.safety(place.id), useRefused());
    const open = d?.notices.filter((n) => !n.done) ?? [];
    return (
        <Screen under={place.name} title="Safety" message={message} busy={busy} again={again}>
            <Panel><T look="title">{open.length > 0 ? `${open.length} ${open.length === 1 ? 'notice needs' : 'notices need'} an answer` : 'Say it when something goes wrong'}</T><T>{open.length > 0 ? 'It can be about something you use today.' : 'Also when it almost happened. Nobody is punished for telling us.'}</T><Button icon={ShieldAlert} quiet={open.length > 0} label="Report something" onPress={() => router.push('/report')} /></Panel>
            {!!d?.notices.length && <Card title="Notices" note="From vendors and from HQ">{d.notices.map((n) => <Button key={n.id} quiet={n.done} icon={CircleAlert} label={n.done ? `${n.title}, answered` : n.title} onPress={() => router.push({ pathname: '/notice', params: { id: n.id } })} />)}</Card>}
            {!!d?.mine.length && <Card title="What you reported">{d.mine.map((i) => <View key={i.id}><T look="strong">{i.words}</T><T look="mute">{`Number ${i.number}, ${kindTitle(i.kind)}, ${harmTitle(i.harm).toLowerCase()}, ${day(i.day)}. ${stageWords[i.stage]}`}</T></View>)}</Card>}
            <T look="mute">Incidents, looks and licences are on the website.</T>
        </Screen>
    );
}
