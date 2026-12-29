import { dues } from '@bwm/domain/ward-round';
import { dayWords } from '@bwm/domain/wards';
import { Button, Card, Field, Panel, Screen, T, useLoad, useSession } from '@bwm/mobile';
import { Check, NotebookPen, PhoneCall } from '@bwm/mobile/icons';
import { useFocusEffect, useLocalSearchParams, useRouter } from 'expo-router';
import { useCallback, useState } from 'react';
import { View } from 'react-native';
import { box } from '../follow';
import { useStep } from '../step';
import { at, CallForm, CallItem } from '../ward-call';
import { useRefused, useWork } from '../work';

function One({ stay }: { stay: string }) {
    const { place } = useWork();
    const { api } = useSession();
    const router = useRouter();
    const { data, message, busy, again } = useLoad((a) => a.stayRound(place.id, stay), useRefused());
    const { step, told, working, errors, fixed } = useStep();
    const [answers, setAnswers] = useState<{ id: string; words: string } | null>(null);
    const reply = (id: string, said: { words?: string; talked?: boolean }) => void step(() => api.roundAnswer(place.id, stay, id, said), { kind: 'done', title: 'Written down', text: 'The patient can read it now.' }).then((ok) => { if (ok) { setAnswers(null); void again(); } });
    const [calls, setCalls] = useState(false);
    // Back from the note: this person was seen.
    useFocusEffect(useCallback(() => { void again(); }, [])); // eslint-disable-line react-hooks/exhaustive-deps
    const s = data?.page;
    const open = s?.tasks.filter((t) => !t.end) ?? [];
    return (
        <Screen under={place.name} title="Round" message={told ?? message} busy={busy && !s} again={again}>
            {s && <>
                <Panel area="centres"><T look="title">{s.patient.name}</T><T>{`${s.patient.age} years old, file ${s.patient.number}`}</T><T look="strong">{[s.place, s.days !== null && dayWords(s.days)].filter(Boolean).join(', ')}</T><T>{s.seen ? `Seen today, ${s.seen.at}, ${s.seen.by}` : 'Not seen today'}</T>{s.why && <T>{s.why}</T>}
                    {s.can.story && <Button icon={NotebookPen} label={s.can.write ? 'Story, and write the note' : 'Story'} onPress={() => router.push({ pathname: '/story', params: { patient: s.patient.id } })} />}</Panel>
                {calls ? <CallForm stay={s.id} doctors={s.doctors.filter((d) => d.id !== s.me)} onBack={() => setCalls(false)} onDone={() => { setCalls(false); void again(); }} /> : s.open && <Button quiet icon={PhoneCall} label="Call a doctor" onPress={() => setCalls(true)} />}
                {!!s.questions?.length && <Card title="Questions of the patient">{s.questions.map((q) => <View key={q.id} style={box}><T look="head">{q.words}</T><T look="mute">{`${q.by}, ${at(q.at)}`}</T>{q.answer ? <T>{`${q.answer.by}: ${q.answer.words ?? 'talked about at the bed'}`}</T> : s.can.round && s.open && (answers?.id === q.id ? <><Field label="Your answer. The patient reads it" value={answers.words} onChangeText={(words) => { setAnswers({ id: q.id, words }); fixed('words'); }} maxLength={400} multiline error={errors.words} /><Button label="Send the answer" busy={working} onPress={() => reply(q.id, { words: answers.words })} /><Button quiet label="Back" onPress={() => setAnswers(null)} /></> : <><Button quiet icon={Check} label="We talked about it" about={q.words} busy={working} onPress={() => reply(q.id, { talked: true })} /><Button quiet label="Write an answer" about={q.words} onPress={() => setAnswers({ id: q.id, words: '' })} /></>)}</View>)}</Card>}
                {s.calls.length > 0 && <Card title="Calls">{s.calls.slice(0, 5).map((c) => <CallItem key={`${c.id}${c.state}${c.doctor.id}`} c={c} doctors={s.doctors} doctor={s.can.round} name={false} onDone={() => void again()} />)}</Card>}
                <Card title="For the ward" note="Planned by a doctor or a nurse">{open.length === 0 && <T>Nothing is open.</T>}{open.map((t) => <View key={t.id} style={box}><T look="head">{t.words}</T><T look="mute">{`${t.hour ? at(t.hour) : dues[t.due]}. ${t.by}, ${at(t.at)}`}</T>{t.kind === 'measure' ? <Button quiet label="Open the chart" about={t.words} onPress={() => router.push({ pathname: '/ward-chart', params: { stay: s.id } })} /> : <Button quiet icon={Check} label="Done" about={t.words} busy={working} onPress={() => void step(() => api.wardTask(place.id, s.id, t.id, 'done'), { kind: 'done', title: 'Done', text: 'With your name and the time.' }).then((ok) => { if (ok) void again(); })} />}</View>)}</Card>
                {s.can.round && s.next && <Button quiet label={`Next: ${s.next.name}`} onPress={() => router.replace({ pathname: '/ward-stay', params: { stay: s.next!.id } })} />}
            </>}
            <Button quiet label="All patients" onPress={() => router.navigate('/ward')} />
        </Screen>
    );
}

export default function WardStay() {
    const { stay } = useLocalSearchParams<{ stay: string }>();
    return stay ? <One key={stay} stay={stay} /> : null;
}
