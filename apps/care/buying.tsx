import { areas, ink, type Area } from '@bwm/design';
import { payStateTitle, stageTitle, type OrderRow, type OrderStage } from '@bwm/domain/order';
import { T, useArea } from '@bwm/mobile';
import { Minus, Plus } from '@bwm/mobile/icons';
import { Pressable, View } from 'react-native';

export function Amount({ value, least, most = 999, name, onChange }: { value: number; least: number; most?: number; name: string; onChange: (n: number) => void }) {
    const button = (label: string, Icon: typeof Plus, to: number) => { const off = to < least || to > most; return <Pressable accessibilityRole="button" accessibilityLabel={label} accessibilityState={{ disabled: off }} disabled={off} onPress={() => onChange(to)} style={({ pressed }) => [{ width: 48, height: 48, borderRadius: 16, borderWidth: 1.5, borderColor: ink.line, alignItems: 'center', justifyContent: 'center' }, (pressed || off) && { opacity: 0.4 }]}><Icon size={21} color={ink.text} /></Pressable>; };
    return <View style={{ flexDirection: 'row', alignItems: 'center', gap: 9 }}>{button(`One less of ${name}`, Minus, value - 1)}<View accessible accessibilityLabel={`${value} of ${name}`} style={{ minWidth: 34 }}><T look="head" style={{ textAlign: 'center', fontSize: 21 }}>{value}</T></View>{button(`One more of ${name}`, Plus, value + 1)}</View>;
}

const colours: Record<OrderStage, Area> = { sent: 'day', accepted: 'centres', on_way: 'store', received: 'money', cancelled: 'control', refused: 'support' };
const Tag = ({ area, words }: { area: Area; words: string }) => <View style={{ backgroundColor: areas[area].tint, borderRadius: 14, paddingHorizontal: 11, paddingVertical: 4 }}><T look="strong" style={{ color: areas[area].ink }}>{words}</T></View>;
export function OrderTags({ o }: { o: Pick<OrderRow, 'stage' | 'pay' | 'late'> }) {
    const paid = payStateTitle(o);
    return <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 7 }}><Tag area={colours[o.stage]} words={stageTitle(o.stage)} />{paid && <Tag area={o.pay === 'paid' ? 'money' : 'day'} words={paid} />}{o.late && <Tag area="support" words="Late" />}</View>;
}

/** The big number of a page. */
export const Sum = ({ children }: { children: string }) => <T look="title" style={{ fontSize: 36, lineHeight: 42, color: useArea().ink }}>{children}</T>;
