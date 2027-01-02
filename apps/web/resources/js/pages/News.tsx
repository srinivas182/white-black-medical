import { sitePage, type SiteContent, type SiteNews } from '@bwm/domain/website';
import { Head } from '@inertiajs/react';
import { SiteFoot, SiteFrame } from '@/site/Frame';
import { NewsCard } from '@/site/News';
import { SiteEnd, SiteTop } from '@/site/Site';

interface Props { content: SiteContent; inside: boolean; pieces: SiteNews[]; topic: string | null; topics: string[]; at: number; last: number }

export default function News({ content, inside, pieces, topic, topics, at, last }: Props) {
    const page = sitePage('news');
    const to = (t: string | null, n = 1) => { const q = new URLSearchParams({ ...(t ? { topic: t } : {}), ...(n > 1 ? { page: String(n) } : {}) }).toString(); return `/news${q ? `?${q}` : ''}`; };
    return (
        <SiteFrame>
            <Head title={`${page.search} | Black and White Medicals`}><meta head-key="about" name="description" content={page.about} /></Head>
            <SiteTop content={content} section="top-news" here="news" inside={inside} />
            <main>
                <section data-tone="white" className="sec"><div className="w">
                    {topics.length > 1 && <nav className="topics" aria-label="Topics">{[null, ...topics].map((t) => <a key={t ?? ''} href={to(t)} aria-current={t === topic ? 'page' : undefined}>{t ?? 'All'}</a>)}</nav>}
                    {pieces.length === 0 ? <p className="lead">Nothing here yet. The first piece comes soon.</p> : <div className="ncs">{pieces.map((p, i) => <NewsCard key={p.slug} piece={p} first={i === 0 && at === 1} />)}</div>}
                    {last > 1 && <nav className="cta" aria-label="Pages">{at > 1 && <a className="btn ring" href={to(topic, at - 1)}>Newer</a>}{at < last && <a className="btn ring" href={to(topic, at + 1)}>Older</a>}</nav>}
                </div></section>
                <SiteEnd content={content} packages="/prices" />
            </main>
            <SiteFoot />
        </SiteFrame>
    );
}
