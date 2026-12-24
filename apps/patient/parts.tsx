import { status } from '@bwm/design';
import { Field, T } from '@bwm/mobile';
import { Phone } from '@bwm/mobile/icons';
import { Linking, Pressable, View } from 'react-native';

export function Call({ label, number, colour }: { label: string; number: string; colour: string }) {
    return <Pressable accessibilityRole="link" accessibilityLabel={label} onPress={() => void Linking.openURL(`tel:${number.replace(/\s/g, '')}`)} style={({ pressed }) => [{ minHeight: 48, flexDirection: 'row', alignItems: 'center', gap: 8 }, pressed && { opacity: 0.6 }]}><Phone size={20} color={colour} /><T look="strong" style={{ color: colour, textDecorationLine: 'underline' }}>{label}</T></Pressable>;
}

/** Help that cannot wait never starts with a form. */
export function Emergency({ numbers }: { numbers: { title: string; number: string }[] }) {
    return <View style={{ borderRadius: 20, backgroundColor: '#fde7ea', padding: 14 }}><T>Is it an emergency? Do not book, call now:</T>{numbers.map((n) => <Call key={n.number} label={`${n.title} ${n.number}`} number={n.number} colour="#16203a" />)}</View>;
}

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
                <View style={{ flex: 1 }}><Field label="Day" value={value.d} onChangeText={(d) => onChange({ d })} keyboardType="number-pad" maxLength={2} placeholder="14" /></View>
                <View style={{ flex: 1 }}><Field label="Month" value={value.m} onChangeText={(m) => onChange({ m })} keyboardType="number-pad" maxLength={2} placeholder="3" /></View>
                <View style={{ flex: 1.5 }}><Field label="Year" value={value.y} onChangeText={(y) => onChange({ y })} keyboardType="number-pad" maxLength={4} placeholder="1992" /></View>
            </View>
            {!!error && <T look="strong" accessibilityRole="alert" style={{ color: status.bad }}>{error}</T>}
        </View>
    );
}
