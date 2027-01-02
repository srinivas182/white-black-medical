import type { Area } from '@bwm/design';

export type Stage = 'new' | 'talk' | 'shown' | 'offer' | 'order' | 'won' | 'lost';
export interface LeadRow { id: string; number: number; name: string; phone: string; place: string; town: string; kind: string; units: number | null; stage: Stage; source: 'site' | 'hand' | 'agent'; owner: string | null; meet: { day: string; time: string } | null; next: string | null; on: string; still: number }
export const stages: { key: Stage; title: string; area: Area; /** What comes next, in plain words. */ next: string }[] = [
    { key: 'new', title: 'New', area: 'store', next: 'Call, and write down what was said.' }, { key: 'talk', title: 'Talking', area: 'centres', next: 'Show the program with made-up patients.' },
    { key: 'shown', title: 'Seen it', area: 'support', next: 'Send the price for this place.' }, { key: 'offer', title: 'Has the price', area: 'day', next: 'Ask for a yes, and make the order.' },
    { key: 'order', title: 'Order made', area: 'control', next: 'The checks are under Requests.' }, { key: 'won', title: 'Customer', area: 'money', next: 'The centre is open.' }, { key: 'lost', title: 'Not now', area: 'setup', next: 'Closed.' },
];
export const stageOf = (k: Stage) => stages.find((s) => s.key === k)!;
export const kindNames: Record<string, string> = { 'solo-gp': 'Doctor alone', centre: 'Medical centre', diagnostics: 'Laboratory or imaging', hospital: 'Hospital', shop: 'Sells to clinics', other: 'Something else' };
export const sources = { site: 'Website', hand: 'Written by us', agent: 'Through an agent' } as const;
