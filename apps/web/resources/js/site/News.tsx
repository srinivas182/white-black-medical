import { newsParts, type SiteNews } from '@bwm/domain/website';
import { ArrowRight } from 'lucide-react';
import { longDay } from './day';

const looks: [RegExp, string][] = [[/front desk/, 'green'], [/doctors/, 'sun'], [/owners/, 'indigo'], [/laborator/, 'teal'], [/hospitals/, 'purple'], [/patients/, 'pink'], [/Machines/, 'orange']];
export const newsTone = (topic: string) => looks.find(([r]) => r.test(topic))?.[1] ?? 'night';

/** One piece in a list. The topic gives the colour, or an own picture stands there. */
export function NewsCard({ piece, first }: { piece: SiteNews; first?: boolean }) {
    return (
        <a className={`nc ${first ? 'first' : ''}`} href={`/news/${piece.slug}`}>
            <span className="face" data-tone={newsTone(piece.topic)}>{piece.picture ? <img src={`/website/picture/${piece.picture}`} alt="" loading="lazy" /> : <span aria-hidden>{piece.topic}</span>}</span>
            <span className="tx"><span className="tp">{piece.topic}, {longDay(piece.day)}</span><b>{piece.title}</b><span>{piece.text}</span><span className="go">Read it<ArrowRight size={20} aria-hidden /></span></span>
        </a>
    );
}

/** Never as code: each line is a text. */
export function NewsBody({ body }: { body: string }) {
    return <div className="body">{newsParts(body).map((p, i) => p.kind === 'head' ? <h2 key={i}>{p.words}</h2> : p.kind === 'list' ? <ul key={i}>{p.lines.map((l, j) => <li key={j}>{l}</li>)}</ul> : <p key={i}>{p.words}</p>)}</div>;
}
