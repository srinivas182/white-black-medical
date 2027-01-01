import { areas, type Area } from '@bwm/design';
import { caption, linesOf, pastes, shareAddress, tagsOf, wayLink, type ShareKind, type SharePost, type Way } from '@bwm/domain/posts';
import { Check, Copy, Download, Mail, MessageCircle, MessageSquareText, Share2, type LucideIcon } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Button } from './ui';

/** One colour for each kind of reader. Dark words stand on all of them. */
export const shareTones: Record<string, { back: string; petals: Area[] }> = {
    everybody: { back: '#ffc53d', petals: ['centres', 'support', 'money'] }, doctors: { back: '#ffd9e8', petals: ['support', 'centres', 'store'] }, centres: { back: '#d9e0ff', petals: ['centres', 'store', 'money'] },
    reception: { back: '#ffdcc2', petals: ['store', 'support', 'centres'] }, nurses: { back: '#c9f2dd', petals: ['money', 'centres', 'support'] }, laboratories: { back: '#c7eef7', petals: ['setup', 'control', 'store'] },
    imaging: { back: '#e6daff', petals: ['control', 'setup', 'support'] }, hospitals: { back: '#ffe3b0', petals: ['store', 'control', 'centres'] }, specialists: { back: '#ffd3d9', petals: ['support', 'control', 'money'] },
    shops: { back: '#ffcf9e', petals: ['store', 'money', 'setup'] }, money: { back: '#d5f0b5', petals: ['money', 'centres', 'store'] },
};
export type Shape = 'post' | 'status' | 'link';
const sizes: Record<Shape, [number, number]> = { post: [1080, 1350], status: [1080, 1920], link: [1200, 630] };
const ink = '#16203a';

/** Draws the picture of a post. It carries the words, so it also works where nobody can tap a link. */
export async function drawPost(canvas: HTMLCanvasElement, post: Pick<SharePost, 'title' | 'ask' | 'for'>, address: string, shape: Shape) {
    await Promise.all([document.fonts.load('800 90px "Gabarito Variable"'), document.fonts.load('500 44px "Atkinson Hyperlegible Next Variable"')]).catch(() => undefined);
    const [w, h] = sizes[shape];
    canvas.width = w;
    canvas.height = h;
    const c = canvas.getContext('2d');
    if (!c) return;
    const tone = shareTones[post.for] ?? shareTones.everybody!;
    const wide = shape === 'link';
    const edge = wide ? 64 : 88;
    c.fillStyle = tone.back;
    c.fillRect(0, 0, w, h);
    // The sign and the name.
    const top = shape === 'status' ? 250 : edge;
    c.save();
    c.translate(edge, top);
    c.scale(1.7, 1.7);
    c.fillStyle = '#fff';
    c.beginPath(); c.roundRect(-2, -2, 48, 48, 15); c.fill();
    c.fillStyle = ink;
    c.fill(new Path2D('M22 0h9a13 13 0 0 1 13 13v18a13 13 0 0 1-13 13h-9z'));
    c.fill(new Path2D('M17 11h5v22h-5v-6h-7V17h7z'));
    c.fillStyle = '#fff';
    c.fill(new Path2D('M22 11h5v6h7v10h-7v6h-5z'));
    c.restore();
    c.fillStyle = ink;
    c.textBaseline = 'alphabetic';
    c.font = '700 34px "Gabarito Variable"';
    c.fillText('Black and White', edge + 100, top + 34);
    c.fillText('Medicals', edge + 100, top + 70);
    // The headline as large as it fits.
    const room = wide ? w - edge * 2 - 190 : w - edge * 2;
    const high = wide ? 260 : shape === 'status' ? 760 : 600;
    let size = wide ? 84 : 122;
    let lines: string[] = [];
    for (; size > 40; size -= 4) {
        c.font = `800 ${size}px "Gabarito Variable"`;
        lines = linesOf(post.title, room, (s) => c.measureText(s).width);
        if (lines.length * size * 1.06 <= high && lines.every((l) => c.measureText(l).width <= room)) break;
    }
    let y = top + (wide ? 150 : 190) + size * 0.8;
    for (const l of lines) { c.fillText(l, edge, y); y += size * 1.06; }
    const small = wide ? 36 : 46;
    c.font = `500 ${small}px "Atkinson Hyperlegible Next Variable"`;
    y += small * 0.5;
    for (const l of linesOf(post.ask, room, (s) => c.measureText(s).width)) { c.fillText(l, edge, y); y += small * 1.35; }
    // The flower of the product grows out of the corner, only as far as the words leave room.
    const grow = wide ? 1.9 : Math.max(1, Math.min(3, (h - 60 - y + small * 0.6) / 156));
    c.save();
    c.translate(w - (wide ? 40 : 60), h - (wide ? 30 : 60));
    tone.petals.forEach((a, i) => {
        c.save();
        c.rotate((-82 + i * 41) * (Math.PI / 180));
        c.scale(grow, grow);
        const fill = c.createLinearGradient(0, -156, 0, -52);
        fill.addColorStop(0, areas[a].light);
        fill.addColorStop(1, areas[a].base);
        c.fillStyle = fill;
        c.fill(new Path2D('M0 -52 C 28.9 -62 41.25 -92 41.25 -112 C 41.25 -140 22.7 -156 0 -156 C -22.7 -156 -41.25 -140 -41.25 -112 C -41.25 -92 -28.9 -62 0 -52 Z'));
        c.restore();
    });
    c.restore();
    if (address) {
        const foot = shape === 'status' ? h - 270 : h - edge;
        c.font = `700 ${wide ? 28 : 34}px "Atkinson Hyperlegible Next Variable"`;
        const long = c.measureText(address).width;
        c.fillStyle = ink;
        c.beginPath(); c.roundRect(edge - 4, foot - 58, long + 52, 72, 36); c.fill();
        c.fillStyle = '#fff';
        c.fillText(address, edge + 22, foot - 11);
    }
}

export function PostPicture({ post, address, shape, onReady }: { post: Pick<SharePost, 'title' | 'ask' | 'for'>; address: string; shape: Shape; onReady?: (c: HTMLCanvasElement) => void }) {
    const ref = useRef<HTMLCanvasElement>(null);
    useEffect(() => { const c = ref.current; if (c) void drawPost(c, post, address, shape).then(() => onReady?.(c)); }, [post.title, post.ask, post.for, address, shape]); // eslint-disable-line
    const [w, h] = sizes[shape];
    return <canvas ref={ref} role="img" aria-label={`Picture with the words: ${post.title}`} className="block h-auto w-full rounded-2xl" style={{ aspectRatio: `${w} / ${h}` }} />;
}

const ways: [Way, string, LucideIcon][] = [['whatsapp', 'WhatsApp', MessageCircle], ['facebook', 'Facebook', Share2], ['linkedin', 'LinkedIn', Share2], ['x', 'X', Share2], ['email', 'Email', Mail], ['sms', 'SMS', MessageSquareText]];

/** All ways to send one post: with one tap where the other program takes words, and with the picture everywhere else. */
export function SendPost({ post, kind, link }: { post: SharePost; kind: ShareKind; link: string }) {
    const [shape, setShape] = useState<Shape>('post');
    const [told, setTold] = useState('');
    const canvas = useRef<HTMLCanvasElement | null>(null);
    const copy = async (words: string): Promise<boolean> => { try { await navigator.clipboard.writeText(words); return true; } catch { return false; } };
    const blob = () => new Promise<Blob | null>((ok) => { if (canvas.current) canvas.current.toBlob(ok, 'image/png'); else ok(null); });
    const way: Way = shape === 'status' ? 'status' : 'instagram';
    const words = caption(post, kind, wayLink(link, way, post, kind.page));
    const give = async () => {
        const b = await blob();
        const file = b && new File([b], `${post.key}.png`, { type: 'image/png' });
        const copied = await copy(words);
        if (file && navigator.canShare?.({ files: [file] })) {
            try { await navigator.share({ files: [file], text: words }); return; } catch (e) { if ((e as Error).name === 'AbortError') return; }
        }
        if (!b) return;
        const a = document.createElement('a');
        a.href = URL.createObjectURL(b);
        a.download = `${post.key}-${shape}.png`;
        a.click();
        setTimeout(() => URL.revokeObjectURL(a.href), 10_000);
        setTold(copied ? 'The picture is in your downloads and the words are copied. Open the app, choose the picture and paste the words.' : 'The picture is in your downloads.');
    };
    return (
        <div className="grid gap-4 rounded-2xl bg-k-tint p-3.5 sm:grid-cols-[minmax(0,15rem)_1fr]">
            <div className="max-sm:mx-auto max-sm:w-56"><PostPicture post={post} address={link.replace(/^https?:\/\//, '')} shape={shape} onReady={(c) => { canvas.current = c; }} /></div>
            <div className="grid min-w-0 content-start gap-3">
                <div role="group" aria-label="Shape of the picture" className="flex flex-wrap gap-2">{([['post', 'Post'], ['status', 'Status or story']] as const).map(([k, t]) => <button key={k} type="button" aria-pressed={shape === k} onClick={() => setShape(k)} className={`min-h-11 rounded-full border-[1.5px] px-4 font-semibold ${shape === k ? 'border-k bg-k text-white' : 'border-line bg-white'}`}>{t}</button>)}</div>
                <Button icon={Download} onClick={() => void give()} className="max-sm:w-full">{shape === 'status' ? 'Send the picture to a status' : 'Send the picture'}</Button>
                <p className="text-mute">For WhatsApp status, Instagram and TikTok. Your link stands on the picture.</p>
                <div className="grid grid-cols-2 gap-2">{ways.map(([k, name, Icon]) => <a key={k} href={shareAddress(k, post, kind, link)!} target={k === 'email' || k === 'sms' ? undefined : '_blank'} rel="noopener" onClick={() => { if (pastes(k)) void copy(caption(post, kind, '').replace(/\n{3,}/g, '\n\n')).then((ok) => setTold(ok ? `The words are copied. Paste them into ${name}, it takes only the link by itself.` : '')); }}
                    className="flex min-h-12 items-center justify-center gap-2 rounded-2xl border-[1.5px] border-line bg-white px-3 font-head font-bold"><Icon size={20} aria-hidden />{name}</a>)}</div>
                <Button quiet icon={told === 'copied' ? Check : Copy} onClick={() => void copy(caption(post, kind, wayLink(link, 'link', post, kind.page))).then((ok) => setTold(ok ? 'copied' : 'This browser does not copy. Press long on the words.'))}>{told === 'copied' ? 'Copied' : 'Copy words, link and hashtags'}</Button>
                {told !== '' && told !== 'copied' && <p role="status">{told}</p>}
                <p className="text-mute break-words">{tagsOf(post, kind)}</p>
            </div>
        </div>
    );
}
