import { say } from '@bwm/domain/words';

/** Cents to text: 152050 becomes R1 520,50. The server does all sums. */
export function money(cents: number): string {
    if (cents < 0) return `−${money(-cents)}`;
    const whole = String(Math.floor(cents / 100)).replace(/\B(?=(\d{3})+$)/g, ' ');
    const rest = cents % 100;
    return `R${whole}${rest ? `,${String(rest).padStart(2, '0')}` : ''}`;
}

/** 2027-02-01 becomes 1 Feb 2027, without a shift of the time zone. */
export const day = (iso: string): string => new Date(`${iso}T12:00:00Z`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' }).split(' ').map(say).join(' ');
