import { t } from '@bwm/domain/words';
import { status } from '@bwm/design';
import { View } from 'react-native';
import { Field, T } from './parts';

export interface Dmy { d: string; m: string; y: string }
/** Empty until day, month and year are there. */
export const iso = ({ d, m, y }: Dmy): string => (d && m && y.length === 4 ? `${y}-${m.padStart(2, '0')}-${d.padStart(2, '0')}` : '');
export const dmy = (day: string): Dmy => { const [y = '', m = '', d = ''] = day.split('-'); return { d, m, y }; };

/** Day, month and year in three boxes: faster than a calendar for a birth date, and the same on every phone. */
export function DateBoxes({ label, value, onChange, error }: { label: string; value: Dmy; onChange: (change: Partial<Dmy>) => void; error?: string }) {
    return (
        <View style={{ gap: 6 }}>
            <T look="strong">{label}</T>
            <View style={{ flexDirection: 'row', gap: 10 }}>
                <View style={{ flex: 1 }}><Field label={t`Day`} value={value.d} onChangeText={(d) => onChange({ d })} keyboardType="number-pad" maxLength={2} placeholder="14" /></View>
                <View style={{ flex: 1 }}><Field label={t`Month`} value={value.m} onChangeText={(m) => onChange({ m })} keyboardType="number-pad" maxLength={2} placeholder="3" /></View>
                <View style={{ flex: 1.5 }}><Field label={t`Year`} value={value.y} onChangeText={(y) => onChange({ y })} keyboardType="number-pad" maxLength={4} placeholder="1992" /></View>
            </View>
            {!!error && <T look="strong" accessibilityRole="alert" style={{ color: status.bad }}>{error}</T>}
        </View>
    );
}
