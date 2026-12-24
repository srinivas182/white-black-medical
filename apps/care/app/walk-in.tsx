import { ApiError, type Message } from '@bwm/api';
import { newKey } from '@bwm/domain/bill';
import type { Urgency } from '@bwm/domain/queue';
import { Button, Chips, Panel, Screen, T, useLoad, useSession } from '@bwm/mobile';
import { ListPlus } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { UrgentChoice } from '../urgent';
import { useRefused, useWork } from '../work';

export default function WalkIn() {
    const { patient = '', name = '' } = useLocalSearchParams<{ patient: string; name?: string }>();
    return <Form key={patient} patient={patient} name={name} />;
}

function Form({ patient, name }: { patient: string; name: string }) {
    const { place } = useWork();
    const { api, signOut } = useSession();
    const refused = useRefused();
    const router = useRouter();
    const { data, message, busy, again } = useLoad((a) => a.queue(place.id), refused);
    const [form, setForm] = useState<{ key: string; service: string; person: string; urgency: Urgency; because: string }>({ key: newKey(), service: '', person: '', urgency: 'normal', because: '' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [told, setTold] = useState<Message | null>(null);
    const [working, setWorking] = useState(false);
    const service = form.service || (data?.services.find((s) => s.name === 'Doctor visit') ?? data?.services[0])?.id || '';
    const save = async () => {
        setWorking(true); setErrors({}); setTold(null);
        try {
            const { number } = await api.walkIn(place.id, patient, { ...form, service });
            router.replace({ pathname: '/queue', params: { given: String(number) } });
        } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else if (!refused(e)) { setErrors(e.fields); setTold(e.shown); }
        } finally { setWorking(false); }
    };
    return (
        <Screen under={place.name} title="Is here now" message={told ?? message} busy={busy} again={again}>
            {data && (
                <>
                    <Panel><T look="title">{name}</T><T style={{ fontSize: 18 }}>No appointment. {data.waiting.length === 0 ? 'Nobody is waiting.' : `${data.waiting.length} ${data.waiting.length === 1 ? 'person waits' : 'people wait'} now.`}</T></Panel>
                    <UrgentChoice urgency={form.urgency} because={form.because} error={errors.because} onChange={(c) => setForm((f) => ({ ...f, ...c }))} />
                    <Chips name="What for?" options={Object.fromEntries(data.services.map((s) => [s.id, s.name]))} value={service} onChange={(k) => setForm((f) => ({ ...f, service: k }))} error={errors.service} />
                    <Chips name="With whom?" options={{ any: 'Who is free first', ...Object.fromEntries(data.people.map((p) => [p.id, p.name])) }} value={form.person || 'any'} onChange={(k) => setForm((f) => ({ ...f, person: k === 'any' ? '' : k }))} />
                    <Button icon={ListPlus} label="Give a number" busy={working} onPress={() => void save()} />
                </>
            )}
            <Button quiet label="Back" onPress={() => router.replace({ pathname: '/patient', params: { id: patient } })} />
        </Screen>
    );
}
