import { Frame, SessionProvider, SignIn, UpdateGate, useDesignFonts, useSession, type MenuItem } from '@bwm/mobile';
import { CircleUser, ListChecks, Sun, Truck, Undo2, Wrench } from '@bwm/mobile/icons';
import { Slot } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import config from '../app.json';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { StepsProvider } from '../steps';
import { useWork, WorkGate } from '../work';

/** Menus follow the work of the person. The server checks every request. */
function Inside() {
    const { does, home } = useWork();
    const menu: MenuItem[] = [
        { path: '/', label: 'My day', icon: Sun, area: 'day' },
        ...(does('warehouse') && home.new ? [{ path: '/picks', also: ['/pick'], label: 'Pick', icon: ListChecks, area: 'store' } as const] : []),
        ...(does('driver') ? [{ path: '/route', also: ['/stop', '/load'], label: 'Route', icon: Truck, area: 'centres' } as const] : []),
        ...(does('technician') ? [{ path: '/jobs', also: ['/job'], label: 'Machines', icon: Wrench, area: 'money' } as const] : []),
        ...(home.numbers.errands || (home.new && does('driver')) ? [{ path: '/errands', also: ['/errand'], label: 'Fetch', icon: Undo2, area: 'support' } as const] : []),
        { path: '/me', also: ['/help'], label: 'Me', icon: CircleUser, area: 'support' },
    ];
    return <Frame menu={menu}><Slot /></Frame>;
}

function Gate() {
    const { state } = useSession();
    if (state === 'opening') return null;
    return state === 'out' ? <SignIn welcome="For warehouse, drivers and technicians" /> : <StepsProvider><WorkGate><Inside /></WorkGate></StepsProvider>;
}

export default function Layout() {
    if (!useDesignFonts()) return null;
    return (
        <SafeAreaProvider>
            <StatusBar style="dark" />
            <SessionProvider address={process.env.EXPO_PUBLIC_API_URL ?? 'http://localhost:8000'} lookAddress={process.env.EXPO_PUBLIC_LOOK_URL ?? (process.env.EXPO_PUBLIC_API_URL ? undefined : 'http://localhost:8000')} app={`delivery/${config.expo.version}`}><UpdateGate><Gate /></UpdateGate></SessionProvider>
        </SafeAreaProvider>
    );
}
