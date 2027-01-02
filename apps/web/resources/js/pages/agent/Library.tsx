import type { ShareBest, ShareKind, SharePost } from '@bwm/domain/posts';
import { shareAddress } from '@bwm/domain/posts';
import { router } from '@inertiajs/react';
import { Megaphone, MessageCircle, Share2 } from 'lucide-react';
import { useState } from 'react';
import { AgentShell, type AgentFrame } from '@/kit/agents';
import { BarList } from '@/kit/charts';
import { SendPost, shareTones } from '@/kit/sharing';
import { Button, Card } from '@/kit/ui';

export function Kinds({ kinds, at, path }: { kinds: ShareKind[]; at: string; path: string }) {
    return <div role="group" aria-label="Who should read it?" className="flex flex-wrap gap-2">{kinds.map((k) => <button key={k.key} type="button" aria-pressed={k.key === at} onClick={() => router.get(path, { for: k.key }, { preserveScroll: true })} className={`min-h-11 rounded-full border-[1.5px] px-4 font-semibold ${k.key === at ? 'border-k bg-k text-white' : 'border-line bg-white'}`}>{k.title}</button>)}</div>;
}

export default function Library({ page: p, link, ...frame }: AgentFrame & { link: string | null; page: { kind: string; kinds: ShareKind[]; posts: (SharePost & { people: number })[]; best: ShareBest[] } }) {
    const [open, setOpen] = useState('');
    const kind = p.kinds.find((k) => k.key === p.kind)!;
    return (
        <AgentShell at="library" title="Posts" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">Choose who should read it, and send</h2><p className="mt-1 max-w-[62ch] text-lg">Each post ends with a question. Answer the people who write to you, that is where a talk begins.</p></section>
            <Card area="store" title="Who should read it?" className="mt-4"><Kinds kinds={p.kinds} at={p.kind} path="/agent/library" /></Card>
            <ul data-area="store" aria-label={`Posts: ${kind.title}`} className="mt-4 grid items-start gap-4 lg:grid-cols-2">{p.posts.map((x) => <li key={x.key} data-testid="post" className={`grid gap-3 rounded-3xl border-[1.5px] border-line bg-white p-4 ${open === x.key ? 'lg:col-span-2' : ''}`}>
                <div className="rounded-2xl p-4" style={{ background: shareTones[x.for]?.back }}><p className="font-head text-xl font-bold break-words">{x.title}</p></div>
                <p className="break-words">{x.text}</p><p className="font-semibold break-words">{x.ask}</p>
                {x.people > 0 && <p className="flex items-center gap-2 text-mute"><Megaphone size={18} aria-hidden />{x.people} {x.people === 1 ? 'person' : 'people'} opened your link from it</p>}
                {link && (open === x.key ? <><SendPost post={x} kind={kind} link={link} /><Button quiet onClick={() => setOpen('')}>Close</Button></> : <div className="flex flex-wrap gap-2.5 max-sm:*:flex-1">
                    <a href={shareAddress('whatsapp', x, kind, link)!} target="_blank" rel="noopener" aria-label={`Send with WhatsApp: ${x.title}`} className="inline-flex min-h-12 items-center justify-center gap-2 rounded-2xl bg-k px-5 font-head font-bold text-white"><MessageCircle size={20} aria-hidden />WhatsApp</a>
                    <Button quiet icon={Share2} aria-label={`More ways: ${x.title}`} onClick={() => setOpen(x.key)}>More ways</Button></div>)}
            </li>)}</ul>
            {p.best.length > 0 && <Card area="centres" title="What works best for you" note="People who opened your link, by post, in 30 days" className="mt-4"><BarList rows={p.best.map((b) => ({ name: b.title, value: b.people, note: `opened ${b.views} ${b.views === 1 ? 'time' : 'times'}` }))} /></Card>}
        </AgentShell>
    );
}
