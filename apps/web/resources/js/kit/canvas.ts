import { linesOf } from '@bwm/domain/posts';

export const ink = '#16203a';
export const head = (size: number) => `800 ${size}px "Gabarito Variable"`;
export const body = (size: number, bold = 500) => `${bold} ${size}px "Atkinson Hyperlegible Next Variable"`;
export interface Block { words: string; x: number; y: number; w: number; h: number; most: number; least?: number; font: (size: number) => string; colour: string; centre?: boolean; middle?: boolean; gap?: number }

/** Writes words as large as they fit into a box. Gives back where they end. */
export function write(c: CanvasRenderingContext2D, b: Block): number {
    const gap = b.gap ?? 1.08;
    let size = b.most;
    let lines: string[] = [];
    for (; ; size -= 2) {
        c.font = b.font(size);
        lines = linesOf(b.words, b.w, (s) => c.measureText(s).width);
        if (size <= (b.least ?? 28) || (lines.length * size * gap <= b.h && lines.every((l) => c.measureText(l).width <= b.w))) break;
    }
    c.fillStyle = b.colour;
    c.textBaseline = 'alphabetic';
    c.textAlign = b.centre ? 'center' : 'left';
    let y = b.y + size * 0.82 + (b.middle ? Math.max(0, (b.h - lines.length * size * gap) / 2) : 0);
    for (const l of lines) { c.fillText(l, b.centre ? b.x + b.w / 2 : b.x, y); y += size * gap; }
    c.textAlign = 'left';
    return y - size * 0.82;
}

export function pill(c: CanvasRenderingContext2D, words: string, x: number, y: number, size: number, back: string, colour: string): number {
    c.font = body(size, 700);
    const w = c.measureText(words).width + size * 1.5;
    c.fillStyle = back;
    c.beginPath(); c.roundRect(x, y, w, size * 2, size); c.fill();
    c.fillStyle = colour;
    c.textBaseline = 'alphabetic';
    c.fillText(words, x + size * 0.75, y + size * 1.35);
    return w;
}

/** Our logo with its name, or on its own. */
export function logo(c: CanvasRenderingContext2D, x: number, y: number, name?: string) {
    c.save();
    c.translate(x, y);
    c.scale(1.5, 1.5);
    c.shadowColor = 'rgb(22 32 58 / 0.35)';
    c.shadowBlur = 16;
    c.fillStyle = '#fff';
    c.beginPath(); c.roundRect(-4, -4, 52, 52, 16); c.fill();
    c.shadowColor = 'transparent';
    c.fillStyle = ink;
    c.fill(new Path2D('M22 0h9a13 13 0 0 1 13 13v18a13 13 0 0 1-13 13h-9z'));
    c.fill(new Path2D('M17 11h5v22h-5v-6h-7V17h7z'));
    c.fillStyle = '#fff';
    c.fill(new Path2D('M22 11h5v6h7v10h-7v6h-5z'));
    c.restore();
    if (!name) return;
    c.fillStyle = name;
    c.textBaseline = 'alphabetic';
    c.font = '700 30px "Gabarito Variable"';
    c.fillText('Black and White', x + 86, y + 28);
    c.fillText('Medicals', x + 86, y + 60);
}
