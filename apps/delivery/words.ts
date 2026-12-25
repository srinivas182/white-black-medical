import { dayText } from '@bwm/mobile';
export { dayText as day, shortDay } from '@bwm/mobile';
/** Cents to text: 152050 becomes R1 520,50. */
export const money = (cents: number): string => `R${String(Math.floor(cents / 100)).replace(/\B(?=(\d{3})+$)/g, ' ')}${cents % 100 ? `,${String(cents % 100).padStart(2, '0')}` : ''}`;
export const by = (day: string | null): string => (day ? `There by ${dayText(day)}` : 'No day given');
export const boxes = (n: number): string => `${n} ${n === 1 ? 'box' : 'boxes'}`;
