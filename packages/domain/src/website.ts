import book from '../website.json';

export interface SiteField { key: string; label: string; most: number; text: string }
export interface SiteSection { key: string; name: string; tone: string; words: SiteField[]; /** Always on the page. */ fixed?: boolean; /** Not shown until HQ switches it on. */ off?: boolean; note?: string; /** What the own picture is for. */ picture?: string }
/** What HQ changed. Everything else comes from website.json. */
export interface SiteContent { order: string[]; off: string[]; tones: Record<string, string>; words: Record<string, string>; pictures: Record<string, string> }
export interface SitePackage { key: string; title: string; for: string; gets: string[]; per: string; cents: number }
export interface SiteExtra { key: string; title: string; cents: number | null }

/** One page of the website. It shows its parts in this order, as long as HQ did not choose another one. */
export interface SitePage { key: string; path: string; /** In the editor and in the menu. */ name: string; /** In the tab of the browser and in search engines. */ title: string; /** In search engines and in the tab. */ search: string; about: string; /** Under our link in a chat. */ card: { title: string; text: string }; parts: string[] }
/** One piece of news, as the list shows it. */
export interface SiteNews { slug: string; title: string; text: string; topic: string; day: string; picture: string | null }

export const sitePages: SitePage[] = book.pages;
export const sitePage = (key: string): SitePage => sitePages.find((p) => p.key === key) ?? sitePages[0]!;
export const siteSections: SiteSection[] = book.sections;
export const siteTones: string[] = book.tones;

export const siteSection = (key: string): SiteSection => siteSections.find((s) => s.key === key)!;
/** One text of the page. An empty one of HQ stays empty. */
export const siteWord = (c: SiteContent, section: string, key: string): string => c.words[`${section}.${key}`] ?? siteSection(section).words.find((w) => w.key === key)?.text ?? '';
/** An empty list comes from PHP as [], and each list has a "join" of its own. So only what really stands there counts. */
export const siteTone = (c: SiteContent, section: string): string => (Object.hasOwn(c.tones, section) ? c.tones[section]! : siteSection(section).tone);

/** Parts of a page in the order of HQ, without the ones that are off. The first one is always first and the last one always last. */
export function sitePlan(c: SiteContent, page = 'home'): string[] {
    const all = sitePage(page).parts;
    const order = [...c.order.filter((k) => all.includes(k)), ...all.filter((k) => !c.order.includes(k))];
    const last = all.at(-1)!;
    return [all[0]!, ...order.filter((k) => k !== all[0] && k !== last), last].filter((k) => !c.off.includes(k) || siteSection(k).fixed);
}

/** Pairs like question1 and answer1. An empty first one is left out. */
export function sitePairs(c: SiteContent, section: string, first: string, second: string, most: number): { first: string; second: string }[] {
    return Array.from({ length: most }, (_, i) => ({ first: siteWord(c, section, `${first}${i + 1}`), second: siteWord(c, section, `${second}${i + 1}`) })).filter((p) => p.first.trim() !== '');
}

/** What a centre pays each month, for the counter on the page. */
export const siteTotal = (p: Pick<SitePackage, 'cents'>, units: number): number => p.cents * units;

/** The words of a piece of news: an empty line begins a new part, "## " a headline, and "- " a line of a list. */
export type NewsPart = { kind: 'head' | 'text'; words: string } | { kind: 'list'; lines: string[] };
export function newsParts(body: string): NewsPart[] {
    return body.replace(/\r/g, '').split(/\n\s*\n/).flatMap((block): NewsPart[] => {
        const out: NewsPart[] = [];
        for (const line of block.split('\n').map((l) => l.trim()).filter((l) => l !== '')) {
            const last = out.at(-1);
            if (line.startsWith('## ')) out.push({ kind: 'head', words: line.slice(3).trim() });
            else if (line.startsWith('- ')) { if (last?.kind === 'list') last.lines.push(line.slice(2).trim()); else out.push({ kind: 'list', lines: [line.slice(2).trim()] }); }
            else if (last?.kind === 'text') last.words += ` ${line}`;
            else out.push({ kind: 'text', words: line });
        }
        return out;
    });
}
/** About how long it takes to read, at 200 words a minute. */
export const newsMinutes = (body: string): number => Math.max(1, Math.round(body.split(/\s+/).filter((w) => w !== '').length / 200));
