import { say as sayIt, t } from '@bwm/domain/words';
import { areas, ink, type Area } from '@bwm/design';
import { Check, type LucideIcon } from './icons';
import { View } from 'react-native';
import Svg, { Circle, Defs, Ellipse, G, LinearGradient, Path, Stop } from 'react-native-svg';
import { font, T } from './parts';

export interface Petal { icon: LucideIcon; label: string; area: Area; done?: boolean }

const path = (n: number): string => {
    const w = Math.min(46, 250 / n);
    return `M0 -52 C ${w * 0.7} -62 ${w} -92 ${w} -112 C ${w} -140 ${w * 0.55} -156 0 -156 C ${-w * 0.55} -156 ${-w} -140 ${-w} -112 C ${-w} -92 ${-w * 0.7} -62 0 -52 Z`;
};

/** One petal per job, the same sign as on the website. Gold with a tick means done. */
export function Flower({ petals, value, caption, size = 220 }: { petals: Petal[]; value: string; caption: string; size?: number }) {
    const middle = size / 2;
    const far = (112 / 340) * size;
    return (
        <View accessible accessibilityRole="image" accessibilityLabel={`${value} ${caption}. ${petals.map((p) => `${sayIt(p.label)}: ${p.done ? t`done` : t`open`}`).join(', ')}`} style={{ alignItems: 'center', gap: 4 }}>
            <View style={{ width: size, height: size }}>
                <Svg width={size} height={size} viewBox="-170 -170 340 340">
                    <Defs>{petals.map((p, i) => <LinearGradient key={p.label} id={`petal${i}`} x1="0" y1="0" x2="0" y2="1"><Stop offset="0" stopColor={areas[p.area].light} /><Stop offset="1" stopColor={areas[p.area].base} /></LinearGradient>)}</Defs>
                    {petals.map((p, i) => <G key={p.label} transform={`rotate(${(i * 360) / petals.length})`}><Path d={path(petals.length)} fill={p.done ? '#ffd15c' : `url(#petal${i})`} /></G>)}
                </Svg>
                {petals.map((p, i) => {
                    const turn = (i * 2 * Math.PI) / petals.length;
                    const Icon = p.done ? Check : p.icon;
                    return <View key={p.label} style={{ position: 'absolute', left: middle + far * Math.sin(turn) - 10, top: middle - far * Math.cos(turn) - 10 }}><Icon size={20} color={p.done ? '#6b4800' : '#fff'} /></View>;
                })}
                <View style={{ position: 'absolute', inset: 0, alignItems: 'center', justifyContent: 'center' }}>
                    <T maxFontSizeMultiplier={1.1} style={{ fontFamily: font.head, color: ink.text, fontSize: value.length > 3 ? 21 : 36, lineHeight: 42 }}>{value}</T>
                </View>
            </View>
            <T look="strong">{caption}</T>
        </View>
    );
}

export function DoneFlower() {
    return (
        <Svg width={46} height={46} viewBox="-22 -22 44 44">
            {[0, 60, 120, 180, 240, 300].map((d) => <G key={d} transform={`rotate(${d})`}><Ellipse cx={0} cy={-12} rx={7} ry={9} fill="#ffd15c" /></G>)}
            <Circle r={9} fill="#fff" />
            <Path d="M-4 0l3 3 5-6" fill="none" stroke="#0a7550" strokeWidth={2.6} strokeLinecap="round" strokeLinejoin="round" />
        </Svg>
    );
}
