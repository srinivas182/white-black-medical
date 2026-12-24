import { Frame, SessionProvider, SignIn, useDesignFonts, useSession, type MenuItem } from '@bwm/mobile';
import { Slot } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { Sun, Wallet } from '@bwm/mobile/icons';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { WorkGate } from '../work';

/** One app for all 40 roles. Each sprint adds the menus of its roles here; the server checks every request. */
const menu: MenuItem[] = [
    { path: '/', label: 'My day', icon: Sun, area: 'centres' },
    { path: '/prices', label: 'Prices', icon: Wallet, area: 'money' },
];

function Gate() {
    const { state } = useSession();
    if (state === 'opening') return null;
    return state === 'out' ? <SignIn welcome="For care teams" /> : <WorkGate><Frame menu={menu}><Slot /></Frame></WorkGate>;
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
