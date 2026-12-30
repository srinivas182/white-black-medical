import { t } from '@bwm/domain/words';
import { Frame, SessionProvider, SignIn, UpdateGate, SignOutGuard, useDesignFonts, useSession, type MenuItem } from '@bwm/mobile';
import { Slot, useRouter } from 'expo-router';
import { useEffect } from 'react';
import { StatusBar } from 'expo-status-bar';
import { CalendarDays, HeartPulse, House, ShieldCheck, UserPlus } from '@bwm/mobile/icons';
import { forgetNotices, useNoticeTaps } from '@bwm/mobile/account';
import { BirthDate } from '../birth-date';
import { forget, read, write } from '../pocket';
import { pockets, somethingWaits } from '../waiting';
import config from '../app.json';
import { SafeAreaProvider } from 'react-native-safe-area-context';

/** The texts of the chosen language. Nothing about a person, so they stay when somebody signs out. */
const shelf = { read: () => read<{ lang: string; texts: Record<string, string> }>('words'), write: (kept: object | null) => { if (kept) write('words', kept); else forget('words'); } };

const menu: MenuItem[] = [
    { path: '/', also: ['/home-care', '/money', '/bill'], label: 'Home', icon: House, area: 'day' },
    { path: '/visits', also: ['/places', '/book', '/visit', '/online', '/packages', '/next', '/my-hospital', '/stay', '/operation', '/hospital-day', '/going-home', '/stay-medicines', '/family-news', '/says'], label: 'Visits', icon: CalendarDays, area: 'centres' },
    { path: '/passport', also: ['/share', '/scripts', '/treatment', '/results', '/result', '/picture', '/emergency', '/implants', '/systems', '/work'], label: 'Passport', icon: HeartPulse, area: 'store' },
    { path: '/add', label: 'Add', icon: UserPlus, area: 'support' },
    { path: '/privacy', label: 'Privacy', icon: ShieldCheck, area: 'control' },
];

/** Every place that a notification may open has a screen in the menu. */
function Taps() { useNoticeTaps((path) => menu.some((m) => m.path === path || m.also?.includes(path)) || path === '/help'); return null; }

function Gate() {
    const { state } = useSession();
    const router = useRouter();
    // Whoever signs in next on this phone must not find the list of somebody else.
    useEffect(() => { if (state === 'out') { pockets.forEach(forget); void forgetNotices(); } }, [state]);
    /** Taps that wait would be lost. */
    const mayGo = () => { const waits = pockets.find(somethingWaits); if (waits) router.navigate(waits === 'home' ? '/home-care' : '/treatment'); return !waits; };
    if (state === 'opening') return null;
    return state === 'out' ? <SignIn welcome={t`Your care, in one place`} /> : <SignOutGuard value={mayGo}><BirthDate><Taps /><Frame menu={menu}><Slot /></Frame></BirthDate></SignOutGuard>;
}

export default function Layout() {
    if (!useDesignFonts()) return null;
    return (
        <SafeAreaProvider>
            <StatusBar style="dark" />
            <SessionProvider shelf={shelf} address={process.env.EXPO_PUBLIC_API_URL ?? 'http://localhost:8000'} lookAddress={process.env.EXPO_PUBLIC_LOOK_URL ?? (process.env.EXPO_PUBLIC_API_URL ? undefined : 'http://localhost:8000')} app={`patient/${config.expo.version}`}><UpdateGate><Gate /></UpdateGate></SessionProvider>
        </SafeAreaProvider>
    );
}
