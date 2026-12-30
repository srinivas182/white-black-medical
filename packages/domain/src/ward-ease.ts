import type { ShiftPerson } from './ward-nurse';
import { minutesWords } from './ward-nurse';

/** Whom to go to next, on the walk from this bed. Left: how many wait besides this one. */
export interface NextOne { id: string; name: string; place: string | null; left: number }
export interface NextToMeasure extends NextOne { at: string; minutes: number }
export interface NextToGive extends NextOne { medicines: number; late: boolean }

export const leftWords = (left: number): string => (left === 0 ? 'Then nobody waits.' : left === 1 ? 'One more waits after that.' : `${left} more wait after that.`);
export const measureWords = (n: NextToMeasure): string => `${n.minutes < 0 ? `Since ${n.at.slice(11)}, ${minutesWords(n.minutes)} ago` : `At ${n.at.slice(11)}`}.`;
export const giveWords = (n: NextToGive): string => `${n.medicines === 1 ? '1 medicine' : `${n.medicines} medicines`} to give now${n.late ? ', and it is late' : ''}.`;

/** Offered to me, and not taken yet. */
export const offeredTo = (people: ShiftPerson[], me: string): ShiftPerson[] => people.filter((p) => p.offered?.id === me);
/** Mine, and not offered to somebody yet. */
export const toHandOver = (people: ShiftPerson[], me: string): ShiftPerson[] => people.filter((p) => p.nurse?.id === me && p.offered === null);

/** Said so often that nobody should have to type it. Own words are always possible. */
export const whyLater = ['Sleeps', 'Is at the X-ray', 'Is in the theatre', 'Does not want it now'];
