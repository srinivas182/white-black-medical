import type { VisitLine } from '@bwm/api';
import { areas, ink, type Area } from '@bwm/design';
import { visitStates, type VisitState } from '@bwm/domain/visit';
import { T } from '@bwm/mobile';
import { Ban, CalendarCheck, Check, ChevronLeft, ChevronRight, DoorOpen, Stethoscope, UserX, type LucideIcon } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { Pressable, View } from 'react-native';
import { day as dayText } from './patient-words';

export const visitLooks: Record<VisitState, [Area, LucideIcon]> = { booked: ['centres', CalendarCheck], arrived: ['day', DoorOpen], inside: ['support', Stethoscope], done: ['money', Check], missed: ['store', UserX], cancelled: ['control', Ban] };

export function VisitRow({ visit: v }: { visit: VisitLine }) {
    const router = useRouter();
    const [area, Icon] = visitLooks[v.state];
    const c = areas[area];
    return (
        <Pressable accessibilityRole="button" accessibilityLabel={`Open the visit of ${v.patient} at ${v.time}`} onPress={() => router.push({ pathname: '/visit', params: { id: v.id } })} style={({ pressed }) => [{ flexDirection: 'row', gap: 13, borderRadius: 22, borderWidth: 1.5, borderColor: ink.line, padding: 12 }, pressed && { opacity: 0.6 }]}>
            <View style={{ alignSelf: 'flex-start', minWidth: 68, alignItems: 'center', borderRadius: 14, backgroundColor: c.tint, paddingHorizontal: 9, paddingVertical: 9 }}><T look="head" style={{ fontSize: 20, color: c.ink }}>{v.time}</T></View>
            <View style={{ flex: 1, gap: 2 }}>
                <T look="head">{v.patient}</T>
                <T look="mute">{v.service}, {v.person}{v.room ? `, ${v.room}` : ''}</T>
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6 }}><Icon size={18} color={c.ink} /><T look="strong" style={{ color: c.ink }}>{v.since ? `Waiting since ${v.since}` : visitStates[v.state]}</T></View>
            </View>
        </Pressable>
    );
}

export interface DayChip { day: string; name: string; number: string; label: string; off?: boolean }
/** Seven days to tap, with a week back and a week on. */
export function DayStrip({ days, on, area, onDay, onWeek }: { days: DayChip[]; on: string; area: Area; onDay: (day: string) => void; onWeek: (by: -7 | 7) => void }) {
    const c = areas[area];
    const arrow = (label: string, by: -7 | 7, Icon: LucideIcon) => <Pressable accessibilityRole="button" accessibilityLabel={label} onPress={() => onWeek(by)} style={({ pressed }) => [{ width: 48, minHeight: 48, borderRadius: 16, borderWidth: 1.5, borderColor: ink.line, alignItems: 'center', justifyContent: 'center' }, pressed && { opacity: 0.6 }]}><Icon size={22} color={ink.text} /></Pressable>;
    return (
        <View style={{ gap: 8 }}>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6 }}>
                {arrow('Week before', -7, ChevronLeft)}
                <T look="strong" style={{ flex: 1, textAlign: 'center' }}>{days[0] ? `${dayText(days[0].day)} to ${dayText(days.at(-1)!.day)}` : ''}</T>
                {arrow('Week after', 7, ChevronRight)}
            </View>
            <View style={{ flexDirection: 'row', gap: 3 }}>
                {days.map((d) => {
                    const picked = d.day === on;
                    const colour = picked ? '#fff' : d.off ? ink.mute : ink.text;
                    return (
                        <Pressable key={d.day} accessibilityRole="button" accessibilityLabel={d.label} accessibilityState={{ selected: picked, disabled: !!d.off }} disabled={d.off} onPress={() => onDay(d.day)} style={({ pressed }) => [{ flex: 1, minHeight: 64, borderRadius: 16, borderWidth: 2, borderColor: picked ? c.base : ink.line, backgroundColor: picked ? c.base : d.off ? '#f1f4fa' : '#fff', alignItems: 'center', justifyContent: 'center' }, pressed && { opacity: 0.6 }]}>
                            <T style={{ color: colour, fontSize: 15 }}>{d.name}</T><T look="head" style={{ color: colour }}>{d.number.split(' ')[0]}</T>
                        </Pressable>
                    );
                })}
            </View>
        </View>
    );
}
