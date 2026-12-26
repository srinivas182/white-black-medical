import { t } from '@bwm/domain/words';
import { T } from '@bwm/mobile';
import { Phone } from '@bwm/mobile/icons';
import { Linking, Pressable, View } from 'react-native';

export function Call({ label, number, colour }: { label: string; number: string; colour: string }) {
    return <Pressable accessibilityRole="link" accessibilityLabel={label} onPress={() => void Linking.openURL(`tel:${number.replace(/\s/g, '')}`)} style={({ pressed }) => [{ minHeight: 48, flexDirection: 'row', alignItems: 'center', gap: 8 }, pressed && { opacity: 0.6 }]}><Phone size={20} color={colour} /><T look="strong" style={{ color: colour, textDecorationLine: 'underline' }}>{label}</T></Pressable>;
}

/** Help that cannot wait never starts with a form. */
export function Emergency({ numbers }: { numbers: { title: string; number: string }[] }) {
    return <View style={{ borderRadius: 20, backgroundColor: '#fde7ea', padding: 14 }}><T>{t`Is it an emergency? Do not book, call now:`}</T>{numbers.map((n) => <Call key={n.number} label={`${n.title} ${n.number}`} number={n.number} colour="#16203a" />)}</View>;
}

export { DateBoxes, dmy, iso } from '@bwm/mobile';
