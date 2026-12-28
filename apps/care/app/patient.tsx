import { Button, Card, Panel, Screen, T, useLoad } from '@bwm/mobile';
import { BookHeart, NotebookPen, CalendarPlus, HeartPulse, ListPlus, Pencil, ReceiptText } from '@bwm/mobile/icons';
import type { Message } from '@bwm/api';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { View } from 'react-native';
import { day, idKinds, sexes } from '../patient-words';
import { AppCode, WhoIsThis } from '../who-is-this';
import { useRefused, useWork } from '../work';

export default function Patient() {
    const { id = '', done } = useLocalSearchParams<{ id: string; done?: string }>();
    return <File key={id + (done ?? '')} id={id} done={done} />;
}

function File({ id, done }: { id: string; done?: string }) {
    const { place, home } = useWork();
    const router = useRouter();
    const { data, message, busy, again } = useLoad((api) => api.patient(place.id, id), useRefused());
    const p = data?.patient;
    const good: Message | null = p && done ? { kind: 'done', title: done === 'new' ? `${p.name} is registered` : done === 'checked' ? `${p.name} is checked` : 'Saved', text: done === 'new' ? `File number ${p.number}.` : done === 'checked' ? 'This is the right file now.' : 'The correction is in the log.' } : null;
    const rows: [string, string][] = p ? [
        ['Birth date', `${day(p.birthDate)}, ${p.age} years old`], ['Sex', sexes[p.sex]], [p.idKind === 'none' ? 'ID' : (idKinds()[p.idKind] ?? 'ID'), p.idNumber ?? 'Not given yet'], ['Phone', p.phone ?? 'None'],
        ['Who pays', p.medicalAid ? [p.medicalAid.scheme, p.medicalAid.plan].filter(Boolean).join(', ') : 'The patient'],
        ...(p.medicalAid ? [['Member number', p.medicalAid.member], ['Dependant code', p.medicalAid.dependant || 'Not given']] as [string, string][] : []),
        ['Patient since', p.since],
    ] : [];
    return (
        <Screen under={place.name} title="Patient" message={message ?? good} busy={busy} again={again}>
            {p && (
                <>
                    <Panel><T look="title">{p.name}</T><T style={{ fontSize: 18 }}>Born {day(p.birthDate)}, file {p.number}</T></Panel>
                    {data?.check && <WhoIsThis patient={p} check={data.check} />}
                    <Card title="Details">{rows.map(([k, v]) => <View key={k} accessible style={{ flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'space-between', columnGap: 14 }}><T look="mute">{k}</T><T look="strong">{v}</T></View>)}</Card>
                    <T look="mute">Each person who opens this file is written down.</T>
                    {home.can.notes && <Button icon={NotebookPen} label="Story and notes" onPress={() => router.push({ pathname: '/story', params: { patient: p.id } })} />}
                    {home.can.care && <Button quiet icon={HeartPulse} label="Vitals and treatment" onPress={() => router.push({ pathname: '/care', params: { patient: p.id } })} />}
                    {home.can.care && !data?.check && <Button quiet icon={BookHeart} label="Health passport" onPress={() => router.push({ pathname: '/passport', params: { patient: p.id } })} />}
                    {home.can.queue && <Button quiet={!!data?.check} icon={ListPlus} label="Is here now" onPress={() => router.push({ pathname: '/walk-in', params: { patient: p.id, name: p.name } })} />}
                    {home.can.book && <Button quiet={home.can.queue} icon={CalendarPlus} label="Book a visit" onPress={() => router.push({ pathname: '/book', params: { patient: p.id } })} />}
                    {home.can.makeBills && <Button quiet={home.can.book} icon={ReceiptText} label="Make a bill" onPress={() => router.push({ pathname: '/new-bill', params: { patient: p.id } })} />}
                    {home.can.register && !data?.check && <AppCode patient={p} />}
                    {home.can.register && <Button quiet icon={Pencil} label="Correct" onPress={() => router.push({ pathname: '/register', params: { id: p.id } })} />}
                </>
            )}
            <Button quiet icon={HeartPulse} label="All patients" onPress={() => router.replace('/patients')} />
        </Screen>
    );
}
