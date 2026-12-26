import { sayFilled, t } from '@bwm/domain/words';
import { areas, ink, status, touchTarget, type Area } from '@bwm/design';
import type { Message } from '@bwm/api';
import { LinearGradient } from 'expo-linear-gradient';
import { CircleAlert, Hand, type LucideIcon } from './icons';
import { createContext, useContext, type ReactNode } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View, type TextInputProps, type TextProps } from 'react-native';
import { DoneFlower } from './flower';

/** The colour of the open menu. Buttons and panels inside follow it. */
export const AreaContext = createContext<Area>('centres');
export const useArea = (area?: Area) => { const open = useContext(AreaContext); return areas[area ?? open]; };

export const font = { head: 'Gabarito_700Bold', text: 'AtkinsonHyperlegibleNext_400Regular', strong: 'AtkinsonHyperlegibleNext_600SemiBold' } as const;
const mix: Record<Area, [string, string]> = { day: ['#ffe6d8', '#eae6ff'], centres: ['#f3eaff', '#ffe9da'], store: ['#ffe3ee', '#ece6ff'], money: ['#def0ff', '#fff0cf'], support: ['#efe6ff', '#dff1ff'], control: ['#ffe3f0', '#ffeeda'], setup: ['#e4e9ff', '#ffe6f0'] };

type Look = 'body' | 'strong' | 'mute' | 'head' | 'title' | 'number';
/** All text goes through here, so it always follows the text size of the phone. */
export function T({ look = 'body', style, ...rest }: TextProps & { look?: Look }) {
    return <Text {...rest} style={[text[look], style]} accessibilityRole={look === 'title' ? 'header' : rest.accessibilityRole} />;
}

export function Panel({ children, area }: { children: ReactNode; area?: Area }) {
    const open = useContext(AreaContext);
    const key = area ?? open;
    return <LinearGradient colors={[areas[key].tint, ...mix[key]]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={box.panel}>{children}</LinearGradient>;
}

export function IconBox({ icon: Icon, area, size = 44 }: { icon: LucideIcon; area?: Area; size?: number }) {
    const c = useArea(area);
    return <LinearGradient colors={[c.light, c.base]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={[box.icon, { width: size, height: size }]}><Icon size={size * 0.52} color="#fff" /></LinearGradient>;
}

export function Button({ label, about, onPress, icon: Icon, quiet, busy, area }: { label: string; /** Only read aloud, when many buttons have the same word. */ about?: string; onPress: () => void; icon?: LucideIcon; quiet?: boolean; busy?: boolean; area?: Area }) {
    const c = useArea(area);
    const colour = quiet ? ink.text : '#fff';
    return (
        <Pressable accessibilityRole="button" accessibilityLabel={about ? `${label}: ${about}` : label} accessibilityState={{ disabled: !!busy, busy: !!busy }} disabled={busy} onPress={onPress} style={({ pressed }) => [box.button, quiet ? box.quiet : { backgroundColor: c.base }, (pressed || busy) && { opacity: 0.6 }]}>
            {Icon && <Icon size={21} color={colour} />}
            <T look="head" style={{ color: colour, fontSize: 18, flexShrink: 1, textAlign: 'center' }}>{busy ? t`One moment` : label}</T>
        </Pressable>
    );
}

export function Field({ label, error, big, ...rest }: TextInputProps & { label: string; error?: string; big?: boolean }) {
    return (
        <View style={{ gap: 6 }}>
            <T look="strong">{label}</T>
            <TextInput accessibilityLabel={label} placeholderTextColor={ink.mute} {...rest} style={[box.input, big && { fontFamily: font.head, fontSize: 26, minHeight: 60 }, rest.multiline && { minHeight: 84, paddingVertical: 13, textAlignVertical: 'top' }, !!error && { borderColor: status.bad, borderWidth: 2 }]} />
            {!!error && <View accessibilityRole="alert" style={box.row}><CircleAlert size={19} color={status.bad} /><T look="strong" style={{ color: status.bad, flex: 1 }}>{sayFilled(error)}</T></View>}
        </View>
    );
}

export function Notice({ message }: { message: Message | null }) {
    if (!message) return null;
    const look = { done: '#e2f5ec', stopped: '#fff1cf', failed: '#fde7ea' }[message.kind];
    return (
        <View accessibilityRole="alert" accessibilityLiveRegion="polite" style={[box.notice, { backgroundColor: look }]}>
            {message.kind === 'done' ? <DoneFlower /> : <View style={[box.icon, { width: 44, height: 44, backgroundColor: message.kind === 'stopped' ? status.warn : status.bad }]}>{message.kind === 'stopped' ? <Hand size={24} color={ink.text} /> : <CircleAlert size={24} color="#fff" />}</View>}
            <View style={{ flex: 1 }}><T look="head">{sayFilled(message.title)}</T><T>{sayFilled(message.text)}</T></View>
        </View>
    );
}

export function Card({ title, note, children }: { title?: string; note?: string; children: ReactNode }) {
    return <View style={box.card}>{title && <View><T look="head" style={{ fontSize: 21 }}>{title}</T>{note && <T look="mute">{note}</T>}</View>}{children}</View>;
}

export interface Tile { area: Area; icon: LucideIcon; value: string; label: string; note?: string }
export function Tiles({ tiles }: { tiles: Tile[] }) {
    return (
        <View style={box.tiles}>
            {tiles.map((t) => (
                <View key={t.label} accessible accessibilityLabel={`${t.label}: ${t.value}. ${t.note ?? ''}`} style={[box.tile, { backgroundColor: areas[t.area].tint }]}>
                    <IconBox icon={t.icon} area={t.area} size={36} />
                    <T style={{ marginTop: 8 }}>{t.label}</T>
                    <T look="number" style={{ color: areas[t.area].ink }}>{t.value}</T>
                    {t.note && <T look="mute">{t.note}</T>}
                </View>
            ))}
        </View>
    );
}

export function Choice({ title, note, icon, area, on, picture, onPress }: { title: string; note?: string; /** Stands in place of the icon. */ picture?: ReactNode; icon: LucideIcon; area: Area; on?: boolean; onPress: () => void }) {
    const c = useArea();
    return (
        <Pressable accessibilityRole="button" accessibilityLabel={note ? `${title}, ${note}` : title} accessibilityState={{ selected: !!on }} onPress={onPress} style={({ pressed }) => [box.choice, on && { borderColor: c.base, backgroundColor: c.tint }, pressed && { opacity: 0.6 }]}>
            {picture ?? <IconBox icon={icon} area={area} />}
            <View style={{ flex: 1 }}><T look="head" style={{ fontSize: 18 }}>{title}</T>{note && <T look="mute">{note}</T>}</View>
        </Pressable>
    );
}

export const text = StyleSheet.create({
    body: { fontFamily: font.text, fontSize: 17, lineHeight: 24, color: ink.text },
    strong: { fontFamily: font.strong, fontSize: 17, lineHeight: 24, color: ink.text },
    mute: { fontFamily: font.text, fontSize: 16, lineHeight: 22, color: ink.mute },
    head: { fontFamily: font.head, fontSize: 19, lineHeight: 24, color: ink.text },
    title: { fontFamily: font.head, fontSize: 32, lineHeight: 36, color: ink.text },
    number: { fontFamily: font.head, fontSize: 28, lineHeight: 34 },
});
export const box = StyleSheet.create({
    panel: { borderRadius: 28, padding: 20, gap: 14 },
    icon: { borderRadius: 14, alignItems: 'center', justifyContent: 'center' },
    button: { minHeight: 52, borderRadius: 18, paddingHorizontal: 18, paddingVertical: 10, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 9 },
    quiet: { backgroundColor: '#fff', borderWidth: 1.5, borderColor: ink.line },
    input: { minHeight: 52, borderRadius: 18, borderWidth: 1.5, borderColor: '#8b94a8', paddingHorizontal: 15, fontFamily: font.text, fontSize: 18, color: ink.text, backgroundColor: '#fff' },
    row: { flexDirection: 'row', alignItems: 'center', gap: 7 },
    notice: { borderRadius: 24, padding: 15, flexDirection: 'row', alignItems: 'center', gap: 13 },
    card: { borderRadius: 24, borderWidth: 1.5, borderColor: ink.line, padding: 17, gap: 13, backgroundColor: '#fff' },
    tiles: { flexDirection: 'row', flexWrap: 'wrap', gap: 10 },
    tile: { flexGrow: 1, flexBasis: '45%', borderRadius: 24, padding: 14 },
    choice: { minHeight: touchTarget + 20, borderRadius: 20, borderWidth: 2, borderColor: ink.line, padding: 11, flexDirection: 'row', alignItems: 'center', gap: 13, backgroundColor: '#fff' },
});
