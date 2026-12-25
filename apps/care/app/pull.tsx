import { amountOf } from '@bwm/domain/shelf';
import { Button, Card, Field, Panel, Screen, T, Tiles, useLoad, useSession } from '@bwm/mobile';
import { CheckCheck, MessageCircle, Phone, Send, Users } from '@bwm/mobile/icons';
import { useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { Linking, View } from 'react-native';
import { day } from '../patient-words';
import { useStep } from '../step';
import { useRefused, useWork } from '../work';

/** Who got a batch that was pulled back, and whom somebody still has to reach. */
export default function Pull() {
    const { id = '' } = useLocalSearchParams<{ id: string }>();
    const { place } = useWork();
    const { api } = useSession();
    const { data, setData, message, busy, again } = useLoad((a) => a.pull(place.id, id), useRefused());
    const { step, told, working } = useStep();
    const [open, setOpen] = useState('');
    const [note, setNote] = useState('');
    const p = data?.pull;
    const go = async (path: string, said: Record<string, unknown> = {}) => { const r = await step(() => api.pullStep(place.id, id, path, said)); if (r) { setData(r); setOpen(''); setNote(''); } };
    const waiting = p?.people?.filter((x) => x.state === 'found' && !x.reached).length ?? 0;
    return (
        <Screen under={place.name} title="Pulled back" message={message ?? told} busy={busy} again={again}>
            {p && <>
                <Panel><T look="title">{`Do not give ${p.item}`}</T><T look="strong">{p.batch ? `Batch ${p.batch}` : 'All batches'}</T><T>{p.why}</T></Panel>
                <Tiles tiles={[{ area: 'centres', icon: Users, value: String(p.numbers.found), label: 'Got it' }, { area: 'support', icon: MessageCircle, value: String(p.numbers.told), label: 'Have a message' }, { area: 'money', icon: CheckCheck, value: String(p.numbers.reached), label: 'Spoken with' }, { area: 'store', icon: Phone, value: String(p.numbers.left), label: 'Still to reach' }]} />
                {waiting > 0 && <Button icon={Send} label={`Tell ${waiting} ${waiting === 1 ? 'patient' : 'patients'} now`} busy={working} onPress={() => void go('tell')} />}
                <Card title="Who got it" note="The message only says: please call us.">
                    {p.people === null ? <T>Names are only for the people who give care or medicine.</T> : p.people.length === 0 ? <T>Nobody in your files.</T> : p.people.map((x) => (
                        <View key={x.id} style={{ gap: 7, borderWidth: 1.5, borderColor: '#dfe3ee', borderRadius: 18, padding: 13 }}>
                            <T look="head">{x.name}</T><T>{x.reached ? `Reached by ${x.reached.by}${x.reached.note ? `. ${x.reached.note}` : ''}` : x.state === 'sent' ? 'Message sent' : x.state === 'call' ? 'No message possible. Call, or go there' : 'Not told yet'}</T>
                            <T look="mute">{x.sure ? `${amountOf(x.amount, p.unit)}, last on ${day(x.day)}` : `Written by hand on ${day(x.day)}. Look in the file first`}</T>
                            {!x.reached && <>
                                {!!x.phone && <Button quiet icon={Phone} label={`Call ${x.phone}`} onPress={() => void Linking.openURL(`tel:${x.phone}`)} />}
                                {open === x.id ? <><Field label="What did you agree? You can leave it empty" value={note} onChangeText={setNote} maxLength={300} /><Button icon={CheckCheck} label="Write it down" busy={working} onPress={() => void go(`people/${x.id}`, { note })} /></> : <Button quiet icon={CheckCheck} label={`I spoke with ${x.name}`} onPress={() => { setOpen(x.id); setNote(''); }} />}
                            </>}
                        </View>
                    ))}
                </Card>
            </>}
        </Screen>
    );
}
