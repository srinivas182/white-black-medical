import { Frame, SessionProvider, SignIn, useDesignFonts, useSession, type MenuItem } from '@bwm/mobile';
import { Slot } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { CalendarDays, HeartPulse, ReceiptText, Sun, Wallet } from '@bwm/mobile/icons';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { useWork, WorkGate } from '../work';

/** One app for all 40 roles. Each sprint adds the menus of its roles here; the server checks every request. */
const menu = (can: { patients: boolean; bills: boolean; diary: boolean }): MenuItem[] => [
    { path: '/', label: 'My day', icon: Sun, area: 'centres' },
    ...(can.diary ? [{ path: '/diary', also: ['/visit', '/book'], label: 'Diary', icon: CalendarDays, area: 'control' } as const] : []),
    ...(can.patients ? [{ path: '/patients', also: ['/patient', '/register'], label: 'Patients', icon: HeartPulse, area: 'store' } as const] : []),
    ...(can.bills ? [{ path: '/bills', also: ['/bill', '/new-bill', '/cash', '/drawer'], label: 'Bills', icon: ReceiptText, area: 'day' } as const] : []),
    { path: '/prices', label: 'Prices', icon: Wallet, area: 'money' },
];

function Inside() {
    return <Frame menu={menu(useWork().home.can)}><Slot /></Frame>;
}

function Gate() {
    const { state } = useSession();
    if (state === 'opening') return null;
    return state === 'out' ? <SignIn welcome="For care teams" /> : <WorkGate><Inside /></WorkGate>;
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
