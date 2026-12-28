import { Button, Card, Chips, Panel, Screen, T, useLoad, useSession } from '@bwm/mobile';
import { Check } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { day } from '../patient-words';
import { useStep } from '../step';
import { useRefused, useWork } from '../work';

/** One policy: read all of it, then confirm. */
export default function Rule() {
    const { place } = useWork();
    const { id } = useLocalSearchParams<{ id: string }>();
    const { api } = useSession();
    const router = useRouter();
    const { data, message, busy, again } = useLoad((a) => a.policy(place.id, id), useRefused());
    const { told, working, step } = useStep();
    const [ok, setOk] = useState(false);
    const v = data?.policy.current;
    return (
        <Screen under={place.name} title="Policy" message={told ?? message} busy={busy} again={again}>
            {data && <Panel area="centres"><T look="title">{data.policy.name}</T><T>{v ? `Version ${v.number}${v.until ? `, counts until ${day(v.until)}` : ''}` : 'No version counts yet.'}</T></Panel>}
            {v && <Card title="How we work">{!!v.changed && <T look="strong">{`New: ${v.changed}`}</T>}{!!v.words && <T style={{ fontSize: 18 }}>{v.words}</T>}{v.pdf !== null && <T>There is a PDF too. Read it on the website, and confirm there.</T>}</Card>}
            {v && (data.policy.read ? <T look="strong">You have read this version.</T> : v.pdf === null && <>
                <Chips name="I have read all of it, and I understand it" options={{ yes: 'Yes' }} value={ok ? 'yes' : ''} onChange={() => setOk(!ok)} />
                <Button icon={Check} label="I have read it" busy={working} onPress={() => { if (ok) void step(() => api.readPolicy(place.id, v.id)).then((r) => { if (r) router.replace('/walks'); }); }} />
                {!ok && <T look="mute">Tap Yes first. Ask when something is not clear.</T>}
            </>)}
            <Button quiet label="Back" onPress={() => router.replace('/walks')} />
        </Screen>
    );
}
