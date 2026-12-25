import { newKey } from '@bwm/domain/bill';
import { Button, Card, Chips, Field, Panel, Screen, T, useLoad, useSession } from '@bwm/mobile';
import { Send } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { useStep } from '../step';
import { useRefused, useWork } from '../work';

/** Ask a colleague. A doctor elsewhere is asked on the website, where the patient can sign. */
export default function Ask() {
    const { patient = '' } = useLocalSearchParams<{ patient: string }>();
    const { place } = useWork();
    const { api } = useSession();
    const router = useRouter();
    const { data, message, busy, again } = useLoad((a) => a.talkForm(place.id, patient), useRefused());
    const { step, told, working, errors } = useStep();
    const [t, setT] = useState({ key: newKey(), person: '', question: '', urgent: 'no' });
    const f = data?.form;
    const send = async () => { const r = await step(() => api.askTalk(place.id, patient, { key: t.key, kind: 'team', person: t.person, question: t.question, urgent: t.urgent === 'yes' })); if (r) router.replace({ pathname: '/talk', params: { id: r.talk } }); };
    return (
        <Screen under={place.name} title="Ask a colleague" message={message ?? told} busy={busy} again={again}>
            {f && <>
                <Panel><T look="title">{`About ${f.patient.name}`}</T><T>You see the patient and decide. Not for an emergency: then call.</T></Panel>
                {f.team.length === 0 ? <T>There is nobody else here who reads notes. Ask a doctor elsewhere on the website.</T> : <>
                    <Card title="Your question"><Field label="What you found, and what you want to know" value={t.question} onChangeText={(question) => setT({ ...t, question })} multiline maxLength={2000} error={errors.question} /><Chips name="Which colleague?" options={Object.fromEntries(f.team.map((m) => [m.id, m.name]))} value={t.person} onChange={(person) => setT({ ...t, person })} error={errors.person} /><Chips name="Do you need it today?" options={{ no: 'It can wait', yes: 'Yes, send a message' }} value={t.urgent} onChange={(urgent) => setT({ ...t, urgent })} /><Button icon={Send} label="Send the question" busy={working} onPress={() => void send()} /></Card>
                    <T look="mute">A doctor elsewhere, or without the name: on the website.</T>
                </>}
            </>}
        </Screen>
    );
}
