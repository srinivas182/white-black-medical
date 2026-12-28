import { say } from '@bwm/domain/words';

export { money } from '@bwm/domain/place';

/** 2027-02-01 becomes 1 Feb 2027, without a shift of the time zone. */
export const day = (iso: string): string => new Date(`${iso}T12:00:00Z`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' }).split(' ').map(say).join(' ');
