/** Cents as a person reads them: R520 */
export const rands = (cents: number): string => `R${(cents / 100).toLocaleString('en-ZA', { minimumFractionDigits: cents % 100 ? 2 : 0 })}`;
