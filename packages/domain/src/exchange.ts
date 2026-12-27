import data from '../exchange.json' with { type: 'json' };

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export const exchangeRules = data;
export type ExchangeKind = keyof typeof data.kinds;
export type What = 'key' | 'Patient' | 'Observation' | 'AllergyIntolerance' | 'Condition' | 'MedicationRequest' | 'DiagnosticReport';

/** What a system may read, for a patient. */
export const kindWords: Record<ExchangeKind, { title: string; words: string }> = {
    measured: { title: 'Measured values', words: 'Blood pressure, pulse, weight and so on' },
    results: { title: 'Laboratory results', words: 'Only results that the patient can already see. Never an HIV test' },
    allergies: { title: 'Allergies', words: 'As they stand on the last prescription' },
    medicines: { title: 'Medicines', words: 'Careful: the name of a medicine can tell which illness somebody has' },
    conditions: { title: 'What the doctor thinks it is', words: 'Careful: the free words of notes that a doctor has opened for the patient' },
};
/** What was read, in one word. */
export const whatWords: Record<What, string> = { key: 'Asked for a key', Patient: 'Name and birth date', Observation: 'Values', AllergyIntolerance: 'Allergies', Condition: 'What the doctor thinks it is', MedicationRequest: 'Medicines', DiagnosticReport: 'Laboratory results' };
export const kinds = Object.keys(data.kinds) as ExchangeKind[];
export const wayWords = { app: 'In the own account', paper: 'Signed on paper', here: 'Said here, to one of us' } as const;
/** Why somebody got nothing, and what to do. */
export const whyWords: Record<string, { title: string; todo: string }> = {
    'no yes': { title: 'The patient has not said yes, or it does not exist', todo: 'Nothing to do. Many of these: ask them why they try.' },
    'not allowed': { title: 'Asked for more than you allow', todo: 'Talk to them. If they need it, let them in again with more.' },
    stopped: { title: 'Asked after it was stopped', todo: 'Tell them that it has ended.' },
    'wrong key': { title: 'A wrong key', todo: 'Many of these: make a new key, and call them.' },
    'asks for more': { title: 'Wanted a key for more than you allow', todo: 'Talk to them.' },
    'odd question': { title: 'A question that we do not understand', todo: 'Their programmer has to look at it.' },
    'our mistake': { title: 'Something broke here', todo: 'We see it too. If it goes on, write to us under Help.' },
};
export const whyOf = (why: string | null): { title: string; todo: string } => whyWords[why ?? ''] ?? { title: 'No answer', todo: 'Ask us under Help.' };

export interface SystemRow { id: string; name: string; company: string; kinds: ExchangeKind[]; until: string; /** Until the last day. */ days: number; state: 'on' | 'ended' | 'stopped' }
export interface ExchangeBoard {
    systems: (SystemRow & { people: number; readAt: string | null })[]; numbers: { people: number; read: number; refused: number; slow: number };
    days: { labels: string[]; read: number[]; refused: number[] }; kinds: { what: What; many: number }[]; why: { why: string; many: number }[]; today: string;
}
export interface SystemPage extends SystemRow {
    why: string; contact: string; agreedOn: string; keyName: string; keyAt: string; madeBy: string; stopped: { at: string; why: string } | null; address: string;
    people: { id: string; patientId: string; name: string; kinds: ExchangeKind[]; way: keyof typeof wayWords; at: string; ended: { at: string; by: string } | null }[];
    log: { id: number; what: What; result: 'read' | 'refused'; why: string | null; many: number; ms: number; at: string; who: string | null }[];
}
/** One system as a patient sees it. */
export interface SystemForMe {
    id: string; name: string; company: string; why: string; offers: ExchangeKind[]; until: string; state: SystemRow['state']; yes: { kinds: ExchangeKind[]; way: keyof typeof wayWords; at: string } | null; /** Said yes once. */ before: boolean;
    reads: { id: number; what: What; many: number; at: string }[];
}
export interface MySystem extends SystemForMe { link: string; who: string; centre: string }
export interface MySystems { rows: MySystem[]; /** From 12 to 17: nothing goes out. */ young: string[]; /** Who came to inspect, and could read parts of a file. */ inspectors?: import('./inspect').MyInspector[] }
export interface PatientSystems { patient: { id: string; name: string; number: number; unchecked: boolean; young: boolean }; systems: SystemForMe[] }
export interface HqExchange { rows: { id: string; name: string; systems: number; answered: number; refused: number; slow: number; workedAt: string | null }[]; numbers: { centres: number; answered: number; refused: number; slow: number } }

export function systemSays(s: Pick<SystemRow, 'state' | 'days'>): { area: Area; words: string } {
    if (s.state === 'stopped') return { area: 'control', words: 'Stopped' };
    if (s.state === 'ended') return { area: 'control', words: 'Ended' };
    return s.days <= data.soonDays ? { area: 'day', words: s.days <= 0 ? 'Ends today' : `Ends in ${s.days} ${s.days === 1 ? 'day' : 'days'}` } : { area: 'money', words: 'Can read' };
}
/** What is ticked at the beginning: never what tells more than it seems. */
export const firstTicks = (offers: ExchangeKind[]): ExchangeKind[] => offers.filter((k) => !data.kinds[k].own);
/** Open ones first, then what waits for an answer, then what is over. */
export const inOrder = <T extends SystemForMe>(rows: T[]): T[] => { const at = (s: SystemForMe) => (s.yes ? 0 : s.state === 'on' ? 1 : 2); return [...rows].sort((a, b) => at(a) - at(b)); };
/** The two steps for the programmer on the other side. */
export const steps = (address: string, name: string): string[] => [
    `curl -u '${name}:YOUR_KEY' -d grant_type=client_credentials ${address}/token`,
    `curl -H 'Authorization: Bearer SHORT_KEY' ${address}/Patient`,
    `curl -H 'Authorization: Bearer SHORT_KEY' '${address}/Observation?patient=NUMBER'`,
];
