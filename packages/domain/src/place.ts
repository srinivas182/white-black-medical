/**
 * The country of this installation: how money, days and numbers are written, and whom to call. The rules stand in countries.json.
 * The server says which country it is, with each page and each answer. Before the first answer it is South Africa.
 */
import countries from '../countries.json';

export interface Land {
    code: string; title: string; test: boolean; /** For a voice that reads aloud. */ speech: string; currency: string; sign: string; /** Beside a field: rand. */ moneyName: string; format: { decimals: number; thousands: string; point: string }; timezone: string;
    phone: { code: string; length: number; trunk: string; example: string }; idNumber: { kind: string; title: string; hint: string; pattern: string; digits: boolean } | null;
    offices: { council: { name: string; link: string | null; example: string }; medicines: string; privacy: string; companies: string }; emergency: { title: string; number: string }[];
}
const all = countries as unknown as Land[];
let now: Land = all[0]!;

export const land = (): Land => now;
/** An unknown code changes nothing: an old app then writes money as before. */
export function setLand(code: string | null | undefined): void { now = all.find((c) => c.code === code) ?? now; }

const parts = (n: number, between: string): string => String(n).replace(/\B(?=(\d{3})+$)/g, between);
/** A number that is no money: 12345 becomes 12 345. */
export const plain = (n: number): string => `${n < 0 ? '−' : ''}${parts(Math.floor(Math.abs(n)), now.format.thousands)}`;
/** Cents to text: 152050 becomes R1 520,50. The server does all sums. */
export function money(cents: number): string {
    const f = now.format;
    if (cents < 0) return `−${money(-cents)}`;
    const whole = f.decimals === 0 ? Math.round(cents / 100) * 100 : cents;
    const rest = whole % 100;
    return `${now.sign}${parts(Math.floor(whole / 100), f.thousands)}${rest ? `${f.point}${String(rest).padStart(2, '0')}` : ''}`;
}
/** For the axis of a chart: R12k. */
export const shortMoney = (cents: number): string => (cents >= 100_000 ? `${now.sign}${Math.round(cents / 100_000)}k` : `${now.sign}${Math.round(cents / 100)}`);
/** Reads what people type: 520, R 520 or 520,50. Null: it cannot be read. The server reads it again (app/Prices/Money.php). */
export function readMoney(typed: string): number | null {
    const m = (now.format.decimals === 0 ? /^(\d{1,7})()$/ : /^(\d{1,7})(?:[.,](\d{1,2}))?$/).exec(typed.replace(/\s/g, '').toUpperCase().replace(now.sign.toUpperCase(), ''));
    return m && Number(m[1]) * 100 + Number((m[2] ?? '').padEnd(2, '0'));
}
/** Half up to the smallest amount that people can pay. */
export const wholeMoney = (cents: number): number => Math.floor((2 * cents + step()) / (2 * step())) * step();
/** The smallest amount that people can pay, in cents. */
export const step = (): number => 10 ** (2 - now.format.decimals);

/** The day at the centre, also when the clock of this computer or phone lives in another country. */
export const todayHere = (at = new Date()): string => new Intl.DateTimeFormat('en-CA', { timeZone: now.timezone, year: 'numeric', month: '2-digit', day: '2-digit' }).format(at);

const otherIdKinds = { passport: 'Passport', none: 'No ID now' };
/** Papers that show who somebody is: the one of this country first. */
export const idKinds = (): Record<string, string> => ({ ...(now.idNumber && { [now.idNumber.kind]: now.idNumber.title }), ...otherIdKinds });
export const firstIdKind = (): string => now.idNumber?.kind ?? 'passport';
/** Numbers to call, in one line: 10177, or 112 from a cell phone. */
export const callNow = (): string => now.emergency.map((e) => e.number).join(', ');
/** The server reads it again (app/Identity/Phone.php). A number of another country may stand there with a plus. */
export const isPhone = (typed: string): boolean => new RegExp(`^(\\+\\d{10,14}|((00)?${now.phone.code}(${now.phone.trunk})?|${now.phone.trunk})?[1-9]\\d{${now.phone.length - 1}})$`).test(typed.replace(/[\s().-]/g, ''));
export const phoneHint = (): string => `It has ${now.phone.length + now.phone.trunk.length} digits, for example ${now.phone.example}.`;
/** +27821234567 becomes 082 123 4567. A number of another country stays as it is. */
export function localPhone(full: string): string {
    const front = `+${now.phone.code}`;
    if (!full.startsWith(front)) return full;
    const local = `${now.phone.trunk}${full.slice(front.length)}`;
    return local.length === 10 ? local.replace(/^(\d{3})(\d{3})(\d{4})$/, '$1 $2 $3') : local.replace(/(\d{4})(?=\d)/g, '$1 ');
}
