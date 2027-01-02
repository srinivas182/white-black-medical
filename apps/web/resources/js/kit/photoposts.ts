import { cut, photos } from '@bwm/domain/photos';
import type { SharePost } from '@bwm/domain/posts';
import { body, head, ink, logo, pill, write } from './canvas';

type Box = [x: number, y: number, w: number, h: number];
type Words = Pick<SharePost, 'title' | 'text' | 'ask' | 'kind' | 'photo'>;
export const photoFile = (key: string, small = false) => `/site/photos/${small ? 'small/' : ''}${key}.webp`;
export const screenFile = (key: string) => `/site/${key}.webp`;

/** Deep colours under white words. */
const deep = ['#16203a', '#26369e', '#0a4350', '#0b5d42', '#7a1f4f', '#4c2a86', '#7c3410'];
/** Ground, petal and words of the posts with a round photo. */
const fresh: [string, string, string][] = [['#ffc53a', '#f0a400', ink], ['#ffd9ea', '#c02a72', ink], ['#d6f3e6', '#0b7450', ink], ['#3d55e0', '#26369e', '#ffffff'], ['#ffe1cc', '#e8702a', ink], ['#cdeff7', '#0e7c95', ink], ['#7447c9', '#4c2a86', '#ffffff']];

function fill(c: CanvasRenderingContext2D, img: HTMLImageElement, at: [number, number], [x, y, w, h]: Box, r: number | number[] = 0, to?: [number, number]) {
    const p = cut([img.naturalWidth, img.naturalHeight], [w, h], at, to);
    c.save();
    c.beginPath(); c.roundRect(x, y, w, h, r); c.clip();
    c.drawImage(img, p.x, p.y, p.w, p.h, x, y, w, h);
    c.restore();
}
function plate(c: CanvasRenderingContext2D, [x, y, w, h]: Box, r: number | number[], colour: string, shade = false) {
    c.save();
    if (shade) { c.shadowColor = 'rgb(22 32 58 / 0.3)'; c.shadowBlur = 50; c.shadowOffsetY = 20; }
    c.fillStyle = colour;
    c.beginPath(); c.roundRect(x, y, w, h, r); c.fill();
    c.restore();
}
const round = (c: CanvasRenderingContext2D, x: number, y: number, r: number, colour: string) => { c.fillStyle = colour; c.beginPath(); c.arc(x, y, r, 0, Math.PI * 2); c.fill(); };

/** Puts the words of a post on a real photo. Neighbours in the list look different. */
export function drawPhoto(c: CanvasRenderingContext2D, post: Words, img: HTMLImageElement, screen: HTMLImageElement | null, address: string, shape: 'post' | 'status' | 'link', w: number, h: number, no: number) {
    const at = photos[post.photo ?? '']?.at ?? [0.5, 0.3];
    const edge = 64;
    const tone = deep[no % deep.length]!;
    const [ground, petal, words] = fresh[no % fresh.length]!;
    c.fillStyle = ground;
    c.fillRect(0, 0, w, h);

    if (shape === 'link') {
        round(c, 690, -50, 200, petal);
        fill(c, img, at, [w - 520, 0, 520, h], [0, 0, 0, 260], [0.5, 0.4]);
        logo(c, 60, 48, words);
        const y = write(c, { words: post.title, x: 60, y: 168, w: 590, h: 280, most: 78, font: head, colour: words });
        write(c, { words: post.ask, x: 60, y: Math.max(y + 24, 470), w: 560, h: 100, most: 32, font: body, colour: words, gap: 1.25 });
        return;
    }

    // A status is higher. The phone covers its first and its last part with its own signs.
    const status = shape === 'status';
    const top = status ? 250 : 60;
    const foot = status ? h - 200 : h - 60;
    const sign = (x: number, back: string, colour: string) => { if (address) pill(c, address, x, foot - 62, 31, back, colour); };

    if (post.kind === 'solution') {
        const line = status ? 1080 : 800;
        fill(c, img, at, [0, 0, w, line + 90], 0, [0.56, status ? 0.42 : 0.34]);
        plate(c, [0, line, w, h - line + 80], [70, 70, 0, 0], tone);
        logo(c, edge, top);
        const tall = screen !== null && screen.naturalHeight > screen.naturalWidth;
        if (screen && tall) {
            const [sw, sx, sy] = [300, w - 300 - edge + 8, line - 170];
            plate(c, [sx - 12, sy - 12, sw + 24, h], 46, ink, true);
            c.save(); c.beginPath(); c.roundRect(sx, sy, sw, h, [36, 36, 0, 0]); c.clip();
            c.fillStyle = '#fff'; c.fillRect(sx, sy, sw, h);
            c.drawImage(screen, sx, sy + 16, sw, (sw * screen.naturalHeight) / screen.naturalWidth);
            c.restore();
        } else if (screen) {
            const [sw, sx, sy] = [600, w - 490, line - 120];
            const sh = Math.min(330, (sw * screen.naturalHeight) / screen.naturalWidth);
            plate(c, [sx - 10, sy - 10, sw + 20, sh + 20], 30, ink, true);
            c.save(); c.beginPath(); c.roundRect(sx, sy, sw, sh, 22); c.clip();
            c.drawImage(screen, sx, sy, sw, (sw * screen.naturalHeight) / screen.naturalWidth);
            c.restore();
        }
        const wide = screen ? (tall ? 560 : 500) : 720;
        const high = 230;
        plate(c, [edge - 8, line - high + 20, wide, high], [44, 44, 44, 10], '#ffffff', true);
        write(c, { words: post.title, x: edge + 28, y: line - high + 46, w: wide - 72, h: high - 52, most: 62, least: 34, font: head, colour: ink, middle: true });
        const y = line + (screen && !tall ? 244 : 64);
        write(c, { words: post.text, x: edge, y, w: tall ? 590 : w - edge * 2, h: foot - 96 - y, most: 48, least: 30, font: (s) => body(s, 600), colour: '#ffffff', gap: 1.26 });
        sign(edge - 8, '#ffffff', ink);
        return;
    }

    const kind = no % 4;
    if (kind === 0) {
        fill(c, img, at, [0, 0, w, h], 0, [0.5, 0.3]);
        const g = c.createLinearGradient(0, 0, 0, h);
        for (const [stop, strength] of [[0, '80'], [0.17, '00'], [0.42, '00'], [0.66, 'e6'], [0.9, 'ff']] as const) g.addColorStop(stop, `${stop < 0.4 ? '#0d152b' : tone}${strength}`);
        c.fillStyle = g;
        c.fillRect(0, 0, w, h);
        logo(c, edge, top, '#ffffff');
        const a = status ? 1150 : 800;
        const y = write(c, { words: post.title, x: edge, y: a, w: w - edge * 2, h: foot - 190 - a, most: 100, font: head, colour: '#ffffff' });
        write(c, { words: post.ask, x: edge, y: y + 26, w: w - edge * 2, h: 90, most: 40, font: body, colour: '#ffffff', gap: 1.25 });
        sign(edge - 8, '#ffffff', ink);
    } else if (kind === 2) {
        const card = status ? 620 : 540;
        fill(c, img, at, [0, 0, w, h - card + 140], 0, [0.5, 0.38]);
        c.fillStyle = petal;
        c.fillRect(0, h - card + 120, w, card);
        logo(c, edge, top);
        const y = h - card - (status ? 170 : 24);
        plate(c, [44, y, w - 88, card - 136], 56, '#ffffff', true);
        plate(c, [44 + 52, y + 50, 90, 14], 7, petal);
        const end = write(c, { words: post.title, x: 96, y: y + 92, w: w - 192, h: card - 330, most: 88, font: head, colour: ink });
        write(c, { words: post.ask, x: 96, y: end + 22, w: w - 192, h: 90, most: 38, font: body, colour: '#4b5570', gap: 1.25 });
        sign(44, '#ffffff', ink);
    } else {
        const left = kind === 3;
        const size = status ? 1000 : 790;
        round(c, left ? 860 : 220, 150, 330, petal);
        fill(c, img, at, [left ? 0 : w - 830, 0, 830, size], left ? [0, 0, 415, 0] : [0, 0, 0, 415], [left ? 0.44 : 0.56, status ? 0.44 : 0.4]);
        logo(c, left ? w - 66 - edge : edge, top);
        const a = size + 44;
        const y = write(c, { words: post.title, x: edge, y: a, w: w - edge * 2, h: foot - 190 - a, most: 100, font: head, colour: words });
        write(c, { words: post.ask, x: edge, y: y + 22, w: w - edge * 2, h: 90, most: 40, font: body, colour: words, gap: 1.25 });
        sign(edge - 8, words === ink ? ink : '#ffffff', words === ink ? '#ffffff' : ink);
    }
}
