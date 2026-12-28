import { ApiError, type IdCheck, type Message } from '@bwm/api';
import { Button, idKinds, Notice, Panel, T, useSession } from '@bwm/mobile';
import { Smartphone, UserPlus } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';
import { day } from './patient-words';
import { useRefused, useWork } from './work';

/** For a patient at the desk who wants to see this file in the own app. The code is shown once. */
export function AppCode({ patient }: { patient: { id: string; name: string } }) {
    const { api, signOut } = useSession();
    const { place } = useWork();
    const refused = useRefused();
    const [code, setCode] = useState('');
    const [busy, setBusy] = useState(false);
    const [told, setTold] = useState<Message | null>(null);
    const make = async () => {
        setBusy(true); setTold(null);
        try { setCode((await api.appCode(place.id, patient.id)).code); } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else if (!refused(e)) setTold(e.shown);
        } finally { setBusy(false); }
    };
    if (!code) return <><Notice message={told} /><Button quiet icon={Smartphone} label="Show in the app of the patient" busy={busy} onPress={() => void make()} /></>;
    return (
        <Panel>
            <T look="head">Code for {patient.name}</T>
            <T testID="app-code" look="title" style={{ fontSize: 44, lineHeight: 50 }}>{code.slice(0, 4)} {code.slice(4)}</T>
            <T>Look at the ID first. Give the code only to {patient.name}, or to the parent of a child. In the app: Visits, "I have a code". It works once, for 15 minutes.</T>
        </Panel>
    );
}

/** Somebody booked online. The desk looks at the ID and says which file it is. */
export function WhoIsThis({ patient, check }: { patient: { id: string; name: string }; check: IdCheck }) {
    const { api, signOut } = useSession();
    const { place } = useWork();
    const refused = useRefused();
    const router = useRouter();
    const [asked, setAsked] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [told, setTold] = useState<Message | null>(null);
    const chosen = check.maybe.find((m) => m.id === asked);
    const send = async (answer: { same?: string; id_seen: boolean }) => {
        setBusy(true); setTold(null);
        try {
            const { file } = await api.checkPatient(place.id, patient.id, answer);
            router.replace({ pathname: '/patient', params: { id: file, done: 'checked' } });
        } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else if (!refused(e)) { setAsked(null); setTold(e.shown); }
        } finally { setBusy(false); }
    };
    return (
        <View style={{ gap: 12, backgroundColor: '#fff1cf', borderRadius: 24, padding: 17 }}>
            <Notice message={told} />
            <T look="head" style={{ fontSize: 23 }}>Who is this?</T>
            <T>{patient.name} booked online. Look at the ID and at the face.{check.id ? ` The number should be ${check.id.number} (${idKinds()[check.id.kind]}).` : ''}</T>
            {!chosen && check.maybe.map((m) => (
                <View key={m.id} style={{ backgroundColor: '#fff', borderRadius: 20, padding: 14, gap: 9 }}>
                    <View><T look="head">{m.name}</T><T>Born {day(m.birthDate)}, file {m.number}</T><T look="mute">{m.why}</T></View>
                    <Button label={`Same person as file ${m.number}`} onPress={() => setAsked(m.id)} />
                </View>
            ))}
            {chosen ? (
                <View accessibilityRole="alert" style={{ backgroundColor: '#fff', borderRadius: 20, padding: 14, gap: 9 }}>
                    <T look="head">Put both files together?</T>
                    <T>The visits go to file {chosen.number} of {chosen.name}. This cannot be taken back.</T>
                    <Button label="Yes, one file" busy={busy} onPress={() => void send({ same: chosen.id, id_seen: true })} />
                    <Button quiet label="Back" onPress={() => setAsked(null)} />
                </View>
            ) : (
                <>
                    <Button quiet={check.maybe.length > 0} icon={UserPlus} busy={busy} label={check.maybe.length ? 'Somebody else: a new patient' : 'I saw the ID: a new patient'} onPress={() => void send({ id_seen: true })} />
                    {check.id && <Button quiet busy={busy} label="New patient, no ID here" onPress={() => void send({ id_seen: false })} />}
                </>
            )}
        </View>
    );
}
