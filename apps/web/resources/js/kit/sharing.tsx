import { caption, linesOf, middle, pastes, shareAddress, tagsOf, wayLink, type ShareKind, type SharePost, type Way } from '@bwm/domain/posts';
import { AtSign, BriefcaseBusiness, Copy, Download, Mail, MessageCircle, MessageSquareText, Send, Share2, X, type LucideIcon } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { at, backs, colours, person, props, type Look, type Mood } from './scenes';
import { Button } from './ui';

export type Shape = 'post' | 'status' | 'link';
const sizes: Record<Shape, [number, number]> = { post: [1080, 1350], status: [1080, 1920], link: [1200, 630] };
const ink = '#16203a';

export type Drawn = Pick<SharePost, 'key' | 'title' | 'text' | 'ask' | 'kind' | 'look' | 'things'> & { tips?: string[] };
/** The same post always gets the same colours and the same people, and its neighbour gets others. */
const mark = (key: string): number => { const [, , no] = /^(.*?)-(?:hq-)?(\d+)$/.exec(key) ?? []; const kind = [...key.replace(/-?\d+$/, '')].reduce((a, c) => a + c.charCodeAt(0), 0); return kind * 3 + Number(no ?? 0); };
export const toneOf = (key: string) => colours[(mark(key) * 5) % colours.length]!;

const head = (size: number) => `800 ${size}px "Gabarito Variable"`;
const body = (size: number, bold = 500) => `${bold} ${size}px "Atkinson Hyperlegible Next Variable"`;
interface Block { words: string; x: number; y: number; w: number; h: number; most: number; least?: number; font: (size: number) => string; colour: string; centre?: boolean; middle?: boolean; gap?: number }

/** Writes words as large as they fit into a box. Gives back where they end. */
function write(c: CanvasRenderingContext2D, b: Block): number {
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

function pill(c: CanvasRenderingContext2D, words: string, x: number, y: number, size: number, back: string, colour: string): number {
    c.font = body(size, 700);
    const w = c.measureText(words).width + size * 1.5;
    c.fillStyle = back;
    c.beginPath(); c.roundRect(x, y, w, size * 2, size); c.fill();
    c.fillStyle = colour;
    c.textBaseline = 'alphabetic';
    c.fillText(words, x + size * 0.75, y + size * 1.35);
    return w;
}

const moods: Mood[] = ['worried', 'wow', 'tired'];
/** Most things are 300 high. These are higher, so they become a little smaller. */
const tall: Record<string, number> = { cabinet: 400, door: 390, lift: 380, phone: 350, ticket: 350, xray: 340, checklist: 335, bill: 325, board: 320, chart: 320, camera: 320, scan: 320, monitor: 320, spread: 320 };
const put = (name: string, x: number, y: number, s: number, c: string, turn = 0) => at(x, y, s * Math.min(1, 300 / (tall[name] ?? 300)) , props[name]?.(c) ?? props.heart!(c), turn);
const plate = (x: number, y: number, w: number, h: number, r: number, f: string, o = 1) => `<rect x="${x}" y="${y}" width="${w}" height="${h}" rx="${r}" fill="${f}" opacity="${o}"/>`;

/** What is drawn, and where the words go. Challenges show the trouble, solutions show before and after, tips can be used at once. */
function plan(post: Drawn, w: number, h: number, shape: Shape): { art: string; words: Block[]; pills: { words: string; x: number; y: number; back: string; colour: string }[]; brand: string; /** What is under the address. */ dark?: boolean } {
    const m = mark(post.key);
    const tone = toneOf(post.key);
    const [a, b, d, text, accent] = tone;
    const first = post.things[0] ?? 'heart';
    const second = post.things[1];
    const who = (mood: Mood, hold?: string): string => person({ look: post.look as Look, mood, seed: m * 3 + (m >> 3), cloth: accent === ink ? '#3d55e0' : accent, hold });
    const light = text !== '#ffffff';
    const top = shape === 'status' ? 380 : shape === 'link' ? 150 : 190;
    const foot = shape === 'status' ? h - 300 : shape === 'link' ? h - 40 : h - 130;
    const edge = shape === 'link' ? 60 : 80;
    const back = backs[(m * 3 + (post.kind === 'tips' ? 2 : 0)) % backs.length]!([a, b, d], w, h);
    const base = { back, brand: text, dark: !light };

    if (shape === 'link') return { art: back + put(first, w * 0.66, h - 30, 0.9, accent) + at(w * 0.86, h, 0.78, who('glad')), pills: [], brand: text, words: [{ words: post.title, x: edge, y: top, w: w * 0.5, h: 270, most: 84, font: head, colour: text }, { words: post.ask, x: edge, y: 480, w: w * 0.46, h: 90, most: 32, font: body, colour: text }] };

    if (post.kind === 'solution') {
        const cut = top + (foot - top) * 0.44;
        const sad = '#dde2ee';
        return m % 2 === 0
            ? { pills: [{ words: 'Today', x: edge, y: top - 10, back: ink, colour: '#fff' }, { words: 'With us', x: edge, y: cut + 50, back: accent, colour: accent === '#ffc53d' || accent === '#ff9550' ? ink : '#fff' }], brand: ink,
                art: plate(0, 0, w, h, 0, sad) + `<g opacity=".8">${put(first, w * 0.79, cut - 30, 1.08, '#9aa6c0', -4)}</g>` + `<path d="M0 ${cut + 30}L${w} ${cut - 60}V${h}H0z" fill="${a}"/><path d="M0 ${h * 0.9}L${w} ${h * 0.72}V${h}H0z" fill="${b}"/>` + at(w * 0.76, h + 10, 0.98, who('glad')) + (second ? put(second, w * 0.38, foot + 20, 0.86, accent) : ''),
                words: [{ words: post.title, x: edge, y: top + 76, w: w * 0.5, h: cut - top - 130, most: 74, font: head, colour: ink }, { words: post.text, x: edge, y: cut + 138, w: w * 0.5, h: foot - cut - 400, most: 46, font: body, colour: text, gap: 1.25 }] }
            : { ...base, pills: [{ words: 'Today', x: edge + 36, y: top + 24, back: '#c22f45', colour: '#fff' }, { words: 'With us', x: edge + 36, y: cut + 76, back: '#0b7450', colour: '#fff' }],
                art: back + `<g transform="rotate(-2 ${w / 2} ${top + 160})">${plate(edge, top, w - edge * 2 - 60, cut - top + 20, 36, '#eceff6')}</g>` + `<g opacity=".85">${put(first, w * 0.74, cut - 14, 0.84, '#9aa6c0')}</g>` + plate(edge, cut + 52, w * 0.58, 400, 36, '#0b1226', 0.14) + plate(edge, cut + 40, w * 0.58, 400, 36, '#ffffff') + at(w * 0.79, h + 10, 0.98, who('glad')) + (second ? put(second, w * 0.5, foot + 30, 0.62, accent) : ''),
                words: [{ words: post.title, x: edge + 36, y: top + 96, w: w * 0.5, h: cut - top - 120, most: 62, font: head, colour: '#3a466b' }, { words: post.text, x: edge + 36, y: cut + 158, w: w * 0.58 - 72, h: 250, most: 46, font: body, colour: ink, gap: 1.22 }] };
    }

    if (post.kind === 'tips') {
        const lines = post.tips ?? [];
        const t = 250;
        const row = Math.min(170, (foot - top - t - 190) / 3);
        const wide = m % 3 === 1;
        const rows = lines.map((_, i) => plate(edge, top + t + i * (row + 16), w - edge * 2 - (wide ? 0 : 0), row, 30, light ? '#ffffff' : '#ffffff', 1) + `<circle cx="${edge + 76}" cy="${top + t + i * (row + 16) + row / 2}" r="42" fill="${[accent, d === accent ? b : d, accent][i]}"/>`).join('');
        const y = top + t + 3 * (row + 16);
        const dark = (i: number) => (['#ffc53d', '#ff9550', '#f673b0', '#38c08d', '#3dbcd8', '#9fb0ff', '#a57ff0', '#ffd1a8', '#6f86ff'].includes([accent, d === accent ? b : d, accent][i]!) ? ink : '#ffffff');
        return { ...base, pills: [], art: back + (m % 2 ? at(w * 0.76, h + 30, 0.76, who(m % 4 === 1 ? 'glad' : 'calm', first)) : put(first, w * 0.78, foot + 60, Math.min(1.25, (foot + 40 - y) / 250 + 0.25), accent)) + rows,
            words: [{ words: post.title, x: edge, y: top - 6, w: w - edge * 2, h: t - 30, most: 96, font: head, colour: text, middle: true }, ...lines.flatMap((l, i): Block[] => [{ words: String(i + 1), x: edge + 46, y: top + t + i * (row + 16) + row / 2 - 30, w: 60, h: 60, most: 54, font: head, colour: dark(i), centre: true }, { words: l, x: edge + 146, y: top + t + i * (row + 16) + 14, w: w - edge * 2 - 180, h: row - 28, most: 46, font: (s) => body(s, 600), colour: ink, middle: true, gap: 1.15 }])] };
    }

    const mood = moods[m % 3]!;
    switch (m % 4) {
        case 0: return { ...base, pills: [], art: back + put(first, w * 0.26, foot + 10, 1.28, accent) + at(w * 0.72, h + 10, 1.06, who(mood)), words: [{ words: post.title, x: edge, y: top, w: w - edge * 2, h: (foot - top) * 0.34, most: 112, font: head, colour: text }, { words: post.ask, x: edge, y: top + (foot - top) * 0.36, w: w * 0.44, h: 150, most: 40, font: body, colour: text, gap: 1.25 }] };
        case 1: {
            const deep = (foot - top) * 0.4;
            return { ...base, pills: [], art: back + `<path d="M${edge + 46} ${top - 20}H${w - edge - 46}a46 46 0 0 1 46 46V${top + deep - 46}a46 46 0 0 1 -46 46H${w * 0.5}l-${96} 96l10 -96H${edge + 46}a46 46 0 0 1 -46 -46V${top + 26}a46 46 0 0 1 46 -46z" fill="#fff"/>` + at(w * 0.34, h + 10, 1, who(mood)) + put(first, w * 0.78, foot + 10, 1.12, accent, 3),
                words: [{ words: post.title, x: edge + 50, y: top + 6, w: w - edge * 2 - 100, h: deep * 0.66, most: 92, font: head, colour: ink, middle: true }, { words: post.ask, x: edge + 50, y: top + deep * 0.74, w: w - edge * 2 - 100, h: deep * 0.18, most: 38, font: body, colour: '#56607a' }] };
        }
        case 2: return { ...base, pills: [], art: back + put(first, w * (second ? 0.44 : 0.5), foot + 20, second ? 1.72 : 1.95, accent) + (second ? put(second, w * 0.82, foot + 40, 0.92, d, 5) : ''), words: [{ words: post.title, x: edge, y: top, w: w - edge * 2, h: (foot - top) * 0.32, most: 104, font: head, colour: text, centre: true }, { words: post.ask, x: edge, y: top + (foot - top) * 0.35, w: w - edge * 2, h: 60, most: 40, font: body, colour: text, centre: true }] };
        default: {
            const y = top + (foot - top) * 0.5;
            return { brand: text, dark: light, pills: [], art: back + at(w * 0.7, y + 60, 0.86, who(mood)) + put(first, w * 0.27, y + 20, 1.16, accent, -3) + `<path d="M0 ${y + 50}a46 46 0 0 1 46 -46H${w - 46}a46 46 0 0 1 46 46V${h}H0z" fill="${light ? ink : '#ffffff'}"/>`,
                words: [{ words: post.title, x: edge, y: y + 60, w: w - edge * 2, h: (foot - y) * 0.58, most: 100, font: head, colour: light ? '#ffffff' : ink }, { words: post.ask, x: edge, y: foot - 110, w: w - edge * 2, h: 64, most: 40, font: body, colour: light ? '#dfe6ff' : '#56607a' }] };
        }
    }
}

const picture = (svg: string): Promise<HTMLImageElement> => new Promise((ok, no) => { const i = new Image(); i.onload = () => ok(i); i.onerror = () => no(new Error('The drawing could not be read.')); i.src = `data:image/svg+xml;charset=utf-8,${encodeURIComponent(svg)}`; });

/** Draws the picture of a post on the phone of whoever shares it. It carries the address, so it also works where nobody can tap a link. */
export async function drawPost(canvas: HTMLCanvasElement, post: Drawn, address: string, shape: Shape, scale = 1) {
    const [w, h] = sizes[shape];
    const { art, words, pills, brand, dark = false } = plan(post, w, h, shape);
    const [img] = await Promise.all([picture(`<svg xmlns="http://www.w3.org/2000/svg" width="${w}" height="${h}" viewBox="0 0 ${w} ${h}">${art}</svg>`), document.fonts.load(head(90)).catch(() => undefined), document.fonts.load(body(44)).catch(() => undefined)]);
    canvas.width = w * scale;
    canvas.height = h * scale;
    const c = canvas.getContext('2d');
    if (!c) return;
    c.scale(scale, scale);
    c.drawImage(img, 0, 0, w, h);
    const edge = shape === 'link' ? 60 : 80;
    const top = shape === 'status' ? 250 : shape === 'link' ? 48 : 64;
    c.save();
    c.translate(edge, top);
    c.scale(1.5, 1.5);
    c.fillStyle = '#fff';
    c.beginPath(); c.roundRect(-2, -2, 48, 48, 15); c.fill();
    c.fillStyle = ink;
    c.fill(new Path2D('M22 0h9a13 13 0 0 1 13 13v18a13 13 0 0 1-13 13h-9z'));
    c.fill(new Path2D('M17 11h5v22h-5v-6h-7V17h7z'));
    c.fillStyle = '#fff';
    c.fill(new Path2D('M22 11h5v6h7v10h-7v6h-5z'));
    c.restore();
    c.fillStyle = brand;
    c.textBaseline = 'alphabetic';
    c.font = '700 30px "Gabarito Variable"';
    c.fillText('Black and White', edge + 86, top + 28);
    c.fillText('Medicals', edge + 86, top + 60);
    for (const b of words) write(c, b);
    for (const x of pills) pill(c, x.words, x.x, x.y, 30, x.back, x.colour);
    if (address && shape !== 'link') {
        pill(c, address, edge - 8, shape === 'status' ? h - 262 : h - 100, 31, dark ? '#ffffff' : ink, dark ? ink : '#ffffff');
    }
}

/** Drawn when somebody scrolls to it, and small in a list, so twenty of them stay light on an old phone. */
export function PostPicture({ post, address, shape, small, onReady }: { post: Drawn; address: string; shape: Shape; small?: boolean; onReady?: (c: HTMLCanvasElement) => void }) {
    const ref = useRef<HTMLCanvasElement>(null);
    useEffect(() => {
        const c = ref.current;
        if (!c) return;
        const draw = () => { drawPost(c, post, address, shape, small ? 0.45 : 1).then(() => onReady?.(c), () => undefined); };
        if (!small || typeof IntersectionObserver === 'undefined') { draw(); return; }
        const see = new IntersectionObserver((e) => { if (e.some((x) => x.isIntersecting)) { see.disconnect(); draw(); } }, { rootMargin: '400px' });
        see.observe(c);
        return () => see.disconnect();
    }, [post.key, post.title, post.text, post.ask, post.kind, post.look, post.things.join(), post.tips?.join(), address, shape, small]); // eslint-disable-line
    const [w, h] = sizes[shape];
    return <canvas ref={ref} role="img" aria-label={`Picture with the words: ${post.title}`} className="block h-auto w-full rounded-2xl bg-line" style={{ aspectRatio: `${w} / ${h}` }} />;
}

const ways: [Way, string, LucideIcon, string][] = [['whatsapp', 'WhatsApp', MessageCircle, '#0b7450'], ['facebook', 'Facebook', Share2, '#26369e'], ['linkedin', 'LinkedIn', BriefcaseBusiness, '#06566b'], ['x', 'X', AtSign, '#16203a'], ['email', 'Email', Mail, '#8c3a08'], ['sms', 'SMS', MessageSquareText, '#4f2b97']];

/** One post, large, with every way to send it. On a phone one tap opens the own apps with picture, words and link in them. */
export function SendPost({ post, kind, link, onClose }: { post: SharePost; kind: ShareKind; link: string; onClose: () => void }) {
    const box = useRef<HTMLDialogElement>(null);
    const [shape, setShape] = useState<Shape>('post');
    const [told, setTold] = useState('');
    const canvas = useRef<HTMLCanvasElement | null>(null);
    const [ready, setReady] = useState(false);
    useEffect(() => { box.current?.showModal(); }, []);
    const copy = async (words: string): Promise<boolean> => { try { await navigator.clipboard.writeText(words); return true; } catch { return false; } };
    const file = async (): Promise<File | null> => { const b = await new Promise<Blob | null>((ok) => { if (canvas.current) canvas.current.toBlob(ok, 'image/png'); else ok(null); }); return b && new File([b], `${post.key}-${shape}.png`, { type: 'image/png' }); };
    const words = caption(post, kind, wayLink(link, shape === 'status' ? 'status' : 'share', post, kind.page));
    const phone = typeof navigator !== 'undefined' && typeof navigator.canShare === 'function' && navigator.canShare({ files: [new File(['x'], 'x.png', { type: 'image/png' })] });
    const save = async () => {
        const f = await file();
        if (!f) return;
        const a = document.createElement('a');
        a.href = URL.createObjectURL(f);
        a.download = f.name;
        a.click();
        setTimeout(() => URL.revokeObjectURL(a.href), 10_000);
        setTold(await copy(words) ? 'The picture is in your downloads, and the words with your link are copied. Choose the picture in the app, and paste.' : 'The picture is in your downloads.');
    };
    const give = async () => {
        const f = await file();
        // Some apps take only the picture. So the words wait in the clipboard too.
        void copy(words);
        if (!f) return;
        try { await navigator.share({ files: [f], text: words }); setTold('Sent. Some apps take only the picture: then paste, your words are copied.'); } catch (e) { if ((e as Error).name !== 'AbortError') await save(); }
    };
    return (
        <dialog ref={box} onClose={onClose} aria-label={`Send: ${post.title}`} className="m-auto max-h-[94dvh] w-full max-w-4xl rounded-3xl p-4 backdrop:bg-[#16203ab3] sm:p-6">
            <div className="grid gap-5 sm:grid-cols-[minmax(0,21rem)_1fr]">
                <div className="grid content-start gap-3">
                    <PostPicture post={post} address={link.replace(/^https?:\/\//, '')} shape={shape} onReady={(c) => { canvas.current = c; setReady(true); }} />
                    <div role="group" aria-label="Shape of the picture" className="grid grid-cols-2 gap-2">{([['post', 'Post'], ['status', 'Status or story']] as const).map(([k, t]) => <button key={k} type="button" aria-pressed={shape === k} onClick={() => { setReady(false); setShape(k); }} className={`min-h-11 rounded-full border-[1.5px] px-3 font-semibold ${shape === k ? 'border-k bg-k text-white' : 'border-line bg-white'}`}>{t}</button>)}</div>
                </div>
                <div className="grid min-w-0 content-start gap-4">
                    <div className="flex items-start justify-between gap-3"><h2 className="text-2xl">Share it now</h2><button type="button" aria-label="Close" onClick={() => box.current?.close()} className="grid size-11 shrink-0 place-items-center rounded-full bg-k-tint"><X size={22} /></button></div>
                    {phone && <Button icon={Send} disabled={!ready} onClick={() => void give()} className="min-h-16 w-full text-xl">Share picture and words</Button>}
                    <div><p className="mb-2 text-mute">{phone ? 'Or straight to one of these' : 'Tap one. It opens with your post in it'}</p>
                        <div className="grid grid-cols-3 gap-2">{ways.map(([k, name, Icon, colour]) => <a key={k} href={shareAddress(k, post, kind, link)!} target={k === 'email' || k === 'sms' ? undefined : '_blank'} rel="noopener" onClick={() => { if (!pastes(k)) { setTold(`${name} opens with your post in it. Press Post or Send there.`); return; } void copy(caption(post, kind, '').replace(/\n{3,}/g, '\n\n')).then((ok) => setTold(`${name} opens with your picture, headline and link. Press Post there.${ok ? ' The words are copied too, if you want them above the picture.' : ''}`)); }}
                            className="flex min-h-20 flex-col items-center justify-center gap-1 rounded-2xl px-1 font-head font-bold text-white" style={{ background: colour }}><Icon size={24} aria-hidden />{name}</a>)}</div></div>
                    {told !== '' && <p role="status" className="rounded-2xl bg-[#e2f6ec] p-3 font-semibold">{told}</p>}
                    <section aria-label="Words that go with it" className="rounded-2xl border-[1.5px] border-line p-3.5"><p className="font-semibold break-words">{post.title}</p><p className="mt-1 break-words whitespace-pre-line">{middle(post)}</p><p className="mt-1 font-semibold break-words">{post.ask}</p><p className="mt-1 break-words text-mute">{tagsOf(post, kind)}</p></section>
                    <div className="flex flex-wrap gap-2.5 max-sm:*:flex-1"><Button quiet icon={Copy} onClick={() => void copy(caption(post, kind, wayLink(link, 'link', post, kind.page))).then((ok) => setTold(ok ? 'Words, link and hashtags are copied.' : 'This browser does not copy. Press long on the words.'))}>Copy the words</Button><Button quiet icon={Download} disabled={!ready} onClick={() => void save()}>Save the picture</Button></div>
                </div>
            </div>
        </dialog>
    );
}
