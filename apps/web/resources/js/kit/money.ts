import { say } from '@bwm/domain/words';

export { money } from '@bwm/domain/place';

/** 2027-02-01 becomes 1 Feb 2027, without a shift of the time zone. */
export const day = (iso: string): string => new Date(`${iso}T12:00:00Z`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' }).split(' ').map(say).join(' ');

/** Days inside a longer text, in words that people read. */
export const daysIn = (text: string): string => text.replace(/\b\d{4}-\d{2}-\d{2}\b/g, day);
