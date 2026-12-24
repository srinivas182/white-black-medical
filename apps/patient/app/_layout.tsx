import { Frame, SessionProvider, SignIn, useDesignFonts, useSession, type MenuItem } from '@bwm/mobile';
import { Slot } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { CalendarDays, House, ShieldCheck, UserPlus } from '@bwm/mobile/icons';
import { SafeAreaProvider } from 'react-native-safe-area-context';

const menu: MenuItem[] = [
    { path: '/', label: 'Home', icon: House, area: 'day' },
    { path: '/visits', also: ['/places', '/book', '/visit'], label: 'Visits', icon: CalendarDays, area: 'centres' },
    { path: '/add', label: 'Add', icon: UserPlus, area: 'support' },
    { path: '/privacy', label: 'Privacy', icon: ShieldCheck, area: 'control' },
];

function Gate() {
    const { state } = useSession();
    if (state === 'opening') return null;
    return state === 'out' ? <SignIn welcome="Your care, in one place" /> : <Frame menu={menu}><Slot /></Frame>;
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
