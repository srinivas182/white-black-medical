export const visitStates = { booked: 'Booked', arrived: 'Arrived', inside: 'With the doctor', done: 'Done', missed: 'Did not come', cancelled: 'Cancelled' } as const;
export type VisitState = keyof typeof visitStates;

/** The words on the button that brings a visit to this state. */
export const visitSteps = { booked: 'Not here yet', arrived: 'Has arrived', inside: 'Goes in now', done: 'Visit is done', missed: 'Did not come' } as const;

/** 2027-01-05 plus days, without a shift of the time zone. */
export function addDays(iso: string, days: number): string {
    const d = new Date(`${iso}T12:00:00Z`);
    d.setUTCDate(d.getUTCDate() + days);
    return d.toISOString().slice(0, 10);
}

/** Lines from the passport, to start with. The patient reads them and decides. */
export interface OwnWords { medicines: string; allergies: string }

/** What a patient can tell before a visit. */
export interface Health { medicines: string; allergies: string; more: string }
export const healthQuestions: Record<keyof Health, { title: string; ask: string; hint: string }> = {
    allergies: { title: 'Allergies', ask: 'Is there anything you must not get?', hint: 'For example: penicillin, nuts, plasters' },
    medicines: { title: 'Medicines', ask: 'Which medicines do you take now?', hint: 'Also from the pharmacy or a healer' },
    more: { title: 'More', ask: 'What else should the doctor know?', hint: 'For example: since when, or if something is new' },
};
