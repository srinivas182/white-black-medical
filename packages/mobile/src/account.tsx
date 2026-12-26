import { ApiError, type AppName, type Message, type MyAccountPage } from '@bwm/api';
import { ink } from '@bwm/design';
import Constants from 'expo-constants';
import * as Notifications from 'expo-notifications';
import { useRouter } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { Linking, Platform, Pressable, View } from 'react-native';
import { DateBoxes, iso, type Dmy } from './date';
import { Bell, BellOff, CalendarClock, LogOut, ShieldCheck, Smartphone, Square, SquareCheckBig, Trash2 } from './icons';
import { Button, Card, Panel, T, Tiles, useArea } from './parts';
import { useLoad, useSession } from './session';

const onPhone = Platform.OS === 'ios' || Platform.OS === 'android';
const stop = (title: string, text: string): Message => ({ kind: 'stopped', title, text });

/** The address of this phone for notifications, or what is in the way. Asks the person only after a tap. */
async function address(): Promise<string | Message> {
    // The browser preview has no notifications. A made-up address keeps the screens testable, and only the test service takes it.
    if (!onPhone) return 'ExponentPushToken[browser-preview-01]';
    if (Platform.OS === 'android') {
        await Notifications.setNotificationChannelAsync('news', { name: 'Messages', importance: Notifications.AndroidImportance.DEFAULT });
        await Notifications.setNotificationChannelAsync('quiet', { name: 'At night, without a sound', importance: Notifications.AndroidImportance.LOW });
    }
    const { status, canAskAgain } = await Notifications.requestPermissionsAsync();
    if (status !== 'granted') return stop('Your phone says no', canAskAgain ? 'Tap again, and choose Allow.' : 'Open the settings of your phone and allow notifications for this app.');
    const projectId = (Constants.expoConfig?.extra as { eas?: { projectId?: string } } | undefined)?.eas?.projectId;
    if (!projectId) return stop('Not in this version', 'This copy of the app was built without notifications. Messages come by WhatsApp and SMS.');
    try { return (await Notifications.getExpoPushTokenAsync({ projectId })).data; } catch { return stop('Your phone gave no address', 'Check your internet and try again.'); }
}

/** Takes this phone off, also when there is no internet to tell the server. */
export async function forgetNotices(): Promise<void> {
    if (onPhone) await Notifications.unregisterForNotificationsAsync().catch(() => undefined);
}

/** A tap on a notification: the server says where it goes, because the notification itself says nothing. */
export function useNoticeTaps(may: (path: string) => boolean): void {
    const { api, state } = useSession();
    const router = useRouter();
    const seen = useRef('');
    const now = useRef(may);
    now.current = may;
    useEffect(() => {
        if (!onPhone || state !== 'in') return;
        Notifications.setNotificationHandler({ handleNotification: async () => ({ shouldShowBanner: true, shouldShowList: true, shouldPlaySound: false, shouldSetBadge: false }) });
        const go = (r: Notifications.NotificationResponse | null) => {
            const note: unknown = r?.notification.request.content.data?.note;
            if (typeof note !== 'string' || note === seen.current) return;
            seen.current = note;
            api.whereTo(note).then(({ open }) => router.navigate((now.current(open) ? open : '/') as '/')).catch(() => undefined);
        };
        go(Notifications.getLastNotificationResponse());
        const listen = Notifications.addNotificationResponseReceivedListener(go);
        return () => listen.remove();
    }, [api, router, state]);
}

function Switch({ label, note, on, fixed, onPress }: { label: string; note: string; on: boolean; fixed?: boolean; onPress: () => void }) {
    const c = useArea();
    return (
        <Pressable accessibilityRole="switch" aria-checked={on} accessibilityLabel={label} accessibilityHint={note} accessibilityState={{ checked: on, disabled: !!fixed }} disabled={fixed} onPress={onPress} style={({ pressed }) => ({ minHeight: 56, flexDirection: 'row', alignItems: 'center', gap: 12, opacity: pressed ? 0.6 : 1 })}>
            <View style={{ flex: 1 }}><T look="strong">{label}</T><T look="mute">{note}</T></View>
            <View style={{ width: 58, height: 34, borderRadius: 17, padding: 3, backgroundColor: on ? c.base : '#fff', borderWidth: 2, borderColor: on ? c.base : ink.mute, alignItems: on ? 'flex-end' : 'flex-start', opacity: fixed ? 0.55 : 1 }}><View style={{ width: 24, height: 24, borderRadius: 12, backgroundColor: on ? '#fff' : ink.mute }} /></View>
        </Pressable>
    );
}

/** Notifications on this phone, delete the account, and our open pages. The same in every app. */
export function MyAccount({ app, version, say }: { app: AppName; version: string; say: (message: Message | null) => void }) {
    const { api, signOut } = useSession();
    const { data, setData, message: loading, again } = useLoad((a) => a.account(app));
    const [busy, setBusy] = useState(false);
    const [leaving, setLeaving] = useState(false);
    const [born, setBorn] = useState<Dmy>({ d: '', m: '', y: '' });
    const [sure, setSure] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const step = async (work: () => Promise<MyAccountPage | Message | null>, done?: [string, string]) => {
        setBusy(true); say(null); setErrors({});
        try {
            const r = await work();
            if (r && 'kind' in r) say(r); else { if (r) setData(r); if (done) say({ kind: 'done', title: done[0], text: done[1] }); }
        } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else if (Object.keys(e.fields).length) setErrors(e.fields); else say(e.shown);
        } finally { setBusy(false); }
    };
    if (!data) return loading ? <Card title="Notifications"><T>{loading.text}</T><Button quiet label="Try again" onPress={() => void again()} /></Card> : null;
    const { notices: n, leave: l } = data;
    const turnOn = () => step(async () => { const a = await address(); return typeof a === 'string' ? api.keepPush({ app, address: a, off: n.off, quiet: n.quiet }) : a; }, ['Notifications are on', 'Your screen never shows a name or anything about health.']);
    const keep = (change: { off?: string[]; quiet?: boolean }) => step(() => api.keepPush({ app, off: n.off, quiet: n.quiet, ...change }));

    if (l.on) return (
        <Panel><T look="title">Your account is erased on {l.on}</T><T style={{ fontSize: 18 }}>Do you want to keep it?</T>
            <Button icon={ShieldCheck} label="Keep my account" busy={busy} onPress={() => void step(() => api.stay(app), ['You keep your account', 'Nothing was deleted.'])} />
            <Button quiet label="No, sign out" onPress={() => void signOut()} />
        </Panel>
    );
    return (
        <>
            {!n.ready ? <Card title="Notifications"><T>They come later. Until then you get messages by WhatsApp and SMS.</T></Card> : (
                <Card title="Notifications on this phone" note="They never show a name or anything about health. Other people see your screen.">
                    {!n.on ? <Button icon={Bell} label="Turn on notifications" busy={busy} onPress={() => void turnOn()} /> : (
                        <>
                            {n.groups.map((g) => <Switch key={g.key} label={g.title} note={g.about} fixed={g.always} on={g.always || !n.off.includes(g.key)} onPress={() => void keep({ off: n.off.includes(g.key) ? n.off.filter((x) => x !== g.key) : [...n.off, g.key] })} />)}
                            <Switch label="No sound at night" note="From 20:00 to 07:00. What is needed at once still rings" on={n.quiet} onPress={() => void keep({ quiet: !n.quiet })} />
                            <Button quiet icon={Bell} label="Send me a test" busy={busy} onPress={() => void step(async () => { await api.testPush(); return null; }, ['The test is on its way', 'It comes in a few seconds. Nothing there? Look at the settings of your phone.'])} />
                            <Button quiet icon={BellOff} label="Turn off notifications" busy={busy} onPress={() => void step(async () => { const r = await api.dropPush(app); await forgetNotices(); return r; }, ['Notifications are off', 'Messages come by WhatsApp and SMS again.'])} />
                        </>
                    )}
                </Card>
            )}
            <Card title="Delete my account" note={leaving ? undefined : 'Closed at once, erased a week later'}>
                {!leaving ? <Button quiet icon={Trash2} label="See what happens" onPress={() => { setLeaving(true); say(null); }} /> : (
                    <>
                        <Tiles tiles={[{ area: 'store', icon: LogOut, value: 'Now', label: 'It closes', note: 'Signed out everywhere' }, { area: 'day', icon: CalendarClock, value: `${l.days} days`, label: 'To come back', note: 'Then it is erased' }]} />
                        <T>{app === 'care' ? 'You lose the access to every centre at once. What you wrote for patients stays there, with your name.' : 'Everybody you added here is erased too, with the whole passport and its papers.'}</T>
                        <T>Files at medical centres stay. They have to keep them for years, by the rules for health workers.</T>
                        {l.why ? <T look="strong">{l.why}</T> : (
                            <>
                                {l.born && <DateBoxes label="Your birth date" value={born} onChange={(c) => setBorn((b) => ({ ...b, ...c }))} error={errors.born} />}
                                <Pressable accessibilityRole="checkbox" aria-checked={sure} accessibilityState={{ checked: sure }} accessibilityLabel="I read what happens" onPress={() => setSure(!sure)} style={{ minHeight: 48, flexDirection: 'row', gap: 12, alignItems: 'center' }}>{sure ? <SquareCheckBig size={26} color={ink.text} /> : <Square size={26} color={ink.text} />}<T look="strong">I read what happens</T></Pressable>
                                {!!errors.sure && <T look="strong" accessibilityRole="alert" style={{ color: '#a3122a' }}>{errors.sure}</T>}
                                <Button icon={Trash2} label="Delete my account" busy={busy} onPress={() => void step(async () => { await api.leave(iso(born) || null, sure); await forgetNotices(); await signOut(); return null; })} />
                            </>
                        )}
                        <Button quiet label="Back" onPress={() => { setLeaving(false); setErrors({}); }} />
                    </>
                )}
            </Card>
            <Card title="About this app" note={`Version ${version}`}>
                <T>It does not find an illness and does not replace a doctor.</T>
                <Button quiet icon={ShieldCheck} label="Privacy in simple words" onPress={() => void Linking.openURL(api.page('/privacy'))} />
                <Button quiet icon={Smartphone} label="Support" onPress={() => void Linking.openURL(api.page('/support'))} />
            </Card>
        </>
    );
}
