import book from '../agents.json';

export const agentRules: { key: string; text: string }[] = book.rules;
export const levelsOpen = book.levelsOpen;
export const levelsMost = book.levelsMost;
export const bankWaitDays = book.bankWaitDays;

export interface Months { labels: string[]; values: number[] }
export interface AgentLine { invoice: string; number: number; centre: string; month: string; level: number; cents: number }
export interface AgentPaper { id: string; number: number; on: string; total: number; paid: string | null; lines: AgentLine[]; by?: string; paidBy?: string | null; mine?: boolean }
export type PlanState = 'hq' | 'yes' | 'no';
/** What HQ pays to everybody. One percentage for each level, the first one for whoever brought the centre. */
export interface AgentPlan { id: string; from: string; percents: number[]; months: number; words: string; state: PlanState; by: string; second: string | null; mine: boolean }
export interface AgentCentre { id: string; name: string; since: string; open: boolean; ended: boolean }
export interface WayRow { key: string; views: number; people: number }
export interface AgentHome {
    link: string | null; invite: string | null; numbers: { views: number; people: number; asked: number; centres: number };
    days: { labels: string[]; views: number[]; people: number[] }; ways: WayRow[]; posts: WayRow[]; centres: AgentCentre[]; asked: { number: number; name: string; town: string; on: string }[];
}
export interface AgentTeam { levels: { level: number; agents: number; centres: number; percent: number | null }[]; people: { name: string; town: string; on: string; centres: number }[]; from: string | null }
export interface AgentMoney { today: string; open: { ready: AgentLine[]; total: number; waits: number }; papers: AgentPaper[]; paid: number; months: Months; plan: AgentPlan | null; bank: { words: string; on: string; waits: string | null } | null }

const n = (count: number, one: string, many: string): string => `${count} ${count === 1 ? one : many}`;
export const percent = (p: number): string => `${String(p).replace('.', ',')}%`;
/** All levels together: so much of each invoice goes to agents at most. */
export const together = (percents: number[]): number => Math.round(percents.reduce((a, p) => a + p, 0) * 10) / 10;
/** What stands in the boxes, without empty levels at the end. Null: something is no number from 0 to 100 with one place. */
export function readPercents(boxes: string[]): number[] | null {
    const out: number[] = [];
    for (const b of boxes) {
        const t = b.trim().replace(',', '.');
        if (t !== '' && !/^\d{1,3}(\.\d)?$/.test(t)) return null;
        const v = t === '' ? 0 : Number(t);
        if (v > 100) return null;
        out.push(v);
    }
    while (out.length > 0 && out.at(-1) === 0) out.pop();
    return out;
}
export const levelSays = (level: number): string => level === 1 ? 'You told the centre about us' : level === 2 ? 'An agent that you brought' : `${level - 1} steps below you`;
export function planSays(p: Pick<AgentPlan, 'percents' | 'months'>): string {
    return p.percents.length === 0 ? 'No commission' : `${p.percents.map((x, i) => `level ${i + 1}: ${percent(x)}`).join(', ')}, for ${n(p.months, 'month', 'months')} of each centre`;
}
/** Of 100 people who opened the link, so many asked to join. Too few to say: null. */
export const outOfHundred = (asked: number, people: number): number | null => (people < 20 ? null : Math.round((1000 * asked) / people) / 10);
const names: Record<string, string> = { link: 'Copied link', whatsapp: 'WhatsApp', status: 'WhatsApp status', facebook: 'Facebook', instagram: 'Instagram', linkedin: 'LinkedIn', x: 'X', tiktok: 'TikTok', email: 'Email', sms: 'SMS', qr: 'QR code', '': 'Without a mark' };
export const wayName = (key: string): string => names[key] ?? key;
