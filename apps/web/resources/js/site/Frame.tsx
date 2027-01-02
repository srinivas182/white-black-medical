import { sitePages } from '@bwm/domain/website';
import { ChevronDown, Menu, X } from 'lucide-react';
import { usePage } from '@inertiajs/react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { SiteAsk } from './Ask';
import './tones';
import '../../css/site.css';

export const SiteLogo = () => <svg width="44" height="44" viewBox="-2 -2 48 48" aria-hidden><rect x="-2" y="-2" width="48" height="48" rx="15" fill="#fff" /><path d="M22 0h9a13 13 0 0 1 13 13v18a13 13 0 0 1-13 13h-9z" fill="#16203a" /><path d="M17 11h5v22h-5v-6h-7V17h7z" fill="#16203a" /><path d="M22 11h5v6h7v10h-7v6h-5z" fill="#fff" /></svg>;
const places = sitePages.filter((p) => p.path.startsWith('/for/'));
const loose = sitePages.filter((p) => ['prices', 'switch', 'safety', 'news'].includes(p.key));

/** Only while HQ has agents. */
function Agents() {
    return usePage<{ agents?: boolean }>().props.agents ? <a href="/agents">Become an agent</a> : null;
}

/** The way through the website. It stands on the colour of the first part. */
export function SiteNav({ here, inside }: { here: string; inside?: boolean }) {
    const [open, setOpen] = useState(false);
    const fold = useRef<HTMLDetailsElement>(null);
    const sheet = useRef<HTMLDialogElement>(null);
    useEffect(() => {
        // Whoever taps beside the list, or presses Escape, wants it closed.
        const away = (e: Event) => { const box = fold.current; if (box?.open && (e instanceof KeyboardEvent ? e.key === 'Escape' : !box.contains(e.target as Node))) { box.open = false; if (e instanceof KeyboardEvent) box.querySelector('summary')?.focus(); } };
        document.addEventListener('pointerdown', away);
        document.addEventListener('keydown', away);
        return () => { document.removeEventListener('pointerdown', away); document.removeEventListener('keydown', away); };
    }, []);
    useEffect(() => { if (open) sheet.current?.showModal(); else sheet.current?.close(); }, [open]);
    const way = (p: (typeof sitePages)[number], far = '') => <a key={p.key} className={far} href={p.path} aria-current={p.key === here ? 'page' : undefined}>{p.name}</a>;
    return (
        <nav className="nav" aria-label="Main">
            <a className="brand" href="/" style={{ textDecoration: 'none' }}><SiteLogo /><span>Black and White<br />Medicals</span></a>
            <details className="fold far" ref={fold}><summary>Who it is for<ChevronDown size={20} aria-hidden /></summary><div>{places.map((p) => way(p))}</div></details>
            {loose.map((p) => way(p, 'far'))}
            {inside ? <a className="btn ink" href="/start">Go to my place</a> : <><a className="near" href="/sign-in">Sign in</a><a className="btn ink" href="/join">Join</a></>}
            <button type="button" className="more" aria-label="All pages" aria-expanded={open} onClick={() => setOpen(true)}><Menu size={28} aria-hidden /></button>
            <dialog ref={sheet} className="sheetmenu" aria-label="All pages" onClose={() => setOpen(false)}>{open && <><div className="row"><span className="brand"><SiteLogo /></span><button type="button" aria-label="Close" onClick={() => setOpen(false)}><X size={28} aria-hidden /></button></div>{way(sitePages[0]!)}<p>Who it is for</p>{places.map((p) => way(p))}<p>More</p>{loose.map((p) => way(p))}<Agents />{!inside && <a href="/sign-in">Sign in</a>}</>}</dialog>
        </nav>
    );
}

export function SiteFoot() {
    return (
        <footer className="ft"><div className="w">
            <span className="brand"><SiteLogo /><span>Black and White Medicals</span></span>
            <div><b>Who it is for</b>{places.map((p) => <a key={p.key} href={p.path}>{p.name.replace('For ', '').replace(/^./, (c) => c.toUpperCase())}</a>)}</div>
            <div><b>About it</b>{loose.map((p) => <a key={p.key} href={p.path}>{p.name}</a>)}<Agents /></div>
            <div><b>Help</b><a href="/sign-in">Sign in</a><a href="/join">Join</a><a href="/support">Support</a><a href="/privacy">Privacy</a></div>
        </div></footer>
    );
}

/** In the editor of HQ nothing leads away. */
export function SiteFrame({ still, children }: { still?: boolean; children: ReactNode }) {
    return <div className="site-box" id="top" onClickCapture={still ? (e) => { if ((e.target as HTMLElement).closest('a')) e.preventDefault(); } : undefined}><div className="site">{children}</div>{!still && <SiteAsk />}</div>;
}
