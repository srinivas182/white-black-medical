import { Frame, SessionProvider, SignIn, UpdateGate, useDesignFonts, useSession, type MenuItem } from '@bwm/mobile';
import { Slot } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { CalendarDays, HeartPulse, ListOrdered, ReceiptText, Sun, Wallet } from '@bwm/mobile/icons';
import config from '../app.json';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { forgetNotices, useNoticeTaps } from '@bwm/mobile/account';
import { useEffect } from 'react';
import { forgetList } from '../round-box';
import { forgetTrips } from '../trip-box';
import { forgetWalks } from '../walk-box';
import { useWork, WorkGate } from '../work';

/** One app for all 40 roles. Each sprint adds the menus of its roles here; the server checks every request. */
const menu = (can: { patients: boolean; bills: boolean; diary: boolean; queue?: boolean }): MenuItem[] => [
    { path: '/', also: [...(can.queue ? ['/prices'] : []), '/income', '/shelf', '/pull', '/machines', '/samples', '/take', '/trip', '/programmes', '/store', '/product', '/basket', '/buy', '/orders', '/order', '/safety', '/report', '/notice', '/online', '/room', '/scripts', '/account', '/round', '/walks', '/rule', '/ward', '/ward-stay', '/ward-shift', '/patient-day', '/medicines', '/stay-medicines', '/scan', '/medicine-round', '/give', '/cupboards', '/cupboard', '/ward-chart', ...(can.patients ? [] : ['/story', '/passport'])], label: 'My day', icon: Sun, area: 'centres' },
    ...(can.queue ? [{ path: '/queue', also: ['/walk-in'], label: 'Queue', icon: ListOrdered, area: 'support' } as const] : []),
    ...(can.diary ? [{ path: '/diary', also: ['/visit', '/book', '/steps', '/on-the-way'], label: 'Diary', icon: CalendarDays, area: 'control' } as const] : []),
    ...(can.patients ? [{ path: '/patients', also: ['/patient', '/register', '/care', '/passport', '/story', '/script', '/talks', '/talk', '/ask'], label: 'Patients', icon: HeartPulse, area: 'store' } as const] : []),
    ...(can.bills ? [{ path: '/bills', also: ['/bill', '/new-bill', '/cash', '/drawer'], label: 'Bills', icon: ReceiptText, area: 'day' } as const] : []),
    // Five menus fit under a thumb. With the queue, prices open from My day.
    ...(can.queue ? [] : [{ path: '/prices', label: 'Prices', icon: Wallet, area: 'money' } as const]),
];

function Inside() {
    const mine = menu(useWork().home.can);
    // Only what this role may open. The server checks each request anyway.
    useNoticeTaps((path) => mine.some((m) => m.path === path || m.also?.includes(path)));
    return <Frame menu={mine}><Slot /></Frame>;
}

function Gate() {
    const { state } = useSession();
    useEffect(() => { if (state === 'out') { void forgetNotices(); void forgetList(); void forgetTrips(); void forgetWalks(); } }, [state]);
    if (state === 'opening') return null;
    return state === 'out' ? <SignIn welcome="For care teams" /> : <WorkGate><Inside /></WorkGate>;
}

export default function Layout() {
    if (!useDesignFonts()) return null;
    return (
        <SafeAreaProvider>
            <StatusBar style="dark" />
            <SessionProvider address={process.env.EXPO_PUBLIC_API_URL ?? 'http://localhost:8000'} lookAddress={process.env.EXPO_PUBLIC_LOOK_URL ?? (process.env.EXPO_PUBLIC_API_URL ? undefined : 'http://localhost:8000')} app={`care/${config.expo.version}`}><UpdateGate><Gate /></UpdateGate></SessionProvider>
        </SafeAreaProvider>
    );
}
