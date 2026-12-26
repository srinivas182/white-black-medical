import { Frame, SessionProvider, SignIn, SignOutGuard, useDesignFonts, useSession, type MenuItem } from '@bwm/mobile';
import { Slot, useRouter } from 'expo-router';
import { useEffect } from 'react';
import { StatusBar } from 'expo-status-bar';
import { CalendarDays, HeartPulse, House, ShieldCheck, UserPlus } from '@bwm/mobile/icons';
import { BirthDate } from '../birth-date';
import { forget } from '../pocket';
import { pockets, somethingWaits } from '../waiting';
import { SafeAreaProvider } from 'react-native-safe-area-context';

const menu: MenuItem[] = [
    { path: '/', also: ['/home-care'], label: 'Home', icon: House, area: 'day' },
    { path: '/visits', also: ['/places', '/book', '/visit', '/online', '/packages', '/next'], label: 'Visits', icon: CalendarDays, area: 'centres' },
    { path: '/passport', also: ['/share', '/scripts', '/treatment'], label: 'Passport', icon: HeartPulse, area: 'store' },
    { path: '/add', label: 'Add', icon: UserPlus, area: 'support' },
    { path: '/privacy', label: 'Privacy', icon: ShieldCheck, area: 'control' },
];

function Gate() {
    const { state } = useSession();
    const router = useRouter();
    // Whoever signs in next on this phone must not find the list of somebody else.
    useEffect(() => { if (state === 'out') pockets.forEach(forget); }, [state]);
    /** Taps that wait would be lost. */
    const mayGo = () => { const waits = pockets.find(somethingWaits); if (waits) router.navigate(waits === 'home' ? '/home-care' : '/treatment'); return !waits; };
    if (state === 'opening') return null;
    return state === 'out' ? <SignIn welcome="Your care, in one place" /> : <SignOutGuard value={mayGo}><BirthDate><Frame menu={menu}><Slot /></Frame></BirthDate></SignOutGuard>;
}

export default function Layout() {
    if (!useDesignFonts()) return null;
    return (
        <SafeAreaProvider>
            <StatusBar style="dark" />
            <SessionProvider address={process.env.EXPO_PUBLIC_API_URL ?? 'http://localhost:8000'}><Gate /></SessionProvider>
        </SafeAreaProvider>
    );
}
