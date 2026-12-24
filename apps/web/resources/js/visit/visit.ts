/** The first visit, from booking to payment. Plain rules, no screen code. */

export type Stage = 'booked' | 'arrived' | 'ready' | 'with-doctor' | 'to-pay' | 'done';
/** Money always goes straight to the centre's own account. The platform never takes or divides it. */
export type Method = 'card' | 'transfer' | 'cash' | 'medical-aid';
export type VisitType = 'centre' | 'video';

export interface Vitals {
    upper: number;
    lower: number;
    pulse: number;
    temperature: number;
    oxygen: number;
}

export interface Visit {
    id: string;
    patientId: string;
    doctorId: string;
    time: string;
    type: VisitType;
    reason: string;
    stage: Stage;
    arrivedAt?: string;
    vitals?: Vitals;
    note?: string;
    plan?: string;
    paidBy?: Method;
}

/** Every action answers in plain words why it stopped, so the screen never has to guess. */
export type Result = { ok: true; visits: Visit[]; visit: Visit } | { ok: false; reason: string };

export const stages: { key: Stage; label: string }[] = [
    { key: 'booked', label: 'Booked' },
    { key: 'arrived', label: 'Arrived' },
    { key: 'ready', label: 'Checks done' },
    { key: 'with-doctor', label: 'With the doctor' },
    { key: 'to-pay', label: 'To pay' },
    { key: 'done', label: 'Finished' },
];

export const stageLabel = (stage: Stage): string => stages.find((s) => s.key === stage)?.label ?? stage;

const minutes = (time: string): number => {
    const [h = 0, m = 0] = time.split(':').map(Number);
    return h * 60 + m;
};

export const waited = (visit: Visit, now: string): number =>
    visit.arrivedAt ? Math.max(0, minutes(now) - minutes(visit.arrivedAt)) : 0;

/** People in the building who are waiting for the next step, longest wait first. */
export const waiting = (visits: Visit[], stage: Stage): Visit[] =>
    visits
        .filter((v) => v.stage === stage)
        .sort((a, b) => (a.arrivedAt ?? a.time).localeCompare(b.arrivedAt ?? b.time) || a.time.localeCompare(b.time));

function move(visits: Visit[], id: string, from: Stage, change: Partial<Visit>, wrongStep: string): Result {
    const current = visits.find((v) => v.id === id);
    if (!current) return { ok: false, reason: 'This visit no longer exists. Open My day and choose it again.' };
    if (current.stage !== from) return { ok: false, reason: wrongStep };
    const visit = { ...current, ...change };
    return { ok: true, visit, visits: visits.map((v) => (v.id === id ? visit : v)) };
}

export function book(visits: Visit[], visit: Omit<Visit, 'stage'>): Result {
    if (visit.reason.trim() === '') return { ok: false, reason: 'Write in a few words why you want to see the doctor.' };
    const taken = visits.some((v) => v.doctorId === visit.doctorId && v.time === visit.time && v.stage !== 'done');
    if (taken) return { ok: false, reason: `${visit.time} was just taken. Choose another time.` };
    const added: Visit = { ...visit, reason: visit.reason.trim(), stage: 'booked' };
    return { ok: true, visit: added, visits: [...visits, added] };
}

export const checkIn = (visits: Visit[], id: string, now: string): Result =>
    move(visits, id, 'booked', { stage: 'arrived', arrivedAt: now }, 'This person is already checked in.');

/**
 * Catches typing mistakes only (for example 1200 instead of 120).
 * It says nothing about health. The doctor adviser sets medical limits later.
 */
const possible: Record<keyof Vitals, { label: string; min: number; max: number }> = {
    upper: { label: 'Blood pressure, upper number', min: 50, max: 280 },
    lower: { label: 'Blood pressure, lower number', min: 20, max: 180 },
    pulse: { label: 'Pulse', min: 20, max: 260 },
    temperature: { label: 'Temperature', min: 30, max: 45 },
    oxygen: { label: 'Oxygen', min: 40, max: 100 },
};

export function checkVitals(v: Vitals): string | null {
    for (const key of Object.keys(possible) as (keyof Vitals)[]) {
        const { label, min, max } = possible[key];
        if (!Number.isFinite(v[key])) return `${label} is empty. Type the number.`;
        if (v[key] < min || v[key] > max) return `${label} says ${v[key]}. Check the number and type it again.`;
    }
    return v.lower >= v.upper ? 'The upper blood pressure number must be higher than the lower one.' : null;
}

export function saveVitals(visits: Visit[], id: string, vitals: Vitals): Result {
    const problem = checkVitals(vitals);
    if (problem) return { ok: false, reason: problem };
    return move(visits, id, 'arrived', { stage: 'ready', vitals }, 'The checks for this visit are already saved.');
}

export function startVisit(visits: Visit[], id: string): Result {
    const visit = visits.find((v) => v.id === id);
    const busy = visits.some((v) => v.doctorId === visit?.doctorId && v.stage === 'with-doctor');
    if (busy) return { ok: false, reason: 'Finish the open visit first.' };
    return move(visits, id, 'ready', { stage: 'with-doctor' }, 'The nurse checks are not done yet.');
}

export function finishVisit(visits: Visit[], id: string, note: string, plan: string): Result {
    if (note.trim() === '') return { ok: false, reason: 'Write what you found before you finish the visit.' };
    return move(visits, id, 'with-doctor', { stage: 'to-pay', note: note.trim(), plan: plan.trim() }, 'This visit is not open.');
}

export const pay = (visits: Visit[], id: string, paidBy: Method): Result =>
    move(visits, id, 'to-pay', { stage: 'done', paidBy }, 'There is nothing to pay for this visit.');
