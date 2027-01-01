import book from '../website.json';

export interface SiteField { key: string; label: string; most: number; text: string }
export interface SiteSection { key: string; name: string; tone: string; words: SiteField[]; /** Always on the page. */ fixed?: boolean; /** Not shown until HQ switches it on. */ off?: boolean; note?: string; /** What the own picture is for. */ picture?: string }
/** What HQ changed. Everything else comes from website.json. */
export interface SiteContent { order: string[]; off: string[]; tones: Record<string, string>; words: Record<string, string>; pictures: Record<string, string> }
export interface SitePackage { key: string; title: string; for: string; gets: string[]; per: string; cents: number }
export interface SiteExtra { key: string; title: string; cents: number | null }

export const siteSections: SiteSection[] = book.sections;
export const siteTones: string[] = book.tones;

export const siteSection = (key: string): SiteSection => siteSections.find((s) => s.key === key)!;
/** One text of the page. An empty one of HQ stays empty. */
export const siteWord = (c: SiteContent, section: string, key: string): string => c.words[`${section}.${key}`] ?? siteSection(section).words.find((w) => w.key === key)?.text ?? '';
/** An empty list comes from PHP as [], and each list has a "join" of its own. So only what really stands there counts. */
export const siteTone = (c: SiteContent, section: string): string => (Object.hasOwn(c.tones, section) ? c.tones[section]! : siteSection(section).tone);

/** Sections in the order of HQ, without the ones that are off. Start is always first and Join always last. */
export function sitePlan(c: SiteContent): string[] {
    const all = siteSections.map((s) => s.key);
    const order = [...c.order.filter((k) => all.includes(k)), ...all.filter((k) => !c.order.includes(k))];
    const middle = order.filter((k) => k !== 'start' && k !== 'join');
    return ['start', ...middle, 'join'].filter((k) => !c.off.includes(k) || siteSection(k).fixed);
}

/** Pairs like question1 and answer1. An empty first one is left out. */
export function sitePairs(c: SiteContent, section: string, first: string, second: string, most: number): { first: string; second: string }[] {
    return Array.from({ length: most }, (_, i) => ({ first: siteWord(c, section, `${first}${i + 1}`), second: siteWord(c, section, `${second}${i + 1}`) })).filter((p) => p.first.trim() !== '');
}

/** What a centre pays each month, for the counter on the page. */
export const siteTotal = (p: Pick<SitePackage, 'cents'>, units: number): number => p.cents * units;
