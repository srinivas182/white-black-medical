import { Frame, SessionProvider, SignIn, useDesignFonts, useSession, type MenuItem } from '@bwm/mobile';
import { Slot } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { CalendarDays, HeartPulse, House, ShieldCheck, UserPlus } from '@bwm/mobile/icons';
import { BirthDate } from '../birth-date';
import { SafeAreaProvider } from 'react-native-safe-area-context';

const menu: MenuItem[] = [
    { path: '/', label: 'Home', icon: House, area: 'day' },
    { path: '/visits', also: ['/places', '/book', '/visit', '/online', '/packages'], label: 'Visits', icon: CalendarDays, area: 'centres' },
    { path: '/passport', also: ['/share', '/scripts'], label: 'Passport', icon: HeartPulse, area: 'store' },
    { path: '/add', label: 'Add', icon: UserPlus, area: 'support' },
    { path: '/privacy', label: 'Privacy', icon: ShieldCheck, area: 'control' },
];

function Gate() {
    const { state } = useSession();
    if (state === 'opening') return null;
    return state === 'out' ? <SignIn welcome="Your care, in one place" /> : <BirthDate><Frame menu={menu}><Slot /></Frame></BirthDate>;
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
