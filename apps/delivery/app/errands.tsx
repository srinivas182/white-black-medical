import type { Errand } from '@bwm/domain/delivery';
import { Choice, Panel, Screen, T, useSession } from '@bwm/mobile';
import { Truck, Undo2 } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { errandTitle, useErrands } from '../errand-words';
import { shortDay } from '../words';
import { useWork } from '../work';

/** Goods that go back, and loan machines on their way in both directions. */
export default function Errands() {
    const { place } = useWork();
    const { api } = useSession();
    const router = useRouter();
    const { list, data, message, busy, again } = useErrands(() => api.errands(place.id));
    return (
        <Screen under={place.branch} title="Fetch and bring" message={message} busy={busy} again={again}>
            {data && <Panel><T look="title">{list.length === 0 ? 'Nothing to fetch' : `${list.length} ${list.length === 1 ? 'way' : 'ways'} to go`}</T><T style={{ fontSize: 18 }}>{list.length === 0 ? 'The office plans the next one.' : 'Look at it together with the centre, take a photo, then ask for the code.'}</T></Panel>}
            {list.map((e: Errand) => <Choice key={e.id} title={`${errandTitle(e)}: ${e.title}`} note={`${shortDay(e.day)}, ${e.centre}`} icon={e.kind === 'loan_out' ? Truck : Undo2} area={e.kind === 'loan_out' ? 'centres' : 'store'} onPress={() => router.push({ pathname: '/errand', params: { id: e.id } })} />)}
        </Screen>
    );
}
