import { chart, ink } from '@bwm/design';
import { useState } from 'react';
import { Pressable, View } from 'react-native';
import Svg, { Circle, Line, Path } from 'react-native-svg';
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

/** Change over time, up to two lines. Touch a point to read it; the newest is read out at first. */
export function Trend({ labels, lines, names, from, format }: { labels: string[]; lines: number[][]; names: string[]; from: number; format: (n: number) => string }) {
    const [at, setAt] = useState(labels.length - 1);
    const [width, setWidth] = useState(300);
    const [H, edge] = [170, 14];
    const top = Math.max(...lines.flat());
    const x = (i: number) => (width / labels.length) * (i + 0.5);
    const y = (v: number) => edge + (H - 2 * edge) * (1 - (v - from) / Math.max(1, top - from));
    return (
        <View style={{ gap: 8 }}>
            <View accessibilityLiveRegion="polite" style={{ gap: 3 }}>
                <T look="mute">{labels[at]}</T>
                {lines.map((l, k) => <View key={names[k]} style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}><View style={{ width: 12, height: 12, borderRadius: 4, backgroundColor: chart[k] }} /><T>{names[k]}</T><T look="head">{format(l[at] ?? 0)}</T></View>)}
            </View>
            <View onLayout={(e) => setWidth(e.nativeEvent.layout.width)} style={{ height: H, borderBottomWidth: 1, borderColor: ink.line }}>
                <Svg width={width} height={H} style={{ position: 'absolute' }}>
                    <Line x1={x(at)} x2={x(at)} y1={0} y2={H} stroke={ink.line} strokeWidth={2} />
                    {lines.map((l, k) => <Path key={names[k]} d={l.map((v, i) => `${i ? 'L' : 'M'}${x(i)} ${y(v)}`).join('')} fill="none" stroke={chart[k]} strokeWidth={3} strokeLinecap="round" strokeLinejoin="round" />)}
                    {lines.map((l, k) => <Circle key={names[k]} cx={x(at)} cy={y(l[at] ?? from)} r={6} fill={chart[k]} stroke="#fff" strokeWidth={2} />)}
                </Svg>
                <View style={{ flexDirection: 'row', height: H }}>{labels.map((l, i) => <Pressable key={l} accessibilityRole="button" accessibilityState={{ selected: i === at }} accessibilityLabel={`${l}: ${lines.map((v, k) => `${names[k]} ${format(v[i] ?? 0)}`).join(', ')}`} onPress={() => setAt(i)} style={{ flex: 1 }} />)}</View>
            </View>
            <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}><T look="mute">{labels[0]}</T><T look="mute">{labels.at(-1)}</T></View>
        </View>
    );
}
