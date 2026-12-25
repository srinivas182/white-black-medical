import { Button, Field, T } from '@bwm/mobile';
import { Camera, MapPin } from '@bwm/mobile/icons';
import { useState } from 'react';
import { Image, View } from 'react-native';
import { takePhoto } from './photo';
import { whereAmI, type Spot } from './spot';

export function PhotoField({ value, label, onChange }: { value: string | null; label: string; onChange: (uri: string | null) => void }) {
    const [no, setNo] = useState(false);
    const take = async () => { const p = await takePhoto(); setNo(p === 'no'); if (p && p !== 'no') onChange(p); };
    return (
        <View style={{ gap: 9 }}>
            {value && <Image source={{ uri: value }} accessibilityLabel="Your photo" style={{ height: 200, borderRadius: 20 }} resizeMode="cover" />}
            <Button quiet icon={Camera} label={value ? 'Take it again' : label} onPress={() => void take()} />
            {no && <T>The camera is not allowed. Open the settings of this phone to change it.</T>}
        </View>
    );
}

/** The code of the centre. It can be missing: then the centre says yes later. */
export function CodeField({ value, error, onChange }: { value: string; error?: string; onChange: (t: string) => void }) {
    return <Field big label="Code of the centre" value={value} onChangeText={(t) => onChange(t.replace(/\D/g, ''))} error={error} keyboardType="number-pad" maxLength={6} autoComplete="off" />;
}

export function SpotField({ value, onChange }: { value: Spot | null; onChange: (s: Spot | null) => void }) {
    const [said, setSaid] = useState('');
    const [busy, setBusy] = useState(false);
    const ask = async () => { setBusy(true); const s = await whereAmI(); setBusy(false); if (s === 'no') setSaid('The place is not allowed on this phone. You can go on without it.'); else if (!s) setSaid('The phone does not find the place now. You can go on without it.'); else { setSaid(''); onChange(s); } };
    return (
        <View style={{ gap: 7 }}>
            {value ? <Button quiet icon={MapPin} label="The place is added. Take it out" onPress={() => onChange(null)} /> : <Button quiet icon={MapPin} label="Add the place, if you want" busy={busy} onPress={() => void ask()} />}
            <T look="mute">{said || 'Only this one place, only now. It protects you when somebody says that you were not there. After 90 days it is deleted.'}</T>
        </View>
    );
}
