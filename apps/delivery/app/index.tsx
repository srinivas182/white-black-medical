import { Button, Card, Columns, Panel, Screen, T, Tiles, type Tile } from '@bwm/mobile';
import { Boxes, ListChecks, Truck, Undo2, WifiOff, Wrench } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useSteps } from '../steps';
import { useWork } from '../work';

export default function MyDay() {
    const { place, home, offline, look, does } = useWork();
    const { waiting, refused } = useSteps();
    const router = useRouter();
    const n = home.numbers;
    const machines = (n.jobs ?? 0) + (n.work ?? 0);
    const tiles: Tile[] = [
        ...(n.pick !== null ? [{ area: 'store', icon: ListChecks, value: String(n.pick), label: 'To pack' } as const] : []), ...(n.load !== null ? [{ area: 'day', icon: Boxes, value: String(n.load), label: 'Can go into the van' } as const] : []),
        ...(n.stops !== null ? [{ area: 'centres', icon: Truck, value: String(n.stops), label: 'Stops to go' } as const] : []), ...(n.jobs !== null ? [{ area: 'money', icon: Wrench, value: String(machines), label: 'Machines to look after' } as const] : []),
        ...(n.errands != null ? [{ area: 'support', icon: Undo2, value: String(n.errands), label: 'To fetch or bring' } as const] : []),
        ...(waiting.length > 0 ? [{ area: 'control', icon: WifiOff, value: String(waiting.length), label: 'Wait for internet' } as const] : []),
    ];
    const next = n.stops ? (['Open my route', '/route', `${n.stops} ${n.stops === 1 ? 'stop is' : 'stops are'} waiting for you.`] as const) : n.pick ? (['Start to pack', '/picks', `${n.pick} ${n.pick === 1 ? 'order waits' : 'orders wait'} for you.`] as const)
        : n.load ? (['Load the van', '/route', `${n.load} packed ${n.load === 1 ? 'order is' : 'orders are'} ready.`] as const) : machines ? (['Open my machines', '/jobs', `${machines} ${machines === 1 ? 'waits' : 'wait'} for you.`] as const) : n.errands ? (['See what to fetch', '/errands', `${n.errands} ${n.errands === 1 ? 'way' : 'ways'} to go.`] as const) : null;
    const counted = does('driver') ? 'Handed over' : does('technician') ? 'Machines set up' : 'Orders packed';
    return (
        <Screen under={`${place.vendor}, ${place.branch}`} title="My day" message={offline ? { kind: 'stopped', title: 'No internet now', text: 'You see what this phone knew last. Go on working, we send it later.' } : null} again={look}>
            <Panel>
                <T look="title">Hello {home.me}</T>
                <T style={{ fontSize: 18 }}>{next ? next[2] : home.new ? 'Nothing waits for you now.' : 'New orders go another way at the moment. Please finish what has begun.'}</T>
                {next && <Button label={next[0]} onPress={() => router.navigate(next[1])} />}
            </Panel>
            {refused.length > 0 && <Card title={refused.length === 1 ? 'One step was not taken' : `${refused.length} steps were not taken`} note="Look at it today, and call the office."><Button label="See why" onPress={() => router.navigate('/me')} /></Card>}
            <Tiles tiles={tiles} />
            <Card title={`${counted}, last 7 days`}><Columns labels={home.week.labels} values={home.week.values} name={counted.toLowerCase()} /></Card>
        </Screen>
    );
}
