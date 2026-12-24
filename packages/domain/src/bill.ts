/** Shows the total while somebody makes a bill. The server works it out again and refuses a different total (app/Bills/Sum.php). */

/** Reads "50", "R50" or "10%" and gives cents. Null: not a right discount. */
export function readDiscount(typed: string, total: number): number | null {
    const text = typed.trim();
    if (text === '') return 0;
    const percent = /^(\d{1,3})(?:[.,](\d{1,2}))?\s*%$/.exec(text);
    const cents = (m: RegExpExecArray) => Number(m[1]) * 100 + Number((m[2] ?? '').padEnd(2, '0'));
    let found: number;
    if (percent) found = Math.floor((2 * total * cents(percent) + 10_000) / 20_000);
    else {
        const amount = /^(\d{1,7})(?:[.,](\d{1,2}))?$/.exec(text.replace(/[\sR]/gi, ''));
        if (!amount) return null;
        found = cents(amount);
    }
    return found <= total ? found : null;
}

/** Marks one tap, so a second tap or a slow line never makes a second bill or payment. Not a secret. */
export const newKey = (): string => 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => { const n = Math.floor(Math.random() * 16); return (c === 'x' ? n : (n & 3) | 8).toString(16); });

export const payWays = { cash: 'Cash', card: 'Card', bank_transfer: 'Bank transfer', medical_aid: 'Medical aid' } as const;
export type PayWay = keyof typeof payWays;
export const billStates = { open: 'Open', part: 'Part paid', paid: 'Paid', cancelled: 'Cancelled', give_back: 'Give money back' } as const;
export type BillState = keyof typeof billStates;
