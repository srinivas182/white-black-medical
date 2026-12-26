import { say, t } from '@bwm/domain/words';
import { AtkinsonHyperlegibleNext_400Regular, AtkinsonHyperlegibleNext_600SemiBold } from '@expo-google-fonts/atkinson-hyperlegible-next';
import { Gabarito_700Bold } from '@expo-google-fonts/gabarito';
import { areas, ink, type Area } from '@bwm/design';
import type { Message } from '@bwm/api';
import { useFonts } from 'expo-font';
import { usePathname, useRouter } from 'expo-router';
import { CircleQuestionMark, LogOut, type LucideIcon } from './icons';
import { createContext, useContext, type ReactNode } from 'react';
import { ActivityIndicator, Pressable, RefreshControl, ScrollView, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { AreaContext, Notice, T } from './parts';
import { useSession } from './session';

export const useDesignFonts = (): boolean => { const [ready, failed] = useFonts({ Gabarito_700Bold, AtkinsonHyperlegibleNext_400Regular, AtkinsonHyperlegibleNext_600SemiBold }); return ready || failed !== null; };

export interface MenuItem { path: '/' | `/${string}`; /** Screens that belong to this menu. */ also?: readonly string[]; label: string; icon: LucideIcon; area: Area }

/** An app can say no to signing out, for example while steps wait for internet. */
export const SignOutGuard = createContext<() => boolean>(() => true);

/** The white bar at the thumb. Everything else is the open screen. */
export function Frame({ menu, children }: { menu: MenuItem[]; children: ReactNode }) {
    const at = usePathname();
    const router = useRouter();
    const edge = useSafeAreaInsets();
    const { looking } = useSession();
    const open = menu.find((m) => m.path === at || m.also?.includes(at)) ?? menu[0];
    return (
        <AreaContext value={open?.area ?? 'day'}>
            <View style={{ flex: 1, backgroundColor: '#fff' }}>
                <View style={{ flex: 1 }}>{children}</View>
                {looking && <View style={{ backgroundColor: '#fff1cf', paddingVertical: 8, paddingHorizontal: 14 }}><T look="strong" maxFontSizeMultiplier={1.4} style={{ textAlign: 'center' }}>{t`You are looking around. Nobody here is real.`}</T></View>}
                <View accessibilityRole="tablist" style={{ flexDirection: 'row', borderTopWidth: 1, borderColor: ink.line, paddingBottom: edge.bottom, backgroundColor: '#fff' }}>
                    {menu.map((m) => {
                        const on = m === open;
                        return (
                            <Pressable key={m.path} accessibilityRole="tab" accessibilityLabel={say(m.label)} accessibilityState={{ selected: on }} onPress={() => router.navigate(m.path as '/')} style={{ flex: 1, minHeight: 66, alignItems: 'center', justifyContent: 'center', gap: 3 }}>
                                <View style={{ width: 50, height: 32, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: on ? areas[m.area].base : 'transparent' }}><m.icon size={22} color={on ? '#fff' : areas[m.area].base} /></View>
                                <T look="strong" maxFontSizeMultiplier={1.2} style={{ fontSize: 15, lineHeight: 19, color: on ? ink.text : ink.mute }}>{say(m.label)}</T>
                            </Pressable>
                        );
                    })}
                </View>
            </View>
        </AreaContext>
    );
}

/** One page: small line, title, help, sign out, message, content. Pull down to load again. */
export function Screen({ under, title, message = null, busy, again, children }: { under: string; title: string; message?: Message | null; busy?: boolean; again?: () => Promise<void>; children?: ReactNode }) {
    const edge = useSafeAreaInsets();
    const { signOut } = useSession();
    const mayGo = useContext(SignOutGuard);
    const router = useRouter();
    const at = usePathname();
    return (
        <ScrollView keyboardShouldPersistTaps="handled" refreshControl={again && <RefreshControl refreshing={false} onRefresh={again} />} contentContainerStyle={{ padding: 16, paddingTop: edge.top + 14, paddingBottom: 30, gap: 14 }}>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
                <View style={{ flex: 1 }}><T look="mute">{under}</T><T look="title" style={{ fontSize: 28, lineHeight: 32 }}>{title}</T></View>
                {at !== '/help' && <Pressable accessibilityRole="button" accessibilityLabel={t`Help`} onPress={() => router.navigate({ pathname: '/help' as '/', params: { from: at } })} style={{ width: 46, height: 46, borderRadius: 23, backgroundColor: ink.menu, alignItems: 'center', justifyContent: 'center' }}><CircleQuestionMark size={23} color="#fff" /></Pressable>}
                <Pressable accessibilityRole="button" accessibilityLabel={t`Sign out`} onPress={() => { if (mayGo()) void signOut(); }} style={{ width: 46, height: 46, borderRadius: 23, backgroundColor: '#f1f4fa', alignItems: 'center', justifyContent: 'center' }}><LogOut size={21} color={ink.text} /></Pressable>
            </View>
            <Notice message={message} />
            {busy && !children ? <ActivityIndicator size="large" color={ink.menu} accessibilityLabel={t`One moment`} style={{ marginTop: 60 }} /> : children}
        </ScrollView>
    );
}
