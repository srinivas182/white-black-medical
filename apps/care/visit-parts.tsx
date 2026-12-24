import type { VisitLine } from '@bwm/api';
import { areas, ink } from '@bwm/design';
import { visitStates } from '@bwm/domain/visit';
import { T, visitLooks } from '@bwm/mobile';
import { useRouter } from 'expo-router';
import { Pressable, View } from 'react-native';

export function VisitRow({ visit: v }: { visit: VisitLine }) {
    const router = useRouter();
    const [area, Icon] = visitLooks[v.state];
    const c = areas[area];
    return (
        <Pressable accessibilityRole="button" accessibilityLabel={`Open the visit of ${v.patient} at ${v.time}`} onPress={() => router.push({ pathname: '/visit', params: { id: v.id } })} style={({ pressed }) => [{ flexDirection: 'row', gap: 13, borderRadius: 22, borderWidth: 1.5, borderColor: ink.line, padding: 12 }, pressed && { opacity: 0.6 }]}>
            <View style={{ alignSelf: 'flex-start', minWidth: 68, alignItems: 'center', borderRadius: 14, backgroundColor: c.tint, paddingHorizontal: 9, paddingVertical: 9 }}><T look="head" style={{ fontSize: 20, color: c.ink }}>{v.time}</T></View>
            <View style={{ flex: 1, gap: 2 }}>
                <T look="head">{v.patient}</T>
                {v.unchecked && <T look="strong">Check who this is</T>}
                <T look="mute">{v.service}, {v.person}{v.room ? `, ${v.room}` : ''}</T>
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6 }}><Icon size={18} color={c.ink} /><T look="strong" style={{ color: c.ink }}>{v.since ? `Waiting since ${v.since}` : visitStates[v.state]}</T></View>
            </View>
        </Pressable>
    );
}
