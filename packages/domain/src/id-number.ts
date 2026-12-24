/**
 * Reads a South African ID number: YYMMDD SSSS C A Z.
 * It fills in the form while somebody types. The server checks it again (app/Patients/SouthAfricanId.php).
 */
export interface ReadId { birthDate: string; sex: 'female' | 'male' }

/** The last number is a check: it catches a typing mistake. */
export function checkDigitFits(digits: string): boolean {
    let sum = 0;
    [...digits].reverse().forEach((d, i) => {
        const n = Number(d) * (i % 2 === 1 ? 2 : 1);
        sum += n > 9 ? n - 9 : n;
    });
    return sum % 10 === 0;
}

export function readIdNumber(typed: string, today = new Date()): ReadId | null {
    const id = typed.replace(/\s/g, '');
    if (!/^\d{13}$/.test(id) || !checkDigitFits(id)) return null;
    // The number has only two digits for the year. The latest year that is not in the future is the best guess.
    for (const century of [2000, 1900]) {
        const [y, m, d] = [century + Number(id.slice(0, 2)), Number(id.slice(2, 4)), Number(id.slice(4, 6))];
        const day = new Date(Date.UTC(y, m - 1, d));
        if (day.getUTCMonth() !== m - 1 || day.getUTCDate() !== d) continue;
        if (day.getTime() <= today.getTime()) return { birthDate: day.toISOString().slice(0, 10), sex: Number(id.slice(6, 10)) < 5000 ? 'female' : 'male' };
    }
    return null;
}
