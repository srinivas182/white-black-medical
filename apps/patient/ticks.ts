import type { HomePage, Tick } from '@bwm/domain/home-care';
import type { ExerciseTick, MyTreatment } from '@bwm/domain/specialists';
import { useWaiting, type Pocket } from './waiting';

type HomeTap = Omit<Tick, 'key' | 'at'> & { list: string };
const homePocket: Pocket<HomePage, HomeTap> = {
    name: 'home',
    load: async (api) => (await api.homeCare()).home,
    send: (api, { list, task, day, time, state, note, key, at }) => api.tickHome(list, { task, day, time, state, note, key, at }),
    // Only what somebody helps with.
    keep: (page) => (page.helping.length ? { ...page, given: [], people: [] } : null),
};

/** The lists at home. */
export function useHome() {
    const { tap, run, ...rest } = useWaiting(homePocket);
    return { ...rest, run: (work: () => Promise<{ home: HomePage }>) => run(async () => (await work()).home), tick: (list: string, said: Omit<Tick, 'key' | 'at'>) => tap({ ...said, list }) };
}

type ExerciseTap = Omit<ExerciseTick, 'key' | 'at'> & { link: string; plan: string };
const therapyPocket: Pocket<MyTreatment, ExerciseTap> = {
    name: 'therapy',
    load: async (api) => (await api.myTreatment()).mine,
    send: (api, { link, plan, exercise, day, state, pain, note, key, at }) => api.tickExercise(link, plan, { exercise, day, state, pain, note, key, at }),
    // Prices, glasses, tests and results do not stay on the phone.
    keep: (page) => (page.therapy.length ? { ...page, plans: [], glasses: [], tests: [], results: [] } : null),
};

/** Plans, glasses and exercises. */
export function useTreatment() {
    const { tap, run, ...rest } = useWaiting(therapyPocket);
    return { ...rest, run: (work: () => Promise<{ mine: MyTreatment }>) => run(async () => (await work()).mine), tick: (link: string, plan: string, said: Omit<ExerciseTick, 'key' | 'at'>) => tap({ ...said, link, plan }) };
}
