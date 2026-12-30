type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export type BeginKey = 'prices' | 'address' | 'hours' | 'practice' | 'numbers';
export type FirstKey = 'register' | 'book' | 'note' | 'bill';
export interface BeginPage {
    /** Nobody of HQ has checked it yet. */ trying: boolean; steps: { key: BeginKey; done: boolean }[]; done: number; of: number; exercises: { done: number; of: number; begun: boolean }; today: string; /** Thrown away after this day, when no numbers came. */ keptUntil: string | null;
    request: { stage: 'new' | 'checking' | 'approved' | 'refused'; reason: string | null; council: string; practice: string; practiceHint: string; sent: boolean } | null;
    freeDays: number; price: { total: number; lines: { title: string; units: number; unit: string; price: number; amount: number }[] };
    free: { until: string; left: number; days: number; paysFrom: string; answer: 'yes' | 'no' | null; by: string | null; agreed: number | null; mayAnswer: boolean; begun: boolean } | null;
    firstDay: { key: FirstKey; done: boolean; minutes: number | null }[];
}
export type StartState = 'check' | 'leaves' | 'silent' | 'sets' | 'refused' | 'free' | 'stays' | 'ended';
export interface OwnStartRow { id: string; name: string; state: StartState; steps: number; request: string | null; begun: string; quiet: number; left: number | null; words: string }
export interface OwnStartsPage {
    rules: { open: boolean; freeDays: number; keepDays: number; perDay: number; by: string | null }; closed: string | null; maySet: boolean; today: string; price: number; rows: OwnStartRow[];
    numbers: { asked: number; began: number; sent: number; opened: number; stays: number; minutes: number | null; hours: number | null }; weeks: { labels: string[]; began: number[]; opened: number[] };
}

export const beginSteps: Record<BeginKey, { title: string; why: string; button: string; path: string; area: Area }> = {
    prices: { title: 'Your prices', why: 'Take our list of services, and change what is different with you.', button: 'Set your prices', path: '/centre/prices', area: 'store' },
    address: { title: 'Address for your bills', why: 'It stands on each bill.', button: 'Add the address', path: '/centre/bills?settings=1', area: 'control' },
    hours: { title: 'Your working hours', why: 'Only these times can be booked.', button: 'Set the hours', path: '/centre/diary/plan', area: 'day' },
    practice: { title: 'Practise one visit', why: 'Made-up patients. Nothing is sent, and you cannot break anything.', button: 'Go and practise', path: 'practice', area: 'support' },
    numbers: { title: 'Your two numbers', why: 'A person of our team looks them up. Then real patients can come.', button: 'Type the numbers', path: 'numbers', area: 'money' },
};
export const firstSteps: Record<FirstKey, { title: string; button: string; path: string; area: Area }> = {
    register: { title: 'Register the first patient', button: 'Register', path: '/centre/patients?new=1', area: 'centres' },
    book: { title: 'Book the visit', button: 'Open the diary', path: '/centre/diary', area: 'day' },
    note: { title: 'Write and sign the note', button: 'Open patients', path: '/centre/patients', area: 'control' },
    bill: { title: 'Make the bill', button: 'Open bills', path: '/centre/bills', area: 'store' },
};
export const startSays: Record<StartState, { words: string; todo: string; area: Area }> = {
    check: { words: 'Waits for our check', todo: 'Look up doctor and practice', area: 'support' }, leaves: { words: 'Wants to stop', todo: 'Call, and speak about the files', area: 'support' }, silent: { words: 'Free days are over', todo: 'Call. Nobody has said yes or no', area: 'day' },
    sets: { words: 'Sets up', todo: 'Call when nothing moves', area: 'centres' }, refused: { words: 'We said no', todo: 'Waits for new numbers', area: 'control' }, free: { words: 'Free days', todo: '', area: 'money' }, stays: { words: 'Stays', todo: '', area: 'money' }, ended: { words: 'Thrown away', todo: '', area: 'control' },
};

/** The first step that is still open. The numbers are asked as soon as somebody wants, not only at the end. */
export const nextStep = (p: Pick<BeginPage, 'steps'>): BeginKey | null => p.steps.find((s) => !s.done)?.key ?? null;
export const minutesSay = (m: number | null): string => (m === null ? 'None yet' : m < 90 ? `${m} min` : m < 2880 ? `${Math.round(m / 60)} hours` : `${Math.round(m / 1440)} days`);
/** Of those who began, how many came so far. */
export const funnel = (n: OwnStartsPage['numbers']): { name: string; value: number }[] => [{ name: 'Asked to join', value: n.asked }, { name: 'Began alone', value: n.began }, { name: 'Sent the numbers', value: n.sent }, { name: 'Opened by us', value: n.opened }, { name: 'Said yes to the price', value: n.stays }];
export const freeSay = (left: number): string => (left === 0 ? 'Today is the last free day' : `${left} free ${left === 1 ? 'day' : 'days'} left`);
