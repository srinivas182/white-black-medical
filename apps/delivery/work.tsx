import { ApiError, type Message } from '@bwm/api';
import type { CrewHome, CrewPlace, Duty } from '@bwm/domain/delivery';
import { Button, Choice, Door, SignOutGuard, T, useSession } from '@bwm/mobile';
import { Building2, Truck } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from 'react';
import { View } from 'react-native';
import { forget, read, write } from './pocket';
import { useSteps } from './steps';

interface Work { place: CrewPlace; home: CrewHome; /** The phone shows what it had before the line went. */ offline: boolean; does: (d: Duty) => boolean; look: () => Promise<void>; leave: () => void }
const WorkContext = createContext<Work | null>(null);
export const useWork = (): Work => { const w = useContext(WorkContext); if (!w) throw new Error('No branch is open.'); return w; };
export const noLine = (e: unknown): boolean => e instanceof ApiError && e.status === 0;

/** Loads a page and keeps it on the phone. Without internet the kept one is shown. */
export function useKept<R>(name: string, load: () => Promise<R>) {
    const { signOut } = useSession();
    const { place, leave } = useWork();
    const file = `${place.id}-${name}`;
    const [data, setNow] = useState<R | null>(() => read<R>(file));
    const [offline, setOffline] = useState(false);
    const [message, setMessage] = useState<Message | null>(null);
    const [busy, setBusy] = useState(true);
    const setData = useCallback((next: R) => { setNow(next); write(file, next); }, [file]);
    const again = async () => {
        setBusy(true);
        try { setData(await load()); setOffline(false); setMessage(null); } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else if (e.status === 404) leave(); else if (noLine(e)) { setOffline(true); setMessage(data ? { kind: 'stopped', title: 'No internet now', text: 'You see what this phone knew last. Go on working, we send it later.' } : e.shown); } else setMessage(e.shown);
        } finally { setBusy(false); }
    };
    useEffect(() => { void again(); }, [file]); // eslint-disable-line react-hooks/exhaustive-deps
    return { data, setData, offline, message, busy, again };
}

const clear = (crew: string) => { for (const name of ['route', 'jobs', 'picks']) forget(`${crew}-${name}`); forget('place'); };

/** Choose where you work. After a start without internet the last place opens again. */
export function WorkGate({ children }: { children: ReactNode }) {
    const { api, signOut } = useSession();
    const router = useRouter();
    const { waiting } = useSteps();
    const [places, setPlaces] = useState<{ places: CrewPlace[]; ended: string[] } | null>(null);
    const [place, setPlace] = useState<CrewPlace | null>(null);
    const [home, setHome] = useState<CrewHome | null>(null);
    const [offline, setOffline] = useState(false);
    const [message, setMessage] = useState<Message | null>(null);
    const [busy, setBusy] = useState(true);

    const enter = async (p: CrewPlace) => {
        setMessage(null);
        try { const h = await api.crewHome(p.id); setPlace(p); setHome(h); setOffline(false); write('place', { place: p, home: h }); } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) { await signOut(); return; }
            const kept = noLine(e) ? read<{ place: CrewPlace; home: CrewHome }>('place') : null;
            if (kept?.place.id === p.id) { setPlace(kept.place); setHome(kept.home); setOffline(true); } else { setPlace(null); setHome(null); setMessage(e.status === 404 ? { kind: 'stopped', title: 'Closed for you now', text: 'Ask the office if this is wrong.' } : e.shown); }
        }
    };
    const find = async () => {
        setBusy(true); setMessage(null);
        try {
            const found = await api.crewPlaces();
            // Stopped, or another person: what the phone kept of the old work goes away.
            const old = read<{ place: CrewPlace }>('place')?.place.id;
            if (old && !found.places.some((p) => p.id === old)) clear(old);
            setPlaces(found);
            if (found.places.length === 1) await enter(found.places[0]!);
        } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            const kept = read<{ place: CrewPlace; home: CrewHome }>('place');
            if (e.signedOut) await signOut(); else if (noLine(e) && kept) { setPlace(kept.place); setHome(kept.home); setOffline(true); } else setMessage(e.shown);
        } finally { setBusy(false); }
    };
    useEffect(() => { void find(); }, []); // eslint-disable-line react-hooks/exhaustive-deps

    const leave = () => { forget('place'); setPlace(null); setHome(null); void find(); };
    /** Steps that wait would stay on this phone for ever. */
    const mayGo = () => {
        if (waiting.length > 0) { router.navigate('/me'); return false; }
        if (place) clear(place.id);
        return true;
    };

    if (place && home) return <SignOutGuard value={mayGo}><WorkContext value={{ place, home, offline, does: (d) => place.duties.includes(d), look: () => enter(place), leave }}>{children}</WorkContext></SignOutGuard>;
    const none = places !== null && places.places.length === 0;
    return (
        <Door icon={Truck} title={none ? 'No work here yet' : 'Where do you work today?'} text={none ? 'Ask the office of the vendor to invite this phone number. Centres use the care app.' : 'Choose the branch.'} message={message}>
            {places?.ended.map((name) => <View key={name} style={{ backgroundColor: '#fff1cf', borderRadius: 24, padding: 15 }}><T look="head">Your invitation to {name} has ended</T><T>It worked for 7 days. Ask them to invite you again.</T></View>)}
            {places?.places.map((p) => <Choice key={p.id} title={p.vendor} note={p.branch} icon={Building2} area="centres" onPress={() => void enter(p)} />)}
            <Button quiet={!none && !message} label="Look again" onPress={() => void find()} busy={busy} />
            <Button quiet label="Sign out" onPress={() => { if (mayGo()) void signOut(); }} />
        </Door>
    );
}
