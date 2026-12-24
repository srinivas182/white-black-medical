/** What the open places in a message are called on the screen. The names in { } stand in messages.json. */
export const blankWords: Record<string, string> = { centre: 'Your name', day: 'Day', time: 'Time', number: 'Bill number', total: 'Amount of the bill', open: 'Still to pay', link: 'Link to pay' };

export const fillBlanks = (text: string, values: Record<string, string>): string => text.replace(/\{(\w+)\}/g, (all, key: string) => values[key] ?? all);

/** The letters of the simple SMS alphabet (GSM 03.38). One letter outside it, and a whole SMS holds only 70. */
const simple = new Set('@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&\'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà');
const double = new Set('^{}\\[~]|€');

/** How many SMS a service counts, and so what it costs. */
export function smsCount(text: string): number {
    const letters = [...text];
    if (letters.every((l) => simple.has(l) || double.has(l))) {
        const long = letters.reduce((n, l) => n + (double.has(l) ? 2 : 1), 0);
        return long <= 160 ? 1 : Math.ceil(long / 153);
    }
    return text.length <= 70 ? 1 : Math.ceil(text.length / 67);
}

/** Blanks that a text still needs. */
export const missingBlanks = (text: string, blanks: string[]): string[] => blanks.filter((b) => !text.includes(`{${b}}`));
