import type { ScanPatient } from '@bwm/domain/ward-scan';
import { Button, Card, Panel, Screen, T, useLoad } from '@bwm/mobile';
import { Scan } from '@bwm/mobile/scan';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { day } from '../patient-words';
import { ScanSays, useWardScan } from '../ward-scan';
import { useRefused, useWork } from '../work';

/** First the band, then the box. */
export default function WardScan() {
    const { place, home } = useWork();
    const gives = !!home.can.medicineRound && !!home.new?.includes('medicine-round');
    const router = useRouter();
    const { data, message, busy, again } = useLoad((a) => a.wardScan(place.id), useRefused());
    const [who, setWho] = useState<ScanPatient | null>(null);
    const { last, typed, setTyped, words, busy: working, send, clear } = useWardScan({ stay: who?.stay ?? null, cupboard: null }, (s) => {
        if (s.result === 'patient' && s.patient) setWho(s.patient);
        if (s.result === 'cupboard' && s.cupboard) router.push({ pathname: '/cupboard', params: { id: s.cupboard } });
    });
    const p = data?.page;
    return (
        <Screen under={place.name} title="Scan" message={message} busy={(busy && !p) || working} again={again}>
            {p && <>
                {who ? <Panel area="support"><T>You are with</T><T look="title">{who.name}</T><T>{`Born ${day(who.born)}, file ${who.number}${who.place ? `. ${who.place}` : ''}`}</T><T look="strong">{`Allergies: ${who.allergies.length === 0 ? 'nobody wrote anything down. Ask the patient' : who.allergies.map((a) => a.words).join('. ')}`}</T></Panel>
                    : <Panel area="support"><T look="title">First the band</T><T>Scan the band at the wrist, never a copy from a door or a trolley. Then the box.</T></Panel>}
                {/* Above the field: nobody has to look for a stop. */}{last && <ScanSays s={last} name={who?.name} />}
                <Card title={who ? 'Now the box' : 'Scan the band'}><Scan key={who?.stay ?? 'band'} label={who ? 'Code of the box' : 'Code of the band'} value={typed} error={words} onChange={setTyped} onCode={send} />
                    {typed !== '' && <Button label="Look" onPress={() => send(typed)} />}</Card>
                {who && <Button quiet label="Next patient" onPress={() => { setWho(null); clear(); }} />}
                {who && gives && <Button label="Give and write it down" onPress={() => router.push({ pathname: '/give', params: { stay: who.stay } })} />}
                {who && p.medicines && <Button quiet label="All signed medicines" onPress={() => router.push({ pathname: '/stay-medicines', params: { stay: who.stay } })} />}
                {!p.medicines && <T look="mute">Doctors do not sign medicines in the program here. A scan can only say who this is, and if a box has ended or was pulled back.</T>}
                <T look="mute">A scan compares words and numbers. It does not know the dose, the time, or how the patient is. {gives ? 'What was given stands in the medicine round.' : 'That a medicine was given is not written here.'}</T>
            </>}
            {!p && message && <Button label="Try again" onPress={() => void again()} />}
        </Screen>
    );
}
