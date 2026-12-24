export const sexes = { female: 'Female', male: 'Male', other: 'Other' } as const;
export const idKinds = { za: 'South African ID', passport: 'Passport', none: 'No ID now' } as const;

const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
/** Written by hand: not every phone knows every language setting. */
export const day = (iso: string) => { const [y, m, d] = iso.split('-').map(Number); return `${d} ${months[(m ?? 1) - 1]} ${y}`; };

/** Cents to text: 152050 becomes R1 520,50. */
export const money = (cents: number | null): string => (cents === null ? 'Not set' : `${cents < 0 ? '−' : ''}R${String(Math.floor(Math.abs(cents) / 100)).replace(/\B(?=(\d{3})+$)/g, ' ')}${cents % 100 ? `,${String(Math.abs(cents) % 100).padStart(2, '0')}` : ''}`);

/** Below zero is too little. */
export const differs = (cents: number): string => (cents === 0 ? 'Right' : `${money(Math.abs(cents))} too ${cents < 0 ? 'little' : 'much'}`);
