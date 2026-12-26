import { say, t } from '@bwm/domain/words';
import { areas, ink, status, type Area } from '@bwm/design';
import type { VisitState } from '@bwm/domain/visit';
import { Pressable, View } from 'react-native';
import { Ban, CalendarCheck, Check, ChevronLeft, ChevronRight, DoorOpen, Stethoscope, UserX, type LucideIcon } from './icons';
import { T } from './parts';

export const sexes = { female: 'Female', male: 'Male', other: 'Other' } as const;
export const idKinds = { za: 'South African ID', passport: 'Passport', none: 'No ID now' } as const;

const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
/** Written by hand: not every phone knows every language setting. */
export const dayText = (iso: string) => { const [y, m, d] = iso.split('-').map(Number); return `${d} ${say(months[(m ?? 1) - 1]!)} ${y}`; };

const names = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
/** Thu 7 Jan */
export const shortDay = (iso: string) => `${say(names[new Date(`${iso}T12:00:00Z`).getUTCDay()]!)} ${dayText(iso).split(' ').slice(0, 2).join(' ')}`;

export const visitLooks: Record<VisitState, [Area, LucideIcon]> = { booked: ['centres', CalendarCheck], arrived: ['day', DoorOpen], inside: ['support', Stethoscope], done: ['money', Check], missed: ['store', UserX], cancelled: ['control', Ban] };

/** A few answers next to each other, one can be chosen. */
export function Chips<K extends string>({ name, options, value, onChange, error }: { name: string; options: Record<K, string>; value: string; onChange: (k: K) => void; error?: string }) {
    return (
        <View style={{ gap: 7 }}>
            <T look="strong">{name}</T>
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
                {(Object.entries(options) as [K, string][]).map(([k, label]) => {
                    const on = value === k;
                    return <Pressable key={k} accessibilityRole="button" accessibilityLabel={label} accessibilityState={{ selected: on }} onPress={() => onChange(k)} style={{ minHeight: 48, maxWidth: '100%', paddingVertical: 8, justifyContent: 'center', borderRadius: 24, borderWidth: 2, paddingHorizontal: 17, borderColor: on ? ink.text : ink.line, backgroundColor: on ? ink.text : '#fff' }}><T look="strong" style={{ color: on ? '#fff' : ink.text }}>{label}</T></Pressable>;
                })}
            </View>
            {error && <T look="strong" accessibilityRole="alert" style={{ color: status.bad }}>{error}</T>}
        </View>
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
                {arrow(t`Week before`, -7, ChevronLeft)}
                <T look="strong" style={{ flex: 1, textAlign: 'center' }}>{days[0] ? t`${dayText(days[0].day)} to ${dayText(days.at(-1)!.day)}` : ''}</T>
                {arrow(t`Week after`, 7, ChevronRight)}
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
