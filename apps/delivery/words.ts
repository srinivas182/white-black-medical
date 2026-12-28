import { dayText } from '@bwm/mobile';
export { dayText as day, shortDay } from '@bwm/mobile';
export { money } from '@bwm/domain/place';
export const by = (day: string | null): string => (day ? `There by ${dayText(day)}` : 'No day given');
export const boxes = (n: number): string => `${n} ${n === 1 ? 'box' : 'boxes'}`;
