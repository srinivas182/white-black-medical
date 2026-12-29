import type { AllergyNote } from './hospital-day';
import type { CheckState, MedicineWords } from './stay-medicines';

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';

export type ScanResult = 'patient' | 'other_patient' | 'old_band' | 'no_band' | 'not_known' | 'other_ward' | 'gone' | 'fits' | 'none' | 'strength' | 'allergy' | 'asked' | 'unsigned' | 'pulled' | 'ended' | 'no_list' | 'no_medicine' | 'thing' | 'no_thing' | 'cupboard' | 'test' | 'nothing';
export interface ScanPatient { stay: string; name: string; born: string; number: number; place: string | null; allergies: AllergyNote[] }
export interface ScanThing { id: string; name: string; unit: string; medicine: boolean; /** Null: it does not stand in the code. */ batch: string | null; ends: string | null }
export interface ScanLine extends MedicineWords { id: string; state: CheckState; signed: 'paper' | 'service' | 'practice' }
export interface Scan { result: ScanResult; patient: ScanPatient | null; thing: ScanThing | null; lines: ScanLine[]; cupboard: string | null; /** What lies in the cupboard that somebody takes from. */ stock: string | null }
export interface ScanCan { scan: boolean; setup: boolean; pairs: boolean; sign: boolean; take: boolean }
export interface ScanHome { mine: { scans: number; patients: number; fits: number; stopped: number }; /** A doctor signs medicines in the program. */ medicines: boolean; can: ScanCan }

/** go: somebody can go on. stop: red and loud. look: a person has to look, nothing is wrong yet. */
export type ScanLook = 'go' | 'stop' | 'look';
const says: Record<ScanResult, [ScanLook, string, string]> = {
    patient: ['go', 'This is the band of', 'Ask for the name and the birth date too.'],
    other_patient: ['stop', 'This is somebody else', 'You began with another patient. Nothing goes from one to the other. Look at both bands.'],
    old_band: ['stop', 'This is an old band', 'There is a newer one. Take this one off, and look who this is once more.'],
    no_band: ['stop', 'Nobody has this band', 'Look who this is, and print a new band at the admissions desk.'],
    not_known: ['stop', 'Nobody knows who this is yet', 'The band has no name. Ask the admissions desk.'],
    other_ward: ['stop', 'This belongs to a ward where you do not work now', 'We show no name. In an emergency, open the patient on the website with a reason.'],
    gone: ['stop', 'This stay is over', 'Take the band off. Nothing is given on it any more.'],
    fits: ['go', 'Fits a signed line', 'This is not a yes. Look at the dose, the time and the patient.'],
    none: ['stop', 'Stop. It is not on the signed list', 'Do not give it. Ask the doctor or the pharmacist.'],
    strength: ['stop', 'Stop. Another strength', 'The name stands on the list, and the strength is not the same.'],
    allergy: ['stop', 'Stop. The same word stands in the allergies', 'Do not give it. Call the doctor.'],
    asked: ['stop', 'Stop. The pharmacist waits for an answer', 'A doctor has to answer first.'],
    unsigned: ['stop', 'Stop. The signature does not fit', 'Do not use this line. Call the doctor.'],
    pulled: ['stop', 'Stop. This batch was pulled back', 'Do not use it. Send it back to the shelf.'],
    ended: ['stop', 'Stop. It has ended', 'Do not use it. Send it back to the shelf.'],
    no_list: ['look', 'There is no signed list here', 'We cannot compare. Use the medicine paper of your hospital.'],
    no_medicine: ['look', 'This is not a medicine', 'There is nothing to compare.'],
    thing: ['look', 'First the band', 'We know this box. To compare it, scan the band of the patient first.'],
    no_thing: ['stop', 'We do not know this box', 'Nobody has put it on the shelf here. Do not guess: read the box, and ask the pharmacy.'],
    cupboard: ['go', 'This is a cupboard', 'Open it to take something.'],
    test: ['look', 'This is a code of the test sheet', 'It belongs to nobody.'],
    nothing: ['stop', 'We cannot read this', 'Scan it again. If it does not work, type the number below the bars.'],
};
export const scanSays = (r: ScanResult): { look: ScanLook; title: string; text: string } => { const [look, title, text] = says[r]; return { look, title, text }; };
export const scanResults = Object.keys(says) as ScanResult[];
/** For the list of what was stopped. */
export const stopWords = (r: ScanResult): string => says[r][1].replace(/^Stop\. /, '');

/** What a person has to read on the box, because the code does not say it. */
export function missingWords(t: Pick<ScanThing, 'batch' | 'ends'>): string | null {
    if (t.batch === null && t.ends === null) return 'Batch and end date do not stand in this code. Read them on the box: we could not check them.';
    if (t.batch === null) return 'The batch does not stand in this code. Read it on the box: we could not check it.';
    return t.ends === null ? 'The end date does not stand in this code. Read it on the box.' : null;
}

/** Another band while a patient is open is a stop. After "Next patient" it is a new beginning. */
export const nextStay = (now: string | null, s: Scan): string | null => (s.result === 'patient' ? s.patient?.stay ?? now : now);

export type TestKind = 'band' | 'square' | 'label' | 'box';
export const testKinds: Record<TestKind, string> = { band: 'Bars of a band', square: 'Square of a band', label: 'Own label', box: 'Square of a box' };
export type DeviceKind = 'scanner' | 'phone' | 'printer';
export const deviceKinds: Record<DeviceKind, { title: string; note: string }> = {
    scanner: { title: 'Scanner', note: 'With a cable or without, it types like a keyboard' }, phone: { title: 'Phone', note: 'The camera, in the care app' }, printer: { title: 'Printer', note: 'For bands or labels' },
};
export interface TestNumbers { /** Right ones since the last wrong one. */ row: number; right: number; other: number; unread: number; last: string | null; by: Record<TestKind, { right: number; unread: number }> }
export interface ScanDevice extends TestNumbers { id: string; name: string; kind: DeviceKind }
export interface DeviceTest extends ScanDevice { enough: number; next: string; kinds: Record<string, TestKind>; printers: { id: string; name: string }[] }
export interface TestAnswer { result: 'right' | 'other' | 'unread'; got: string | null }
export interface SheetCode { n: string; kind: TestKind; code: string; picture: string | null }
export interface LabelSize { kind: 'sheet' | 'roll'; width: number; height: number; margin: number; code: 'bars' | 'square' }
export interface OwnLabel { id: string; code: string; picture: string; name: string; unit: string | null; batch: string; ends: string | null; cupboard: string | null; size: LabelSize }
export interface ScanPair { id: string; item: string; name: string; strength: string; source: string; by: string; mine: boolean; at: string; signed: { by: string; at: string } | null }
export interface ScanStop { id: string; at: string; result: ScanResult; by: string; thing: string | null; /** Null: not for this person, or no band was scanned. */ patient: string | null }
export interface ScanSetup {
    me: string; can: ScanCan; enough: number; size: LabelSize; /** When the test band was scanned. */ band: string | null; devices: ScanDevice[]; pairs: ScanPair[]; items: { id: string; name: string }[];
    numbers: { scans: number; fits: number; stopped: number; unread: number }; chart: { labels: string[]; fine: number[]; stopped: number[] }; stops: ScanStop[];
}

export function deviceLook(d: Pick<ScanDevice, 'kind' | 'row' | 'right' | 'unread'>, enough: number): { area: Area; words: string } {
    if (d.kind === 'printer') return d.right + d.unread === 0 ? { area: 'day', words: 'Not tested yet' } : d.unread > 0 ? { area: 'store', words: `${d.unread} could not be read` } : { area: 'money', words: `${d.right} read` };
    if (d.row >= enough) return { area: 'money', words: `${d.row} right in a row` };
    return d.right + d.unread === 0 ? { area: 'day', words: 'Not tested yet' } : { area: 'day', words: `${d.row} of ${enough} in a row` };
}

export function testSays(a: TestAnswer, want: string): { ok: boolean; words: string } {
    if (a.result === 'right') return { ok: true, words: `Number ${want} is right.` };
    return { ok: false, words: a.result === 'other' ? `That was number ${a.got}. Please scan number ${want}.` : `The scanner read something that is not on the sheet. The row begins again. Try number ${want} once more.` };
}

/** Which kind makes trouble, so somebody knows what to change. */
export function testHint(by: TestNumbers['by']): string | null {
    const bad = (Object.keys(testKinds) as TestKind[]).filter((k) => by[k].unread > 0);
    if (bad.length === 0) return null;
    if (bad.length === 1 && bad[0] === 'box') return 'Only squares of boxes make trouble. Many scanners drop an invisible sign in them. Whoever set up the scanner can turn it on (it is called GS or FNC1).';
    if (bad.every((k) => k === 'square' || k === 'box')) return 'Only squares make trouble. This scanner may read bars only.';
    return `Trouble with: ${bad.map((k) => testKinds[k].toLowerCase()).join(', ')}. Clean the glass, print the sheet larger or darker, and try again.`;
}
