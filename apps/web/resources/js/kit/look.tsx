import { ownColours } from '@bwm/design';
import type { CSSProperties } from 'react';

/** What a centre chose for itself. Null: the standard look. */
export interface OwnLook { colour: string | null; logo: string | null }

/** Puts the colour of the centre over the colour of the page. Everything below that uses "k" follows. */
export function ownStyle(colour: string | null | undefined): CSSProperties | undefined {
    if (!colour) return undefined;
    const c = ownColours(colour);
    return { '--k': c.base, '--k-light': c.light, '--k-tint': c.tint, '--k-ink': c.ink, '--mix-a': c.tint, '--mix-b': c.soft } as CSSProperties;
}

/** Always on white, because a logo is made for paper. The name stands next to it as text, so the picture itself says nothing. */
export function OwnLogo({ logo, className = 'h-12 max-w-44' }: { logo: string | null | undefined; className?: string }) {
    return logo ? <span className={`inline-flex shrink-0 items-center justify-center overflow-hidden rounded-xl bg-white p-1 ${className}`}><img src={logo} alt="" className="block max-h-full max-w-full object-contain" /></span> : null;
}
