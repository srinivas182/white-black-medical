import { newsMinutes, sitePage, type SiteContent, type SiteNews } from '@bwm/domain/website';
import { Head } from '@inertiajs/react';
import { Check, Link2, Mail, MessageCircle } from 'lucide-react';
import { useState } from 'react';
import { longDay } from '@/site/day';
import { SiteFoot, SiteFrame, SiteNav } from '@/site/Frame';
import { NewsBody, NewsCard, newsTone } from '@/site/News';
import { SiteEnd } from '@/site/Site';

interface Props { content: SiteContent; inside: boolean; piece: SiteNews & { body: string; page: string }; others: SiteNews[]; address: string }

export default function NewsPiece({ content, inside, piece, others, address }: Props) {
    const [copied, setCopied] = useState(false);
    const copy = async () => { try { await navigator.clipboard.writeText(address); setCopied(true); setTimeout(() => setCopied(false), 3000); } catch { window.prompt('Copy this address', address); } };
    const to = sitePage(piece.page);
    return (
        <SiteFrame>
            <Head title={`${piece.title} | Black and White Medicals`}><meta head-key="about" name="description" content={piece.text} /></Head>
            <header><section data-tone={newsTone(piece.topic)} className="top"><div className="w">
                <SiteNav here="news" inside={inside} />
                <div className="tg plain"><div><p className="was">{piece.topic}, {longDay(piece.day)}. {newsMinutes(piece.body)} min to read</p><h1 className="long">{piece.title}</h1><p className="lead">{piece.text}</p></div></div>
            </div></section></header>
            <main>
                <article data-tone="white" className="sec"><div className="w read">
                    <div>{piece.picture && <img className="own" src={`/website/picture/${piece.picture}`} alt="" />}<NewsBody body={piece.body} /><p className="cta"><a className="btn ink" href={to.path}>{to.key === 'home' ? 'See how it works' : to.path.startsWith('/for/') ? `What we do ${to.name.replace('For', 'for')}` : to.name}</a></p></div>
                    <aside aria-label="Share it"><b>Share it</b><a href={`https://wa.me/?text=${encodeURIComponent(`${piece.title} ${address}`)}`} target="_blank" rel="noreferrer"><MessageCircle size={22} aria-hidden />WhatsApp</a><a href={`mailto:?subject=${encodeURIComponent(piece.title)}&body=${encodeURIComponent(`${piece.text}\n\n${address}`)}`}><Mail size={22} aria-hidden />Email</a><button type="button" onClick={copy}>{copied ? <Check size={22} aria-hidden /> : <Link2 size={22} aria-hidden />}<span aria-live="polite">{copied ? 'Copied' : 'Copy the link'}</span></button></aside>
                </div></article>
                {others.length > 0 && <section data-tone="rose" className="sec"><div className="w"><h2>Read on</h2><div className="ncs">{others.map((n) => <NewsCard key={n.slug} piece={n} />)}</div></div></section>}
                <SiteEnd content={content} packages="/prices" />
            </main>
            <SiteFoot />
        </SiteFrame>
    );
}
