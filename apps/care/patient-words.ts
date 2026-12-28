import { money as inWords } from '@bwm/domain/place';
export { dayText as day, idKinds, sexes } from '@bwm/mobile';

/** Cents to text: 152050 becomes R1 520,50. */
export const money = (cents: number | null): string => (cents === null ? 'Not set' : inWords(cents));

/** Below zero is too little. */
export const differs = (cents: number): string => (cents === 0 ? 'Right' : `${money(Math.abs(cents))} too ${cents < 0 ? 'little' : 'much'}`);
