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
