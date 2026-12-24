import { chart, ink } from '@bwm/design';
import { useState } from 'react';
import { Pressable, View } from 'react-native';
import { T } from './parts';

/** Compare a few named things. The value stands beside every bar. */
export function BarList({ rows, max: full, format = String }: { /** What a full bar means. Left out: the biggest row. */ max?: number; rows: { name: string; value: number }[]; format?: (n: number) => string }) {
    const max = full ?? Math.max(1, ...rows.map((r) => r.value));
    return (
        <View style={{ gap: 13 }}>
            {rows.map((r) => (
                <View key={r.name} accessible accessibilityLabel={`${r.name}: ${format(r.value)}`} style={{ gap: 5 }}>
                    <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 10 }}><T style={{ flexShrink: 1 }}>{r.name}</T><T look="head">{format(r.value)}</T></View>
                    <View style={{ height: 14, borderRadius: 4, backgroundColor: '#eef1f7' }}><View style={{ height: 14, borderRadius: 4, width: `${(Math.max(0, r.value) / max) * 100}%`, backgroundColor: chart[0] }} /></View>
                </View>
            ))}
        </View>
    );
}

/** Amounts per day. Touch a column to read it; the last one is read out at first. */
export function Columns({ labels, values, name }: { labels: string[]; values: number[]; name: string }) {
    const [at, setAt] = useState(values.length - 1);
    const max = Math.max(1, ...values);
    return (
        <View style={{ gap: 8 }}>
            <T accessibilityLiveRegion="polite"><T look="head">{values[at] ?? 0}</T> {name}, {labels[at]}</T>
            <View style={{ flexDirection: 'row', height: 150, borderBottomWidth: 1, borderColor: ink.line }}>
                {values.map((v, i) => (
                    <Pressable key={`${labels[i]}${i}`} accessibilityRole="button" accessibilityLabel={`${labels[i]}: ${v} ${name}`} onPress={() => setAt(i)} style={{ flex: 1, alignItems: 'center', justifyContent: 'flex-end' }}>
                        <View style={{ width: 22, height: Math.max(v > 0 ? 4 : 0, (v / max) * 142), borderTopLeftRadius: 4, borderTopRightRadius: 4, backgroundColor: chart[0], opacity: i === at ? 1 : 0.45 }} />
                    </Pressable>
                ))}
            </View>
            <View style={{ flexDirection: 'row' }}>{labels.map((l, i) => <T key={`${l}${i}`} look="mute" maxFontSizeMultiplier={1.2} style={{ flex: 1, textAlign: 'center', fontSize: 14 }}>{l}</T>)}</View>
        </View>
    );
}
