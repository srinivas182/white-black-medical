import type { Errand } from '@bwm/domain/delivery';
import { useSteps } from './steps';
import { useKept } from './work';

export const errandTitle = (e: Pick<Errand, 'kind'>): string => ({ return: 'Fetch goods', loan_out: 'Bring a loan machine', loan_back: 'Fetch a loan machine' })[e.kind];

/** Without what this phone has finished, but the server does not know yet. */
export function useErrands(load: () => Promise<{ errands: Errand[] }>) {
    const kept = useKept<{ errands: Errand[] }>('errands', load);
    const { waiting } = useSteps();
    const sent = new Set(waiting.map((s) => s.path.split('/')[1]));
    return { ...kept, list: (kept.data?.errands ?? []).filter((e) => !sent.has(e.id)) };
}
