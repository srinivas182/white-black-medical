import type { ShareBest, ShareKind, SharePost } from '@bwm/domain/posts';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, Eye, EyeOff, Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import { BarList } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { Kinds } from '@/pages/agent/Library';
import { PostPicture, shareTones } from '@/kit/sharing';
import { small, taken } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

type Most = Record<'title' | 'text' | 'ask' | 'tag', number>;
interface Page { kind: string; kinds: ShareKind[]; most: Most; posts: (SharePost & { people: number; asked: number; waits: boolean })[]; hidden: (SharePost & { waits: boolean })[]; waiting: (SharePost & { id: string; hidden: boolean; by: string; mine: boolean; was: SharePost | null })[]; best: ShareBest[] }

function Write({ post, kind, most, onDone }: { post: SharePost | null; kind: string; most: Most; onDone: () => void }) {
    const form = useForm({ key: post?.key ?? null, for: kind, title: post?.title ?? '', text: post?.text ?? '', ask: post?.ask ?? '', tag: post?.tag ?? '#' });
    const box = (k: 'title' | 'text' | 'ask' | 'tag') => ({ id: `s-${k}`, maxLength: most[k], value: form.data[k], onChange: (e: { target: { value: string } }) => { form.setData(k, e.target.value); form.clearErrors(k); } });
    return (
        <form noValidate className="grid gap-4 rounded-2xl bg-k-tint p-3.5 sm:grid-cols-[minmax(0,14rem)_1fr]" onSubmit={(e) => { e.preventDefault(); form.post('/hq/share-library', { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            <div className="max-sm:mx-auto max-sm:w-48"><PostPicture post={{ for: kind, title: form.data.title || 'Your headline', ask: form.data.ask }} address="" shape="post" /></div>
            <div className="grid min-w-0 content-start gap-3">
                <Field label="Headline" htmlFor="s-title" error={form.errors.title}><input {...box('title')} /></Field><Field label="Text" htmlFor="s-text" error={form.errors.text}><textarea rows={4} {...box('text')} /></Field>
                <Field label="Question at the end" htmlFor="s-ask" error={form.errors.ask}><input {...box('ask')} /></Field><Field label="Hashtag" htmlFor="s-tag" error={form.errors.tag}><input {...box('tag')} /></Field>
                <p className="text-mute">Write only what the program really does. No prices, no promise of an income, nothing for patients.</p>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Ask for a second look</Button></div></div>
        </form>
    );
}

const Words = ({ p }: { p: SharePost }) => <><div className="rounded-2xl p-3.5" style={{ background: shareTones[p.for]?.back }}><p className="font-head text-lg font-bold break-words">{p.title}</p></div><p className="break-words">{p.text}</p><p className="font-semibold break-words">{p.ask}</p><p className="text-mute">{p.tag}</p></>;
const box = 'grid content-start gap-2.5 rounded-2xl border-[1.5px] border-line p-3.5';

export default function ShareLibrary({ page: p, ...frame }: HqFrame & { page: Page }) {
    const [open, setOpen] = useState('');
    const send = (path: string, data: Record<string, boolean>) => router.post(`/hq/share-library/${path}`, data, { preserveScroll: true });
    return (
        <HqShell at="agents" title="Share and Earn library" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/hq/agents')}>Agents</Button></div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{p.waiting.length > 0 ? `${p.waiting.length} ${p.waiting.length === 1 ? 'change waits' : 'changes wait'} for a second person` : 'The words that agents send'}</h2><p className="mt-1 max-w-[62ch] text-lg">What you change or add, another person of HQ agrees to. Then all agents see it.</p></div><Button icon={Plus} onClick={() => setOpen('new')}>Write a post</Button></section>
            {p.waiting.length > 0 && <Card area="day" title="Waits for a second person" className="mt-4"><ul className="grid gap-3 lg:grid-cols-2">{p.waiting.map((w) => <li key={w.id} data-testid="waiting" className={box}><div className="flex flex-wrap justify-between gap-2"><p className="text-mute">{p.kinds.find((k) => k.key === w.for)?.title}, by {w.by}</p><Pill area={w.hidden ? 'setup' : 'store'}>{w.hidden ? 'Take it off' : w.was ? 'Change' : 'New'}</Pill></div><Words p={w} />
                <div className="flex flex-wrap items-center gap-2.5">{!w.mine && <Button icon={Check} className={small} onClick={() => send(`waiting/${w.id}`, { yes: true })}>I agree</Button>}<Button quiet className={small} onClick={() => send(`waiting/${w.id}`, { yes: false })}>{w.mine ? 'Take it back' : 'No'}</Button>{w.mine && <p>Somebody else agrees.</p>}</div></li>)}</ul></Card>}
            <Card area="store" title="Who should read it?" className="mt-4"><Kinds kinds={p.kinds} at={p.kind} path="/hq/share-library" /></Card>
            {open === 'new' && <Card area="store" title="A new post" className="mt-4"><Write post={null} kind={p.kind} most={p.most} onDone={() => setOpen('')} /></Card>}
            {p.best.length > 0 && <Card area="centres" title="What works best" note="People who opened a link of any agent, by post, in 30 days" className="mt-4"><BarList rows={p.best.map((b) => ({ name: b.title, value: b.people }))} /></Card>}
            <Card area="store" title={`${p.posts.length} posts`} className="mt-4"><ul className="grid items-start gap-3 lg:grid-cols-2">{p.posts.map((x) => <li key={x.key} data-testid="post" className={`${box} ${open === x.key ? 'lg:col-span-2' : ''}`}>{open === x.key ? <Write post={x} kind={p.kind} most={p.most} onDone={() => setOpen('')} /> : <><Words p={x} />
                <p>{x.people} {x.people === 1 ? 'person' : 'people'} in 30 days{x.asked > 0 && `, ${x.asked} asked to join`}</p>{x.waits ? <Pill area="day">A change waits</Pill> : <div className="flex flex-wrap gap-2.5"><Button quiet icon={Pencil} className={small} aria-label={`Change: ${x.title}`} onClick={() => setOpen(x.key)}>Change</Button><Button quiet icon={EyeOff} className={small} aria-label={`Take off: ${x.title}`} onClick={() => send(`${x.key}/turn`, { hidden: true })}>Take it off</Button></div>}</>}</li>)}</ul></Card>
            {p.hidden.length > 0 && <Card area="setup" title="Taken off" note="No agent sees these" className="mt-4"><ul className="grid gap-3 lg:grid-cols-2">{p.hidden.map((x) => <li key={x.key} className={box}><Words p={x} />{x.waits ? <Pill area="day">A change waits</Pill> : <Button quiet icon={Eye} className={small} onClick={() => send(`${x.key}/turn`, { hidden: false })}>Bring it back</Button>}</li>)}</ul></Card>}
        </HqShell>
    );
}
