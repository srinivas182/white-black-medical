/** Chosen by a person, never by the computer. */
export const urgencies = { now: 'Help now', soon: 'Soon', normal: 'In order' } as const;
export type Urgency = keyof typeof urgencies;
export const urgencyNotes: Record<Urgency, string> = { now: 'Goes before everybody', soon: 'Goes before the normal queue', normal: 'By booked time or arrival' };

/** Sentences on the page of the patient who cannot check in on the phone now. */
export const checkInWords = {
    early: 'You can check in here from 90 minutes before your visit.',
    late: 'You are a little late. Please go to the desk.',
    desk: 'When you are there, go to the desk with your ID. They look at it once.',
} as const;
