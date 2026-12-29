import { ApiError } from '@bwm/api';
import { newKey } from '@bwm/domain/bill';
import { orderWords } from '@bwm/domain/stay-medicines';
import { missingWords, scanSays, type Scan } from '@bwm/domain/ward-scan';
import { T, useSession } from '@bwm/mobile';
import { useRef, useState } from 'react';
import { Vibration, View } from 'react-native';
import { day } from './patient-words';
import { useRefused, useWork } from './work';

/** Sends what the camera or a person read. A stop shakes the phone. */
export function useWardScan(more: { stay: string | null; cupboard: string | null }, onScan?: (s: Scan, key: string) => void) {
    const { place } = useWork();
    const { api, signOut } = useSession();
    const refused = useRefused();
    const [last, setLast] = useState<Scan | null>(null);
    const [typed, setTyped] = useState('');
    const [words, setWords] = useState('');
    const [busy, setBusy] = useState(false);
    const going = useRef(false);
    const send = (code: string) => {
        if (going.current || !code.trim()) return;
        going.current = true; setBusy(true); setWords(''); setTyped('');
        const key = newKey();
        void api.scanOnWard(place.id, { code, ...more, key }).then(({ scan }) => {
            setLast(scan);
            if (scanSays(scan.result).look === 'stop') Vibration.vibrate([0, 250, 100, 250]);
            onScan?.(scan, key);
        }).catch((e: unknown) => {
            if (!(e instanceof ApiError)) throw e;
            setLast(null);
            if (e.signedOut) void signOut(); else if (!refused(e)) { setWords(e.fields.code ?? e.shown.text); Vibration.vibrate(400); }
        }).finally(() => { going.current = false; setBusy(false); });
    };
    return { last, typed, setTyped, words, busy, send, clear: () => { setLast(null); setWords(''); setTyped(''); } };
}

const looks = { go: ['#0b6b45', '#e2f5ec'], stop: ['#c81c37', '#ffe3e7'], look: ['#8a5200', '#fff1cf'] } as const;

/** What came out. Red means stop, and the words say what to do. */
export function ScanSays({ s, name }: { s: Scan; name?: string }) {
    const says = scanSays(s.result);
    const [line, back] = looks[says.look];
    const missing = s.thing && says.look !== 'stop' ? missingWords(s.thing) : null;
    return (
        <View accessible accessibilityLiveRegion="assertive" role={says.look === 'stop' ? 'alert' : 'status'} style={{ gap: 8, borderRadius: 24, borderWidth: 4, padding: 16, borderColor: line, backgroundColor: back }}>
            <T look="title">{`${says.title}${s.result === 'patient' ? ` ${s.patient?.name}` : ''}`}</T><T>{says.text}</T>
            {s.result === 'other_patient' && <T look="strong">{`This band: ${s.patient?.name}. You began with: ${name}.`}</T>}
            {s.thing && <T look="strong">{`${s.thing.name}${s.thing.batch ? `, batch ${s.thing.batch}` : ''}${s.thing.ends ? `, ends ${day(s.thing.ends)}` : ''}`}</T>}
            {s.lines.map((l) => <T key={l.id}>{`${s.result === 'fits' ? 'Signed' : 'On the list'}: ${l.name} ${l.strength}. ${orderWords(l)}${l.signed === 'paper' ? '. Signed on paper: look at it' : l.signed === 'practice' ? '. Signed for practice only' : ''}${s.result === 'fits' && l.state !== 'fine' ? '. No pharmacist has looked at it yet' : ''}`}</T>)}
            {missing && <T look="strong">{missing}</T>}
        </View>
    );
}
