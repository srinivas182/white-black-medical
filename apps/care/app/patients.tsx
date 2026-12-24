import { Button, Card, Columns, Field, Panel, Screen, T, Tiles, useLoad } from '@bwm/mobile';
import { Clock, CreditCard, HeartPulse, IdCard, Search, UserPlus } from '@bwm/mobile/icons';
import { ink } from '@bwm/design';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Pressable, View } from 'react-native';
import { day } from '../patient-words';
import { useRefused, useWork } from '../work';

export default function Patients() {
    const { place, home } = useWork();
    const router = useRouter();
    const [typed, setTyped] = useState('');
    const [asked, setAsked] = useState('');
    const { data, message, busy, again } = useLoad((api) => api.findPatients(place.id, typed), useRefused());
    const find = async () => { setAsked(typed.trim()); await again(); };
    const n = data?.numbers;
    return (
        <Screen under={place.name} title="Patients" message={message} busy={busy} again={find}>
            <Panel>
                <T look="title">Who is here?</T>
                <Field label="Name, phone, ID or file number" value={typed} onChangeText={setTyped} onSubmitEditing={() => void find()} returnKeyType="search" autoCorrect={false} autoComplete="off" placeholder="For example: Khumalo" />
                <Button quiet icon={Search} label="Find" onPress={() => void find()} busy={busy} />
                {home.can.register && <Button icon={UserPlus} label="Register a patient" onPress={() => router.push('/register')} />}
            </Panel>
            {data && (
                <View style={{ gap: 10 }}>
                    <T look="head" style={{ fontSize: 21 }}>{asked ? `Found for "${asked}"` : 'Newest patients'}</T>
                    {data.patients.length === 0 && <T>{asked ? 'Nobody found. Check the spelling, or register a new patient.' : 'No patients yet. Register the first one.'}</T>}
                    {data.patients.map((p) => (
                        <Pressable key={p.id} accessibilityRole="button" accessibilityLabel={`Open the file of ${p.name}`} onPress={() => router.push({ pathname: '/patient', params: { id: p.id } })} style={({ pressed }) => [{ borderRadius: 22, borderWidth: 1.5, borderColor: ink.line, padding: 15, gap: 2 }, pressed && { opacity: 0.6 }]}>
                            <T look="head">{p.name}</T>
                            <T look="mute">Born {day(p.birthDate)}, {p.age} years. File {p.number}</T>
                            <T>{p.payer === 'medical_aid' ? 'Medical aid' : 'Patient pays'}</T>
                        </Pressable>
                    ))}
                </View>
            )}
            {n && (
                <>
                    <Tiles tiles={[
                        { area: 'store', icon: HeartPulse, value: String(n.all), label: 'Patients', note: `${n.week} new in 7 days` },
                        { area: 'control', icon: Clock, value: n.seconds === null ? 'None yet' : `${n.seconds} s`, label: 'Time to register', note: 'Aim: 60 s' },
                        { area: 'support', icon: CreditCard, value: String(n.medicalAid), label: 'Medical aid', note: `${n.all - n.medicalAid} pay themselves` },
                        { area: 'day', icon: IdCard, value: String(n.noId), label: 'Without ID', note: n.noId ? 'Ask next visit' : 'All complete' },
                    ]} />
                    {n.all > 0 && <Card title="New patients" note="Per day, last 7 days"><Columns labels={n.days.labels} values={n.days.values} name="patients" /></Card>}
                </>
            )}
        </Screen>
    );
}
