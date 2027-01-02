import { photos, photosFor } from '@bwm/domain/photos';
import type { PostKind, ShareBest, ShareKind, SharePost } from '@bwm/domain/posts';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, Eye, EyeOff, Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import { BarList } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { Kinds } from '@/pages/agent/Library';
import { sceneNames } from '@/kit/scenes';
import { PostPicture } from '@/kit/sharing';
import { small, taken } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

type Most = Record<'title' | 'text' | 'ask' | 'tag' | 'tip', number>;
interface Page { kind: string; kinds: ShareKind[]; most: Most; posts: (SharePost & { people: number; asked: number; waits: boolean })[]; hidden: (SharePost & { waits: boolean })[]; waiting: (SharePost & { id: string; hidden: boolean; by: string; mine: boolean; was: SharePost | null })[]; best: ShareBest[] }

const looks: Record<string, string> = { doctor: 'Doctor', nurse: 'Nurse', desk: 'Front desk', lab: 'Laboratory', owner: 'Owner', driver: 'Driver', surgeon: 'Surgeon', guest: 'Patient or visitor', books: 'Bookkeeper' };
function Write({ post, kind, most, onDone }: { post: SharePost | null; kind: string; most: Most; onDone: () => void }) {
    const form = useForm({ key: post?.key ?? null, for: kind, kind: post?.kind ?? ('challenge' as PostKind), title: post?.title ?? '', text: post?.text ?? '', ask: post?.ask ?? '', tag: post?.tag ?? '#', look: post?.look ?? 'doctor', photo: post?.photo ?? photosFor[kind]?.[0] ?? 'none', things: post?.things ?? ['heart'], tips: post?.tips?.length === 3 ? post.tips : ['', '', ''] });
    const d = form.data;
    const box = (k: 'title' | 'text' | 'ask' | 'tag') => ({ id: `s-${k}`, maxLength: most[k], value: d[k], onChange: (e: { target: { value: string } }) => { form.setData(k, e.target.value); form.clearErrors(k); } });
    const errors = form.errors as Record<string, string | undefined>;
    const thing = (i: number, v: string) => form.setData('things', i === 0 ? [v, ...d.things.slice(1)] : v === '' ? d.things.slice(0, 1) : [d.things[0]!, v]);
    return (
        <form noValidate className="grid gap-4 rounded-2xl bg-k-tint p-3.5 sm:grid-cols-[minmax(0,18rem)_1fr]" onSubmit={(e) => { e.preventDefault(); form.post('/hq/share-library', { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            <div className="max-sm:mx-auto max-sm:w-60"><PostPicture post={{ ...d, key: d.key ?? `${kind}-hq-01`, title: d.title || 'Your headline' }} address="" shape="post" /></div>
            <div className="grid min-w-0 content-start gap-3">
                <div className="grid gap-3 sm:grid-cols-2"><Field label="What is it?" htmlFor="s-kind" error={errors.kind}><select id="s-kind" value={d.kind} onChange={(e) => form.setData('kind', e.target.value as PostKind)}><option value="challenge">A challenge of the day</option><option value="solution">A solution: today and with us</option><option value="tips">Three tips</option></select></Field>
                    {d.kind !== 'tips' && <div className="sm:col-span-2"><Photos at={d.photo} kind={kind} onPick={(v) => form.setData('photo', v)} />{errors.photo && <p role="alert" className="font-semibold text-bad">{errors.photo}</p>}</div>}
                    {(d.kind === 'tips' || d.photo === 'none') && <><Field label="Who is drawn?" htmlFor="s-look" error={errors.look}><select id="s-look" value={d.look} onChange={(e) => form.setData('look', e.target.value)}>{Object.entries(looks).map(([k, t]) => <option key={k} value={k}>{t}</option>)}</select></Field>
                    <Field label="First drawing" htmlFor="s-one" error={errors.things}><select id="s-one" value={d.things[0]} onChange={(e) => thing(0, e.target.value)}>{sceneNames.map((k) => <option key={k}>{k}</option>)}</select></Field><Field label="Second drawing" htmlFor="s-two"><select id="s-two" value={d.things[1] ?? ''} onChange={(e) => thing(1, e.target.value)}><option value="">none</option>{sceneNames.map((k) => <option key={k}>{k}</option>)}</select></Field></>}</div>
                <Field label="Headline" htmlFor="s-title" error={errors.title}><input {...box('title')} /></Field>
                {d.kind === 'tips' ? d.tips.map((v, i) => <Field key={i} label={`Tip ${i + 1}`} htmlFor={`s-tip-${i}`} error={errors[`tips.${i}`]}><input id={`s-tip-${i}`} maxLength={most.tip} value={v} onChange={(e) => form.setData('tips', d.tips.map((x, n) => (n === i ? e.target.value : x)))} /></Field>) : <Field label="Text" htmlFor="s-text" error={errors.text}><textarea rows={4} {...box('text')} /></Field>}
                <Field label="Question at the end" htmlFor="s-ask" error={errors.ask}><input {...box('ask')} /></Field><Field label="Hashtag" htmlFor="s-tag" error={errors.tag}><input {...box('tag')} /></Field>
                <p className="text-mute">Write only what the program really does. No prices, no promise of an income, nothing for patients.</p>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Ask for a second look</Button></div></div>
        </form>
    );
}

/** The photos that suit this kind of reader come first. */
function Photos({ at, kind, onPick }: { at: string; kind: string; onPick: (key: string) => void }) {
    const [all, setAll] = useState(false);
    const first = photosFor[kind] ?? [];
    const keys = [...new Set([...(photos[at] ? [at] : []), ...first, ...(all ? Object.keys(photos) : [])])];
    const frame = (on: boolean) => `block size-20 overflow-hidden rounded-2xl border-4 ${on ? 'border-ink' : 'border-transparent'}`;
    return (
        <fieldset><legend className="mb-1.5 font-semibold">Photo</legend>
            <div className="flex flex-wrap gap-2">{keys.map((k) => <button key={k} type="button" aria-pressed={at === k} aria-label={photos[k]!.alt} title={photos[k]!.alt} className={frame(at === k)} onClick={() => onPick(k)}><img src={`/site/photos/small/${k}.webp`} alt="" loading="lazy" className="size-full object-cover" style={{ objectPosition: `${photos[k]!.at[0] * 100}% ${photos[k]!.at[1] * 100}%` }} /></button>)}
                <button type="button" aria-pressed={!photos[at]} className={`${frame(!photos[at])} !border-line bg-white font-semibold aria-pressed:!border-ink`} onClick={() => onPick('none')}>Drawing</button></div>
            {!all && <Button quiet className={`mt-2 ${small}`} onClick={() => setAll(true)}>Show all photos</Button>}
        </fieldset>
    );
}

const Words = ({ p }: { p: SharePost }) => <PostPicture post={p} address="" shape="post" small />;
const box = 'grid content-start gap-2.5 rounded-2xl border-[1.5px] border-line p-3.5';

export default function ShareLibrary({ page: p, ...frame }: HqFrame & { page: Page }) {
    const [open, setOpen] = useState('');
    const send = (path: string, data: Record<string, boolean>) => router.post(`/hq/share-library/${path}`, data, { preserveScroll: true });
    return (
        <HqShell at="agents" title="Share and Earn library" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/hq/agents')}>Agents</Button></div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{p.waiting.length > 0 ? `${p.waiting.length} ${p.waiting.length === 1 ? 'change waits' : 'changes wait'} for a second person` : 'The words that agents send'}</h2><p className="mt-1 max-w-[62ch] text-lg">What you change or add, another person of HQ agrees to. Then all agents see it.</p></div><Button icon={Plus} onClick={() => setOpen('new')}>Write a post</Button></section>
            {p.waiting.length > 0 && <Card area="day" title="Waits for a second person" className="mt-4"><ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">{p.waiting.map((w) => <li key={w.id} data-testid="waiting" className={box}><div className="flex flex-wrap justify-between gap-2"><p className="text-mute">{p.kinds.find((k) => k.key === w.for)?.title}, by {w.by}</p><Pill area={w.hidden ? 'setup' : 'store'}>{w.hidden ? 'Take it off' : w.was ? 'Change' : 'New'}</Pill></div><Words p={w} />
                <div className="flex flex-wrap items-center gap-2.5">{!w.mine && <Button icon={Check} className={small} onClick={() => send(`waiting/${w.id}`, { yes: true })}>I agree</Button>}<Button quiet className={small} onClick={() => send(`waiting/${w.id}`, { yes: false })}>{w.mine ? 'Take it back' : 'No'}</Button>{w.mine && <p>Somebody else agrees.</p>}</div></li>)}</ul></Card>}
            <Card area="store" title="Who should read it?" className="mt-4"><Kinds kinds={p.kinds} at={p.kind} path="/hq/share-library" /></Card>
            {open === 'new' && <Card area="store" title="A new post" className="mt-4"><Write post={null} kind={p.kind} most={p.most} onDone={() => setOpen('')} /></Card>}
            {p.best.length > 0 && <Card area="centres" title="What works best" note="People who opened a link of any agent, by post, in 30 days" className="mt-4"><BarList rows={p.best.map((b) => ({ name: b.title, value: b.people }))} /></Card>}
            <Card area="store" title={`${p.posts.length} posts`} className="mt-4"><ul className="grid items-start gap-3 sm:grid-cols-2 xl:grid-cols-3">{p.posts.map((x) => <li key={x.key} data-testid="post" className={`${box} ${open === x.key ? 'sm:col-span-2 xl:col-span-3' : ''}`}>{open === x.key ? <Write post={x} kind={p.kind} most={p.most} onDone={() => setOpen('')} /> : <><Words p={x} />
                <p>{x.people} {x.people === 1 ? 'person' : 'people'} in 30 days{x.asked > 0 && `, ${x.asked} asked to join`}</p>{x.waits ? <Pill area="day">A change waits</Pill> : <div className="flex flex-wrap gap-2.5"><Button quiet icon={Pencil} className={small} aria-label={`Change: ${x.title}`} onClick={() => setOpen(x.key)}>Change</Button><Button quiet icon={EyeOff} className={small} aria-label={`Take off: ${x.title}`} onClick={() => send(`${x.key}/turn`, { hidden: true })}>Take it off</Button></div>}</>}</li>)}</ul></Card>
            {p.hidden.length > 0 && <Card area="setup" title="Taken off" note="No agent sees these" className="mt-4"><ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">{p.hidden.map((x) => <li key={x.key} className={box}><Words p={x} />{x.waits ? <Pill area="day">A change waits</Pill> : <Button quiet icon={Eye} className={small} onClick={() => send(`${x.key}/turn`, { hidden: false })}>Bring it back</Button>}</li>)}</ul></Card>}
        </HqShell>
    );
}
