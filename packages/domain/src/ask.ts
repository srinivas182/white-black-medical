import type { HelpAnswer } from './help';

/** One line of the menu, with what waits behind it. */
export interface Waits { key: string; label: string; count?: number | null }
/** Other words for the lines of a menu. People do not know what we call them. */
const others: Record<string, string> = {
    results: 'result blood test answer unread', inbox: 'result', tests: 'lab sample samples blood', bench: 'lab laboratory samples', imaging: 'x-ray xray scan picture radiology ultrasound', calls: 'call back phone ring',
    follow: 'follow up remind task check', bills: 'refund money back package', claims: 'medical aid claim rejected scheme', finance: 'bank month costs', scripts: 'prescription pharmacy medicine', repeats: 'repeat prescription medicine ask',
    shelf: 'stock low medicine expire order count', machines: 'machine service repair broken', safety: 'incident notice recall', quality: 'task lesson training audit', work: 'leave holiday days off people staff', beds: 'bed ward admit', online: 'video waiting room online',
    requests: 'join new centres ask request', invoices: 'invoice late unpaid', help: 'support question ticket', website: 'website news draft', updates: 'update release', store: 'vendor product licence', orders: 'order new', money: 'agreement paper', questions: 'call lead website question',
};

/** "What waits for me?" out of the numbers that the page has already. It asks the server nothing. */
export function waitAnswers(menu: Waits[]): (HelpAnswer & { key?: string })[] {
    const open = menu.filter((m) => (m.count ?? 0) > 0);
    const all = { question: 'What waits for me?', answer: open.length === 0 ? 'Nothing waits for you now.' : `${open.map((m) => `${m.label}: ${m.count}`).join('. ')}.`, words: 'todo to-do open tasks work waiting today next important urgent start' };
    return [all, ...menu.filter((m) => m.count != null).map((m) => ({ question: `What waits in ${m.label}?`, answer: m.count === 0 ? 'Nothing waits there.' : `${m.count} ${m.count === 1 ? 'thing waits' : 'things wait'} for you there.`, words: others[m.key] ?? '', key: m.key }))];
}

/** What fits a place on the website: the package, and what it costs each month. */
export type PlaceKind = 'solo-gp' | 'centre' | 'diagnostics' | 'hospital' | 'shop';
export const placeKinds: { key: PlaceKind; title: string; page: string; ask: string }[] = [
    { key: 'solo-gp', title: 'I am a doctor on my own', page: '/for/doctors', ask: 'How many doctors work with you?' }, { key: 'centre', title: 'A medical centre', page: '/for/centres', ask: 'How many doctors work with you?' },
    { key: 'diagnostics', title: 'A laboratory or imaging room', page: '/for/laboratories', ask: 'In how many places do you work?' }, { key: 'hospital', title: 'A hospital', page: '/for/hospitals', ask: 'How many beds do you have?' }, { key: 'shop', title: 'I sell to clinics', page: '/for/shops', ask: '' },
];
