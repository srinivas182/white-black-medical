import { newKey } from '@bwm/domain/bill';
import { allergyText } from '@bwm/domain/hospital-day';
import { asksDoctor, checkWords, momentWords, orderWords, talkWords, waits, type MedicineSheet, type StayMedicine, type TalkKind } from '@bwm/domain/stay-medicines';
import { Button, Card, Chips, Field, Panel, Screen, T, useLoad, useSession } from '@bwm/mobile';
import { Check } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';
import { box } from '../follow';
import { day } from '../patient-words';
import { useStep } from '../step';
import { at } from '../ward-call';
import { useRefused, useWork } from '../work';

type Does = { id: string; what: 'ask' | 'said' | 'no'; kind: TalkKind; words: string; source: string } | null;

function One({ stay }: { stay: string }) {
    const { place, home } = useWork();
    const { api } = useSession();
    const router = useRouter();
    const { data, message, busy, again } = useLoad((a) => a.stayMedicines(place.id, stay), useRefused());
    const { step, told, working, errors, fixed } = useStep();
    const [does, setDoes] = useState<Does>(null);
    const s = data?.page;
    const done = (title: string, text: string) => ({ kind: 'done' as const, title, text });
    const say = (m: StayMedicine, said: { kind: TalkKind; words?: string; source?: string }) => void step(() => api.medicineTalk(place.id, stay, m.id, { ...said, key: newKey() }), said.kind === 'fine' ? done('Looked at', 'Your name stands beside it.') : done('The doctor sees it', 'Nothing changes until a doctor answers. If it is urgent, call.')).then((ok) => { if (ok) { setDoes(null); void again(); } });
    const answer = (talk: string, end: 'said' | 'no' | 'back', words?: string) => void step(() => api.medicineAnswer(place.id, stay, talk, end, words), end === 'back' ? done('Taken back', 'Look at the medicine once more.') : done('Answered', 'The pharmacist looks at it once more.')).then((ok) => { if (ok) { setDoes(null); void again(); } });
    const medicine = (m: StayMedicine, sheet: MedicineSheet) => {
        const talk = asksDoctor(m.state) ? m.talks[0] : undefined;
        const d = does?.id === m.id ? does : null;
        return (
            <View key={m.id} style={{ ...box, ...(m.same.length > 0 && { borderColor: '#c81c37' }) }}>
                <T look="head">{`${m.name} ${m.strength}`}</T><T>{orderWords(m)}</T><T look="strong">{checkWords[m.state].words}</T>
                {m.same.length > 0 && <T look="strong">{`This word stands in the allergies too: ${m.same.join(', ')}`}</T>}
                {!m.signed.fits && <T look="strong">The signature does not fit this text. Do not use it. Call the doctor.</T>}
                <T look="mute">{`${m.by}, ${at(m.at)}${m.signed.way === 'paper' ? '. Look at the signature on paper' : m.signed.way === 'practice' ? '. Signed for practice only' : ''}`}</T>
                {talk && <T>{`${talk.by}. ${talkWords[talk.kind]}: ${talk.words}${talk.source ? `. From: ${talk.source}` : ''}`}</T>}
                {d ? <>
                    {d.what === 'ask' && <Chips name="What do you want?" options={{ ask: 'Ask the doctor', dose: 'Propose another dose', stop: 'Ask to stop it' }} value={d.kind} onChange={(kind) => setDoes({ ...d, kind: kind as TalkKind })} />}
                    <Field label={d.what === 'no' ? 'No, because' : d.what === 'said' ? 'Your answer' : d.kind === 'dose' ? 'Which dose, and why?' : 'For the doctor'} value={d.words} onChangeText={(words) => { setDoes({ ...d, words }); fixed('words'); }} maxLength={400} multiline error={errors.words} />
                    {d.what === 'ask' && d.kind === 'dose' && <Field label="Where does it come from?" value={d.source} onChangeText={(source) => { setDoes({ ...d, source }); fixed('source'); }} maxLength={200} error={errors.source} />}
                    <Button label="Send" about={m.name} busy={working} onPress={() => (d.what === 'ask' ? say(m, { kind: d.kind, words: d.words, source: d.source || undefined }) : answer(talk!.id, d.what as 'said' | 'no', d.words))} /><Button quiet label="Back" onPress={() => setDoes(null)} />
                </> : sheet.open && <>
                    {sheet.can.check && !talk && m.state !== 'fine' && <Button icon={Check} label="Looked at, fine" about={m.name} busy={working} onPress={() => say(m, { kind: 'fine' })} />}
                    {sheet.can.check && !talk && <Button quiet label="Ask or propose" about={m.name} onPress={() => setDoes({ id: m.id, what: 'ask', kind: 'ask', words: '', source: '' })} />}
                    {sheet.can.check && talk && <Button quiet label="Take it back" about={m.name} busy={working} onPress={() => answer(talk.id, 'back')} />}
                    {sheet.can.order && talk?.kind === 'ask' && <Button label="Answer" about={m.name} onPress={() => setDoes({ id: m.id, what: 'said', kind: 'ask', words: '', source: '' })} />}
                    {sheet.can.order && talk && <Button quiet label="No, with a reason" about={m.name} onPress={() => setDoes({ id: m.id, what: 'no', kind: 'ask', words: '', source: '' })} />}
                    {sheet.can.order && talk && talk.kind !== 'ask' && <T look="mute">{talk.kind === 'dose' ? 'To change the dose, write and sign it on the website.' : 'To stop it, open the website.'}</T>}
                </>}
            </View>
        );
    };
    const list = [...(s?.medicines ?? [])].sort((a, b) => Number(b.same.length > 0) - Number(a.same.length > 0) || Number(asksDoctor(b.state)) - Number(asksDoctor(a.state)) || Number(waits(b.state)) - Number(waits(a.state)));
    return (
        <Screen under={place.name} title="Medicines" message={told ?? message} busy={busy && !s} again={again}>
            {s && <>
                <Panel area="centres"><T look="title">{s.patient.name}</T><T>{`Born ${day(s.patient.birthDate)}, ${s.patient.age} years old, file ${s.patient.number}`}</T><T look="strong">{s.place ?? 'No bed'}</T><T>{`Allergies: ${allergyText(s.allergies)}`}</T></Panel>
                <Card title="Medicines now" note={home.can.medicineRound && home.new?.includes('medicine-round') ? 'What was given stands in the medicine round' : 'Giving them is not written here. Use the medicine paper of your hospital'}>{list.length === 0 && <T>No medicine stands here yet.</T>}{list.map((m) => medicine(m, s))}</Card>
                {s.needs && <Card title={momentWords[s.needs].title}><T>{momentWords[s.needs].text}</T><T look="mute">Both lists stand side by side on the website.</T></Card>}
            </>}
            {!s && message && <Button label="Try again" onPress={() => void again()} />}
            <Button quiet label="All patients" onPress={() => router.navigate('/medicines')} />
        </Screen>
    );
}

export default function StayMedicines() {
    const { stay } = useLocalSearchParams<{ stay: string }>();
    return stay ? <One key={stay} stay={stay} /> : null;
}
