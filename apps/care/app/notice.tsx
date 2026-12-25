import { Button, Card, Field, Panel, Screen, T, useLoad, useSession } from '@bwm/mobile';
import { Check, ShieldAlert, UserRound } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { day } from '../patient-words';
import { useStep } from '../step';
import { useRefused, useWork } from '../work';

export default function Notice() {
    const { id = '' } = useLocalSearchParams<{ id: string }>();
    return <One key={id} id={id} />;
}

function One({ id }: { id: string }) {
    const { place } = useWork();
    const { api } = useSession();
    const router = useRouter();
    const { data, setData, message, busy, again } = useLoad((a) => a.notice(place.id, id), useRefused());
    const { told, working, errors, step } = useStep();
    const [found, setFound] = useState('');
    const n = data?.notice;
    if (!n) return <Screen under={place.name} title="Notice" message={message} busy={busy} again={again}>{null}</Screen>;
    const recall = n.kind === 'recall';
    const answer = async () => { const now = await step(() => api.answerNotice(place.id, id, recall && found !== '' ? Number(found) : null), { kind: 'done', title: 'Thank you', text: 'The sender sees that your centre has answered.' }); if (now) setData(now); };
    return (
        <Screen under={n.from} title={`Notice ${n.number}`} message={told ?? message} busy={busy} again={again}>
            <Panel area="support"><T look="title">{n.title}</T>{recall && <T look="head">{n.batch ? `Batch ${n.batch}` : 'All batches'}</T>}<T>{n.words}</T></Panel>
            <Card title="Do this now">
                <T>{n.todo}</T>
                {n.bought !== null && <T>{`Your centre bought ${n.bought} in the store.${n.certain ? '' : ' The vendor wrote no batch on your order. Look at the box.'}`}</T>}
                {n.done ? <T look="strong">{recall ? `Answered, ${n.found ?? 0} put aside` : 'Answered'}</T> : n.mayAnswer ? <>{recall && <Field big label="How many did you put aside?" value={found} onChangeText={(v) => setFound(v.replace(/\D/g, ''))} error={errors.found} keyboardType="number-pad" maxLength={5} autoComplete="off" />}<Button icon={Check} label={recall ? 'We have looked everywhere' : 'We have read it'} busy={working} onPress={() => void answer()} /></> : <T look="mute">The owner or the practice manager answers.</T>}
            </Card>
            {n.patients !== null && <Card title="Patients who got this batch" note="The vendor and HQ do not see this.">{n.patients.length === 0 ? <T>Nobody was found. Look also in your papers.</T> : n.patients.map((p) => <Button key={p.id + p.day + p.what} quiet icon={UserRound} label={`${p.name}, ${day(p.day)}`} onPress={() => router.push({ pathname: '/patient', params: { id: p.id } })} />)}</Card>}
            <Button quiet icon={ShieldAlert} label="Safety" onPress={() => router.navigate('/safety')} />
        </Screen>
    );
}
