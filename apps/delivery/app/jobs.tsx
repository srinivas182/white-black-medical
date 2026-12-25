import type { MachineJob, WorkJob } from '@bwm/domain/delivery';
import { kindTitle } from '@bwm/domain/machines';
import { Choice, Panel, Screen, T, useSession } from '@bwm/mobile';
import { TriangleAlert, Wrench } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useSteps } from '../steps';
import { shortDay } from '../words';
import { useKept, useWork } from '../work';

export default function Jobs() {
    const { place } = useWork();
    const { api } = useSession();
    const router = useRouter();
    const { waiting } = useSteps();
    const { data, message, busy, again } = useKept<{ jobs: MachineJob[]; work?: WorkJob[] }>('jobs', () => api.machineJobs(place.id));
    const sent = new Set(waiting.map((s) => s.path.split('/')[1]));
    const list = [...(data?.work ?? []), ...(data?.jobs ?? [])].filter((j) => !sent.has(j.id)).sort((a, b) => (a.day ?? '9').localeCompare(b.day ?? '9'));
    const kind = (j: MachineJob | WorkJob) => ('kind' in j ? (j.away ? 'Bring home' : kindTitle(j.kind)) : 'Set up');
    return (
        <Screen under={place.branch} title="Machines" message={message} busy={busy} again={again}>
            {data && <Panel><T look="title">{list.length === 0 ? 'No machine waits' : `${list.length} to look after`}</T><T style={{ fontSize: 18 }}>{list.length === 0 ? 'The office plans the next one.' : 'No machine works for patients before you say that it is safe.'}</T></Panel>}
            {list.map((j) => <Choice key={j.id} title={`${kind(j)}: ${j.product}`} note={`${j.day ? `${shortDay(j.day)}, ` : ''}${j.centre}${j.unsafe ? '. Was not safe last time' : ''}`} icon={j.unsafe ? TriangleAlert : Wrench} area={j.unsafe ? 'support' : 'money'} onPress={() => router.push({ pathname: '/job', params: { id: j.id } })} />)}
        </Screen>
    );
}
