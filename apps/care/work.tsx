import { ApiError, type CentreHome, type Message, type Place } from '@bwm/api';
import { Button, Choice, Door, Field, T, useLoad, useSession } from '@bwm/mobile';
import { MyAccount } from '@bwm/mobile/account';
import { Building2, DoorOpen, ListChecks, MapPinned, ShieldCheck, Siren } from '@bwm/mobile/icons';
import { createContext, useContext, useEffect, useState, type ReactNode } from 'react';
import { Linking, View } from 'react-native';
import config from './app.json';
import { RoundList, useRound } from './round';
import { readBox } from './round-box';
import { TripScreen, useTrips } from './trip';
import { readTrips } from './trip-box';
import { readWalks } from './walk-box';
import { useWalks, WalkList } from './walks';

interface Work { place: Place; home: CentreHome; leave: () => void; /** The shift is over: ask for the second step again. */ askAgain: () => void }
const WorkContext = createContext<Work | null>(null);
export const useWork = (): Work => { const w = useContext(WorkContext); if (!w) throw new Error('No centre is open.'); return w; };

/** What to do when a call says no: ask the second step again, or leave a centre that is closed for this person. */
export function useRefused() {
    const { leave, askAgain } = useWork();
    return (e: ApiError): boolean => { if (e.needsSecondStep) askAgain(); else if (e.status === 404) leave(); else return false; return true; };
}

/** Second step on the phone. The authenticator is often on the same phone, so one tap opens it. */
function SecondStep({ onDone }: { onDone: () => void }) {
    const { api, signOut } = useSession();
    const { data, message: loading } = useLoad((a) => a.secondStep());
    const [code, setCode] = useState('');
    const [password, setPassword] = useState('');
    const [codes, setCodes] = useState<string[] | null>(null);
    const [message, setMessage] = useState<Message | null>(null);
    const [busy, setBusy] = useState(false);
    const setup = data?.setup;

    const go = async () => {
        setBusy(true); setMessage(null);
        try {
            if (setup) setCodes((await api.setUpSecondStep(code, data?.needsPassword ? password : undefined)).recoveryCodes);
            else { await api.checkSecondStep(code); onDone(); }
        } catch (e) { if (!(e instanceof ApiError)) throw e; setMessage(e.shown); } finally { setCode(''); setBusy(false); }
    };

    if (codes) {
        return (
            <Door icon={ShieldCheck} title="Keep these codes safe" text="Lost your phone? Each code lets you in once. Write them on paper now. We do not show them again." message={null}>
                <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 9 }}>{codes.map((c) => <View key={c} style={{ flexGrow: 1, flexBasis: '45%', backgroundColor: '#e8ecff', borderRadius: 16, padding: 13 }}><T look="head" selectable style={{ textAlign: 'center' }}>{c}</T></View>)}</View>
                <Button label="I have written them down" onPress={onDone} />
            </Door>
        );
    }
    return (
        <Door icon={ShieldCheck} title={setup ? 'Protect your patients' : 'Second step'} text={setup ? 'Staff sign in with two steps. You need an authenticator app, such as Google or Microsoft Authenticator.' : 'Open your authenticator app and type the 6 numbers. A recovery code works too.'} message={message ?? loading}>
            {setup && <><Button quiet label="Open my authenticator app" onPress={() => { Linking.openURL(setup.address).catch(() => setMessage({ kind: 'stopped', title: 'No authenticator app found', text: 'Install one first, or type the key below into it.' })); }} /><View style={{ gap: 3 }}><T look="strong">Or type this key:</T><T selectable testID="secret">{setup.secret.match(/.{1,4}/g)?.join(' ')}</T></View></>}
            <Field big label="Code from the app" value={code} onChangeText={setCode} autoCapitalize="none" autoCorrect={false} autoComplete="one-time-code" keyboardType={setup ? 'number-pad' : 'default'} />
            {setup && data?.needsPassword && <Field big label="Your password" value={password} onChangeText={setPassword} secureTextEntry autoCapitalize="none" autoCorrect={false} autoComplete="current-password" />}
            <Button label={setup ? 'Turn on the second step' : 'Continue'} onPress={go} busy={busy} />
            <Button quiet label="Sign out" onPress={() => void signOut()} />
        </Door>
    );
}

/** The app was opened where there is no internet. The list that this phone has kept is enough to go on. */
function WithoutInternet({ onBack }: { onBack: () => void }) {
    const round = useRound(null);
    return <Door icon={MapPinned} title="Home visits" text="From this phone. The rest of the app needs internet." message={round.told}><RoundList round={round} /><Button quiet label="Back" onPress={onBack} /></Door>;
}

/** The same for a crew. Nobody waits for internet in an emergency. */
function TripWithoutInternet({ onBack }: { onBack: () => void }) {
    const trips = useTrips(null);
    return <Door icon={Siren} title="Emergency trip" text="From this phone. The rest of the app needs internet." message={trips.told}><TripScreen trips={trips} /><Button quiet label="Back" onPress={onBack} /></Door>;
}

/** Cellars and store rooms are where a walk goes, and where the line ends. */
function WalksWithoutInternet({ onBack }: { onBack: () => void }) {
    const walks = useWalks(null);
    return <Door icon={ListChecks} title="Walks" text="From this phone. The rest of the app needs internet." message={walks.told}><WalkList walks={walks} /><Button quiet label="Back" onPress={onBack} /></Door>;
}

/** Choose a centre, pass the second step, and work. */
export function WorkGate({ children }: { children: ReactNode }) {
    const { api, signOut } = useSession();
    const { data, message: loading, again, busy } = useLoad((a) => a.places());
    const [place, setPlace] = useState<Place | null>(null);
    const [home, setHome] = useState<CentreHome | null>(null);
    const [asking, setAsking] = useState(false);
    const [message, setMessage] = useState<Message | null>(null);

    const enter = async (p: Place) => {
        setPlace(p); setMessage(null);
        try { setHome(await api.arrive(p.id)); setAsking(false); } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.needsSecondStep) setAsking(true); else { setPlace(null); setMessage(e.shown); }
        }
    };
    const [alone, setAlone] = useState<'round' | 'trip' | 'walks' | null>(null);
    const [kept, setKept] = useState(false);
    const [crew, setCrew] = useState(false);
    const [walk, setWalk] = useState(false);
    // Only when the server cannot be reached: a server that says no is no reason to open an old list.
    useEffect(() => { if (loading?.title === 'No connection' || message?.title === 'No connection') { void readBox().then((b) => setKept(b.pack !== null || b.waiting.length > 0)); void readTrips().then((b) => setCrew(b.me !== null)); void readWalks().then((b) => setWalk(!!b.pack?.lists.length || b.waiting.length > 0)); } else { setKept(false); setCrew(false); setWalk(false); } }, [loading, message]);
    const leave = () => { setPlace(null); setHome(null); setAsking(false); void again(); };

    if (alone === 'round') return <WithoutInternet onBack={() => { setAlone(null); void again(); }} />;
    if (alone === 'trip') return <TripWithoutInternet onBack={() => { setAlone(null); void again(); }} />;
    if (alone === 'walks') return <WalksWithoutInternet onBack={() => { setAlone(null); void again(); }} />;
    if (asking && place) return <SecondStep onDone={() => void enter(place)} />;
    if (place && home) return <WorkContext value={{ place, home, leave, askAgain: () => { setHome(null); setAsking(true); } }}>{children}</WorkContext>;

    const none = data && data.places.length === 0;
    return (
        <Door icon={DoorOpen} title={none ? 'No workplace yet' : 'Where do you work today?'} text={none ? 'Ask the owner or practice manager to invite this phone number. Patients use the patient app.' : 'Choose the centre. Your role decides what you see.'} message={message ?? loading}>
            {data?.ended.map((name) => <View key={name} style={{ backgroundColor: '#fff1cf', borderRadius: 24, padding: 15 }}><T look="head">Your invitation to {name} has ended</T><T>It worked for 7 days. Ask them to invite you again.</T></View>)}
            {data?.places.map((p) => <Choice key={p.id} title={p.name} note={p.package} icon={Building2} area="centres" onPress={() => void enter(p)} />)}
            {kept && <Button icon={MapPinned} label="My home visits, without internet" onPress={() => setAlone('round')} />}
            {crew && <Button icon={Siren} area="store" label="Emergency trip, without internet" onPress={() => setAlone('trip')} />}
            {walk && <Button icon={ListChecks} label="Walks, without internet" onPress={() => setAlone('walks')} />}
            {(none || loading) && <Button quiet={kept || crew || walk} label="Look again" onPress={() => void again()} busy={busy} />}
            {none && <MyAccount app="care" version={config.expo.version} say={setMessage} />}
            <Button quiet label="Sign out" onPress={() => void signOut()} />
        </Door>
    );
}
