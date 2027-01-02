import { agentRules } from '@bwm/domain/agents';
import { postKinds, type PostKind, type ShareBest, type ShareKind, type SharePost } from '@bwm/domain/posts';
import { router, useForm } from '@inertiajs/react';
import { Check, Eye, Send } from 'lucide-react';
import { useState } from 'react';
import { AgentShell, type AgentFrame } from '@/kit/agents';
import { BarList } from '@/kit/charts';
import { PostPicture, SendPost } from '@/kit/sharing';
import { Button, Card, Field } from '@/kit/ui';

/** A phone has no room for eleven buttons, so there it is one field. */
export function Kinds({ kinds, at, path }: { kinds: ShareKind[]; at: string; path: string }) {
    const go = (k: string) => router.get(path, { for: k }, { preserveScroll: true });
    return (
        <>
            <select aria-label="Who should read it?" value={at} onChange={(e) => go(e.target.value)} className="min-h-12 w-full rounded-2xl border-2 border-k bg-white px-4 font-head text-lg font-bold lg:hidden">{kinds.map((k) => <option key={k.key} value={k.key}>{k.title}</option>)}</select>
            <div role="group" aria-label="Who should read it?" className="hidden flex-wrap gap-2 lg:flex">{kinds.map((k) => <button key={k.key} type="button" aria-pressed={k.key === at} onClick={() => go(k.key)} className={`min-h-11 rounded-full border-[1.5px] px-4 font-semibold ${k.key === at ? 'border-k bg-k text-white' : 'border-line bg-white'}`}>{k.title}</button>)}</div>
        </>
    );
}

/** One yes, and every post carries the own link. The name is known already. */
function GetLink({ name, from }: { name: string; from: string | null }) {
    const form = useForm({ name, rules: true, stay: true });
    const [open, setOpen] = useState(name === '');
    return (
        <form noValidate onSubmit={(e) => { e.preventDefault(); form.post('/agents/begin', { preserveScroll: true }); }} className="hero mb-4 grid gap-3 rounded-3xl p-5 lg:p-7">
            <h2 className="text-3xl">Get your own link, and earn when a practice joins</h2><p className="max-w-[62ch] text-lg">It is free. When a centre that came through you pays us for its package, you get a part of it.{from && ` ${from} invited you.`}</p>
            <ul className="grid gap-1.5">{agentRules.map((r) => <li key={r.key} className="flex items-start gap-2"><Check aria-hidden size={20} strokeWidth={3} className="mt-1 shrink-0 text-k" />{r.text}</li>)}</ul>
            {open ? <div className="max-w-sm"><Field label="Your name, as practices read it" htmlFor="g-name" error={form.errors.name}><input id="g-name" maxLength={120} autoComplete="name" value={form.data.name} onChange={(e) => { form.setData('name', e.target.value); form.clearErrors('name'); }} /></Field></div> : <p>Practices read your name: <b>{form.data.name}</b>. <button type="button" onClick={() => setOpen(true)} className="min-h-11 font-semibold underline underline-offset-4">Change it</button></p>}
            <div><Button type="submit" icon={Check} disabled={form.processing} className="min-h-14 max-sm:w-full">I say yes to the rules. Give me my link</Button></div>
        </form>
    );
}

interface Props extends AgentFrame { link: string | null; begin: { name: string; from: string | null } | null; page: { kind: string; kinds: ShareKind[]; posts: (SharePost & { people: number })[]; best: ShareBest[] } }
export default function Library({ page: p, link, begin, ...frame }: Props) {
    const [open, setOpen] = useState<SharePost | null>(null);
    const [only, setOnly] = useState<PostKind | ''>('');
    const kind = p.kinds.find((k) => k.key === p.kind)!;
    const shown = p.posts.filter((x) => only === '' || x.kind === only);
    const send = (x: SharePost) => { if (link) setOpen(x); else document.getElementById('page')?.scrollIntoView({ behavior: 'smooth' }); };
    return (
        <AgentShell at="library" title="Posts" frame={frame} fresh={begin !== null}>
            {begin ? <GetLink {...begin} /> : <section className="hero mb-4 rounded-3xl p-5 lg:p-6"><h2 className="text-3xl">Tap a picture, and share it</h2><p className="mt-1 max-w-[62ch] text-lg">Your link is in each one. Answer the people who write to you: that is where a talk begins.</p></section>}
            <div data-area="store" className="sticky top-0 z-[5] -mx-1 grid gap-2 bg-white px-1 py-2">
                <Kinds kinds={p.kinds} at={p.kind} path="/agent/library" />
                <div role="group" aria-label="What kind of post?" className="grid grid-cols-4 gap-1.5 sm:flex sm:gap-2">{([['', 'All'], ...Object.entries(postKinds)] as [PostKind | '', string][]).map(([k, t]) => <button key={k} type="button" aria-pressed={only === k} onClick={() => setOnly(k)} className={`min-h-11 rounded-2xl px-1 text-[0.95rem] font-semibold sm:px-4 sm:text-base ${only === k ? 'bg-ink text-white' : 'bg-[#f1f4fa]'}`}>{t}</button>)}</div>
            </div>
            <ul aria-label={`Posts: ${kind.title}`} className="mt-2 grid grid-cols-2 gap-3 lg:grid-cols-3 lg:gap-5 2xl:grid-cols-4">{shown.map((x) => <li key={x.key} data-testid="post" className="grid content-start gap-2">
                <button type="button" aria-label={`Share: ${x.title}`} onClick={() => send(x)} className="group relative block w-full rounded-2xl transition-transform motion-safe:hover:-translate-y-1"><PostPicture post={x} address={link?.replace(/^https?:\/\//, '') ?? ''} shape="post" small />
                    <span className="absolute right-2 bottom-2 flex size-11 items-center justify-center gap-2 rounded-full bg-white font-head font-bold text-ink shadow-lg sm:w-auto sm:px-3.5"><Send size={18} aria-hidden /><span className="max-sm:sr-only">Share</span></span></button>
                {x.people > 0 && <p className="flex items-center gap-1.5 px-1 text-mute"><Eye size={18} aria-hidden />{x.people} {x.people === 1 ? 'person' : 'people'}</p>}</li>)}</ul>
            {p.best.length > 0 && <Card area="centres" title="What works best for you" note="People who opened your link, by post, in 30 days" className="mt-5"><BarList rows={p.best.map((b) => ({ name: b.title, value: b.people, note: `opened ${b.views} ${b.views === 1 ? 'time' : 'times'}` }))} /></Card>}
            {open && link && <SendPost post={open} kind={kind} link={link} onClose={() => setOpen(null)} />}
        </AgentShell>
    );
}
