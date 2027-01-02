import book from '../share-library.json';

export type PostKind = 'challenge' | 'solution' | 'tips';
export interface SharePost { key: string; for: string; kind: PostKind; title: string; text: string; ask: string; tag: string; /** Who is drawn. */ look: string; /** What is drawn, the first one large. */ things: string[]; /** Three lines, only for tips. */ tips?: string[]; /** Key of a real photo. Without one it is drawn. */ photo?: string; /** Which of our screens lies on the photo. */ screen?: string }
/** What a post says between the headline and the question. */
export const middle = (p: Pick<SharePost, 'text' | 'tips'>): string => (p.tips?.length ? p.tips.map((t, i) => `${i + 1}. ${t}`).join('\n') : p.text);
export interface ShareKind { key: string; title: string; page: string; tags: string[] }
export interface ShareBest { key: string; title: string; views: number; people: number }
export const shareKinds: ShareKind[] = book.kinds;
export const sharePosts = book.posts as SharePost[];
export type Way = 'share' | 'whatsapp' | 'facebook' | 'linkedin' | 'x' | 'email' | 'sms' | 'status' | 'instagram' | 'tiktok' | 'link';

/** The link of the agent, with a mark for the place where it stands and for the post. So each post shows how it works. */
export const wayLink = (link: string, way: Way, post: Pick<SharePost, 'key'>, page: string): string => `${link}?w=${way}&p=${post.key}${page === 'home' ? '' : `&to=${page}`}`;
export const tagsOf = (post: SharePost, kind: ShareKind): string => [...new Set([post.tag, ...kind.tags])].join(' ');
/** What stands under a picture, or in a message. */
export const caption = (post: SharePost, kind: ShareKind, link: string): string => `${post.title}\n\n${middle(post)}\n\n${post.ask}\n\n${link}\n\n${tagsOf(post, kind)}`;

/** An address that opens the other program with the words in it. Null: that program takes words only by hand. */
export function shareAddress(way: Way, post: SharePost, kind: ShareKind, link: string): string | null {
    const url = wayLink(link, way, post, kind.page);
    const e = encodeURIComponent;
    switch (way) {
        case 'whatsapp': return `https://wa.me/?text=${e(`*${post.title}*\n\n${middle(post)}\n\n${post.ask}\n\n${url}`)}`;
        // Facebook makes the post out of the link: our picture, headline and words stand in its card. The words and the hashtag go along, in case it takes them.
        case 'facebook': return `https://www.facebook.com/sharer/sharer.php?u=${e(url)}&quote=${e(`${post.title}\n\n${middle(post)}\n\n${post.ask}`)}&hashtag=${e(post.tag)}`;
        // Opens the own wall with the whole post in it.
        case 'linkedin': return `https://www.linkedin.com/feed/?shareActive=true&text=${e(caption(post, kind, url))}`;
        case 'x': return `https://twitter.com/intent/tweet?text=${e(`${post.title}\n\n${post.ask}\n\n${tagsOf(post, kind)}\n\n`)}&url=${e(url)}`;
        case 'email': return `mailto:?subject=${e(post.title)}&body=${e(`${middle(post)}\n\n${post.ask}\n\n${url}`)}`;
        case 'sms': return `sms:?&body=${e(`${post.title} ${post.ask} ${url}`)}`;
        default: return null;
    }
}
/** Facebook may leave the line above the card empty. So the words are copied too. */
export const pastes = (way: Way): boolean => way === 'facebook';

/** Breaks words into lines that fit, as measured by whoever draws them. */
export function linesOf(words: string, width: number, measure: (s: string) => number): string[] {
    const out: string[] = [];
    for (const word of words.split(/\s+/)) {
        const last = out.at(-1);
        if (last !== undefined && measure(`${last} ${word}`) <= width) out[out.length - 1] = `${last} ${word}`;
        else out.push(word);
    }
    return out;
}

export const postKinds: Record<PostKind, string> = { challenge: 'Challenges', solution: 'Solutions', tips: 'Tips' };
