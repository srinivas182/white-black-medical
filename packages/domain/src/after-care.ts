import data from '../after-care.json' with { type: 'json' };

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export type AfterPayer = keyof typeof data.payers;
export const afterPayers = data.payers as Record<AfterPayer, { title: string; note: string; outside: boolean }>;
export const mostServices = data.rules.mostServices;
export type AfterState = 'off' | 'billed' | 'settled' | 'care' | 'unknown' | 'asked' | 'team' | 'payer' | 'give' | 'waits' | 'bill';
export interface AfterRow { id: string; number: number; name: string; age: string; known: boolean; came: string; left: string; /** Since leaving. */ days: number; state: AfterState; /** The care team has still to write something. */ team: boolean; payer: AfterPayer | null; watch: { on: string; /** The day has come. */ now: boolean } | null }
export interface AfterBoard { can: { care: boolean; bill: boolean }; /** In the emergency department now. */ here: number; /** Of these, without a file. The program cannot stop a bill for somebody whom it does not know. */ unnamed: number; open: AfterRow[]; done: AfterRow[]; weeks: { labels: string[]; settled: number[]; off: number[]; open: number[] }; days: number | null; payers: { name: string; value: number }[] }
interface Said { by: string; at: string }
export interface AfterPage extends AfterRow {
    today: string; can: { care: boolean; bill: boolean; /** May agree not to charge. */ say: boolean }; patient: { id: string; file: number; born: string; aid: string | null; opens: boolean } | null; died: boolean; calm: Said | null;
    done: ({ services: Record<string, number>; names: { name: string; many: number }[]; emergency: boolean | null } & Said) | null; given: { on: string; reference: string } | null; watchWords: string | null; off: ({ why: string; mine: boolean; said: Said | null } & Said) | null;
    bill: { id: string; number: number; open: number; due: number; opens: boolean } | null; told: string | null; services: { id: string; name: string }[]; /** Only for the care team. */ did: string[]; lines: { id: number; kind: AfterKind; words: string; by: string; at: string }[];
}
export type AfterKind = 'calm' | 'done' | 'file' | 'payer' | 'given' | 'settled' | 'no' | 'watch' | 'billed' | 'told' | 'asks' | 'back' | 'off';
export interface AfterPaper { id: string; number: number; centre: string; printed: string; name: string; patient: { file: number; born: string } | null; times: { what: string; at: string }[]; emergency: boolean | null; by: { name: string; job: string; at: string } | null; done: { name: string; many: number }[] }

/** What it is, and what somebody does next. */
export const afterLook: Record<AfterState, { area: Area; words: string; next: string }> = {
    care: { area: 'store', words: 'Care comes first', next: 'Nobody speaks about money before the care team has written that the emergency is over.' },
    unknown: { area: 'support', words: 'Nobody knows who it is', next: 'As soon as somebody knows the name: put it into a file.' },
    team: { area: 'day', words: 'Waits for the care team', next: 'The care team writes what was done.' },
    payer: { area: 'centres', words: 'Who pays?', next: 'Choose who pays.' },
    bill: { area: 'centres', words: 'Make the bill', next: 'Make the bill. What was done is filled in, and you check it.' },
    give: { area: 'centres', words: 'Hand in the form', next: 'Hand in the form outside of the program, and write down the day.' },
    waits: { area: 'control', words: 'Waits for an answer', next: 'Write down what they say.' },
    asked: { area: 'day', words: 'Not to charge?', next: 'Somebody else says yes or no.' },
    billed: { area: 'money', words: 'Has a bill', next: 'It goes on with the bill.' }, settled: { area: 'money', words: 'Paid from outside', next: 'Finished.' }, off: { area: 'setup', words: 'Not charged', next: 'Finished.' },
};
export const afterKinds: Record<AfterKind, string> = { calm: 'Wrote that the emergency is over', done: 'Wrote what was done', file: 'Put it into a file', payer: 'Chose who pays', given: 'Handed in', settled: 'It is paid', no: 'They said no', watch: 'A day to look again', billed: 'Made the bill', told: 'Sent the message', asks: 'Asked not to charge', back: 'Said no, it goes on', off: 'Agreed not to charge' };

export type Filter = 'mine' | 'team' | 'waits' | 'all';
/** The desk begins with what it can do now, the care team with what it has to write. */
export function shown(rows: AfterRow[], f: Filter): AfterRow[] {
    if (f === 'mine') return rows.filter((r) => r.watch?.now || ['unknown', 'payer', 'give', 'bill', 'asked'].includes(r.state));
    if (f === 'team') return rows.filter((r) => r.team);
    return f === 'waits' ? rows.filter((r) => r.state === 'waits' || r.state === 'care') : rows;
}
export function afterHead(b: Pick<AfterBoard, 'open' | 'can'>): { title: string; text: string } {
    const now = b.open.filter((r) => r.watch?.now).length;
    if (b.can.bill && now > 0) return { title: now === 1 ? 'One day has come' : `${now} days have come`, text: 'You wanted to look again today. They stand on top.' };
    const n = shown(b.open, b.can.bill ? 'mine' : 'team').length;
    if (n === 0) return { title: 'Nothing waits for you', text: 'Good. New ones come here by themselves.' };
    return b.can.bill ? { title: n === 1 ? 'One is for you' : `${n} are for you`, text: 'Everybody here is out of danger. Now you may speak about money.' } : { title: n === 1 ? 'One waits for your words' : `${n} wait for your words`, text: 'Tap what was done. The desk sees no illness.' };
}
export const daysAgo = (n: number): string => (n < 1 ? 'today' : n === 1 ? 'yesterday' : `${n} days ago`);
