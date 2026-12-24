import { Button, Card, Panel, Screen, T, useLoad } from '@bwm/mobile';
import { CalendarPlus, HeartPulse, Pencil, ReceiptText } from '@bwm/mobile/icons';
import type { Message } from '@bwm/api';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { View } from 'react-native';
import { day, idKinds, sexes } from '../patient-words';
import { useRefused, useWork } from '../work';

export default function Patient() {
    const { id = '', done } = useLocalSearchParams<{ id: string; done?: string }>();
    return <File key={id} id={id} done={done} />;
}

function File({ id, done }: { id: string; done?: string }) {
    const { place, home } = useWork();
    const router = useRouter();
    const { data, message, busy, again } = useLoad((api) => api.patient(place.id, id), useRefused());
    const p = data?.patient;
    const good: Message | null = p && done ? { kind: 'done', title: done === 'new' ? `${p.name} is registered` : 'Saved', text: done === 'new' ? `File number ${p.number}.` : 'The correction is in the log.' } : null;
    const rows: [string, string][] = p ? [
        ['Birth date', `${day(p.birthDate)}, ${p.age} years old`], ['Sex', sexes[p.sex]], [p.idKind === 'none' ? 'ID' : idKinds[p.idKind], p.idNumber ?? 'Not given yet'], ['Phone', p.phone ?? 'None'],
        ['Who pays', p.medicalAid ? [p.medicalAid.scheme, p.medicalAid.plan].filter(Boolean).join(', ') : 'The patient'],
        ...(p.medicalAid ? [['Member number', p.medicalAid.member], ['Dependant code', p.medicalAid.dependant || 'Not given']] as [string, string][] : []),
        ['Patient since', p.since],
    ] : [];
    return (
        <Screen under={place.name} title="Patient" message={message ?? good} busy={busy} again={again}>
            {p && (
                <>
                    <Panel><T look="title">{p.name}</T><T style={{ fontSize: 18 }}>Born {day(p.birthDate)}, file {p.number}</T></Panel>
                    <Card title="Details">{rows.map(([k, v]) => <View key={k} accessible style={{ flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'space-between', columnGap: 14 }}><T look="mute">{k}</T><T look="strong">{v}</T></View>)}</Card>
                    <T look="mute">Each person who opens this file is written down.</T>
                    {home.can.book && <Button icon={CalendarPlus} label="Book a visit" onPress={() => router.push({ pathname: '/book', params: { patient: p.id } })} />}
                    {home.can.makeBills && <Button quiet={home.can.book} icon={ReceiptText} label="Make a bill" onPress={() => router.push({ pathname: '/new-bill', params: { patient: p.id } })} />}
                    {home.can.register && <Button quiet icon={Pencil} label="Correct" onPress={() => router.push({ pathname: '/register', params: { id: p.id } })} />}
                </>
            )}
            <Button quiet icon={HeartPulse} label="All patients" onPress={() => router.replace('/patients')} />
        </Screen>
    );
}
