import type { PickRow } from '@bwm/domain/delivery';
import { Choice, Panel, Screen, T, useSession } from '@bwm/mobile';
import { ListChecks, Package, Snowflake } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useKept, useWork } from '../work';
import { by } from '../words';

export default function Picks() {
    const { place } = useWork();
    const { api } = useSession();
    const router = useRouter();
    const { data, message, busy, again } = useKept<{ orders: PickRow[] }>('picks', () => api.picks(place.id));
    const list = data?.orders ?? [];
    return (
        <Screen under={place.branch} title="Pick" message={message} busy={busy} again={again}>
            {data && <Panel><T look="title">{list.length === 0 ? 'Everything is packed' : `${list.length} ${list.length === 1 ? 'order' : 'orders'} to pack`}</T><T style={{ fontSize: 18 }}>{list.length === 0 ? 'New orders come here by themselves.' : 'What has to be there first stands first.'}</T></Panel>}
            {list.map((o) => <Choice key={o.id} title={`${o.number}, ${o.centre}`} note={[`${o.lines} ${o.lines === 1 ? 'product' : 'products'}`, by(o.until), ...(o.begun ? ['begun'] : []), ...(o.problem ? [o.problem] : [])].join('. ')} icon={o.cold ? Snowflake : o.begun ? ListChecks : Package} area={o.problem ? 'support' : o.begun ? 'centres' : 'store'} onPress={() => router.push({ pathname: '/pick', params: { id: o.id } })} />)}
        </Screen>
    );
}
