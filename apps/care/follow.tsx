import { quickDays, type FollowRow, type Person } from '@bwm/domain/follow';
import { Button, Chips, Field, T, useSession } from '@bwm/mobile';
import { Check, Phone } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Linking, View } from 'react-native';
import { day } from './patient-words';
import { useStep } from './step';
import { useWork } from './work';

export const box = { gap: 7, borderWidth: 1.5, borderColor: '#dfe3ee', borderRadius: 18, padding: 13 } as const;
export const days = (today: string): Record<string, string> => Object.fromEntries(quickDays(today));

/** One thing to do for a patient, with what is possible now. */
export function FollowItem({ r, people, today, name = true, onDone }: { r: FollowRow; people: Person[]; today: string; /** Off on the page of this patient. */ name?: boolean; onDone: () => void }) {
    const { place } = useWork();
    const { api } = useSession();
    const router = useRouter();
    const { step, told, working, errors } = useStep();
    const [open, setOpen] = useState<'' | 'done' | 'move' | 'hand'>('');
    const [words, setWords] = useState('');
    const [due, setDue] = useState('');
    const [who, setWho] = useState('');
    const send = async () => { if (await step(() => api.followStep(place.id, r.id, open as 'done', { words: words.trim(), ...(open === 'move' && { due }), ...(open === 'hand' && { who }) }))) { setOpen(''); onDone(); } };
    return (
        <View style={{ ...box, ...(r.late > 0 && { borderColor: '#f0a500', backgroundColor: '#fffaf0' }) }}>
            <T look="head">{r.title}</T>{name && <T>{`${r.patient}, file ${r.file}`}</T>}
            <T look={r.late > 0 ? 'strong' : 'mute'}>{`${r.late > 0 ? `${r.late} ${r.late === 1 ? 'day' : 'days'} late. ` : ''}${r.mine ? 'You' : r.who}, until ${day(r.due)}`}</T>
            {r.booked && <T look="strong">{`Has a visit on ${day(r.booked)}`}</T>}
            {told && told.kind !== 'done' && <T look="strong" accessibilityRole="alert">{Object.values(errors)[0] ?? told.text}</T>}
            {open === '' ? <>
                <Button icon={Check} label="Done" about={`${r.title}, ${r.patient}`} onPress={() => setOpen('done')} />
                {name && r.phone && <Button quiet icon={Phone} label={`Dial ${r.phone}`} onPress={() => void Linking.openURL(`tel:${r.phone}`).catch(() => undefined)} />}
                <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}><Button quiet label="Another day" about={r.title} onPress={() => setOpen('move')} /><Button quiet label="Give it away" about={r.title} onPress={() => setOpen('hand')} />{name && <Button quiet label="Story" about={r.patient} onPress={() => router.push({ pathname: '/story', params: { patient: r.patientId } })} />}</View>
            </> : <>
                {open === 'move' && <Chips name="Until which day?" options={days(today)} value={due} onChange={setDue} />}
                {open === 'hand' && <Chips name="Who does it now?" options={Object.fromEntries(people.filter((p) => p.id !== r.whoId).map((p) => [p.id, p.name]))} value={who} onChange={setWho} />}
                {open !== 'hand' && <Field label={open === 'done' ? 'How did it go? If you want' : 'Why?'} value={words} onChangeText={setWords} maxLength={200} />}
                <Button label={open === 'done' ? 'It is done' : open === 'move' ? 'Move it' : 'Give it to this person'} busy={working} onPress={() => void send()} /><Button quiet label="Back" onPress={() => setOpen('')} />
            </>}
        </View>
    );
}
