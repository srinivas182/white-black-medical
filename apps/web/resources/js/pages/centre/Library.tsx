import { kinds, saysWords, sentSays, shelf, type BeforePage, type Kind, type LibraryPage, type Order, type Says, type ShelfItem } from '@bwm/domain/library';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, Copy, HandHeart, Library as Books, Lightbulb, Search, SlidersHorizontal, Send, ThumbsUp, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { Few } from '@/kit/few';
import { DoctorLine, Helps, KindPill, kindIcons, Lines } from '@/kit/library';
import { StarterCard, TellLesson } from '@/kit/lessons';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { chip } from '@/kit/passport';
import { small, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, IconBox, Pill } from '@/kit/ui';

/** Everything that would go out stands here, before anybody can send it. */
function Before({ b }: { b: BeforePage }) {
    const form = useForm({ kind: b.kind, thing: b.id, title: b.title, about: '', seen: b.seen, ours: false as boolean, nobody: false as boolean });
    const e = form.errors as Record<string, string | undefined>;
    const tick = (key: 'ours' | 'nobody', words: string) => <div><label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data[key]} onChange={(x) => { form.setData(key, x.target.checked); form.clearErrors(key); }} className="!size-6 !min-h-0 shrink-0" />{words}</label>{wrong(e[key])}</div>;
    return (
        <Card area="store" title="This goes out, and nothing else" note="Read each line as if you were a stranger" className="mt-4"><form noValidate className="grid gap-4" onSubmit={(x) => { x.preventDefault(); form.post('/centre/library', { preserveScroll: 'errors' }); }}>
            <Lines lines={b.lines} title={b.title} />
            {b.care && <p className="rounded-2xl bg-[#fff1cf] p-3.5">There are own words for people who give care in it. A registered doctor reads it before others see it.</p>}
            <Field label="Name for others" htmlFor="l-title" error={e.title}><input id="l-title" maxLength={80} autoComplete="off" value={form.data.title} onChange={(x) => { form.setData('title', x.target.value); form.clearErrors('title'); }} /></Field>
            <Field label="For whom is it, and what is better with it?" htmlFor="l-about" error={e.about}><textarea id="l-about" rows={3} maxLength={400} value={form.data.about} onChange={(x) => { form.setData('about', x.target.value); form.clearErrors('about'); }} /></Field>
            {tick('nobody', 'No patient, no colleague, no phone number and no price stands in it')}{tick('ours', 'We wrote it ourselves. It is no list that somebody sells or owns')}
            {wrong(e.seen)}
            <div className="flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/library')}>Do not send</Button><Button type="submit" icon={Send} disabled={form.processing}>Send it to the library</Button></div>
            <p className="text-mute">Our team knows that it comes from you, so we can ask. Other centres never do.</p></form></Card>
    );
}

function One({ i, least }: { i: ShelfItem; least: number }) {
    const [open, setOpen] = useState(false);
    const [take, setTake] = useState(false);
    return (
        <li data-testid="item" className="grid content-start gap-2.5 rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-start gap-3"><IconBox icon={kindIcons[i.kind]} area={kinds[i.kind].area} /><div className="min-w-0 flex-1 basis-44"><b className="font-head text-lg break-words">{i.title}</b><p className="text-mute">{kinds[i.kind].one}{i.kind !== 'lesson' && `, ${i.lines.length} lines`}</p></div>{i.taken && <Pill area="money" icon={Check}>{i.kind === 'lesson' ? 'You try it' : 'You have a copy'}</Pill>}</div>
            <p className="break-words">{i.about}</p><DoctorLine i={i} /><Helps a={i.says} least={least} />
            {open && <Lines lines={i.lines} title={i.title} />}
            {take ? <Few path={`/centre/library/${i.id}/take`} button="Make my copy" onDone={() => setTake(false)} words="It is a copy and not in use. You read it, change it and switch it on yourself." boxes={[{ key: 'name', label: 'Name with you', first: i.title, most: 80 }]} />
                : <div className="flex flex-wrap gap-2"><Button quiet className={small} aria-expanded={open} aria-label={`${open ? 'Close' : 'Read'}: ${i.title}`} onClick={() => setOpen(!open)}>{open ? 'Close' : 'Read every line'}</Button>{!i.own && i.kind === 'lesson' && !i.taken && <Button icon={Lightbulb} className={small} aria-label={`We try it: ${i.title}`} onClick={() => router.post(`/centre/library/${i.id}/take`, { name: i.title }, { preserveScroll: true })}>We try it</Button>}{!i.own && i.kind !== 'lesson' && <Button quiet={!!i.taken} icon={Copy} className={small} aria-label={`Take a copy: ${i.title}`} onClick={() => setTake(true)}>{i.taken ? 'One more copy' : 'Take a copy'}</Button>}</div>}
            {i.taken && !i.own && <fieldset><legend className="mb-1 font-semibold">Does it help you?</legend><div className="flex flex-wrap gap-2">{(Object.keys(saysWords) as Says[]).map((s) => <button key={s} type="button" aria-pressed={i.said === s} className={chip(i.said === s)} onClick={() => router.post(`/centre/library/${i.id}/say`, { says: s }, { preserveScroll: true })}>{saysWords[s]}</button>)}</div></fieldset>}</li>
    );
}

export default function Library({ page: p, before: b, ...frame }: CentreFrame & { page: LibraryPage; before: BeforePage | null }) {
    const [kind, setKind] = useState<Kind | 'all'>('all');
    const [order, setOrder] = useState<Order>('helps');
    const [find, setFind] = useState('');
    const [tell, setTell] = useState(false);
    const rows = shelf(p.items, kind, find, order);
    const copies = p.items.filter((i) => i.taken !== null);
    const silent = copies.filter((i) => i.said === null && !i.own).length;
    return (
        <CentreShell at="library" title="Library" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{b ? `Do you want to lend "${b.title}"?` : 'What works in other centres'}</h2><p className="mt-1 max-w-[62ch] text-lg">{b ? 'Nothing is sent yet.' : 'Take a copy, change it, and switch it on when it fits. People of our team have read each one before.'}</p>{!b && p.more && !tell && <div className="mt-4 flex flex-wrap gap-2.5"><Button icon={Lightbulb} onClick={() => setTell(true)}>Tell a lesson</Button><Button quiet icon={SlidersHorizontal} onClick={() => router.visit('/centre/library/choices')}>How others set it</Button></div>}</section>
            {!b && p.more && tell && <TellLesson m={p.more} onDone={() => setTell(false)} />}
            {!b && p.more?.sets.map((s) => <StarterCard key={s.id} s={s} />)}
            {b ? <Before key={b.id} b={b} /> : <>
                <Tiles tiles={[{ area: 'centres', icon: Books, value: String(p.items.length), label: 'To take' }, { area: 'money', icon: Copy, value: String(copies.length), label: 'Copies you have' }, { area: 'day', icon: ThumbsUp, value: String(silent), label: 'Wait for your answer', note: 'does it help?' }, { area: 'support', icon: HandHeart, value: String(p.sent.filter((s) => s.state === 'out').length), label: 'You lend to others' }]} />
                {p.gone.length > 0 && <section aria-label="Taken out" className="mt-4 rounded-3xl bg-[#ffe9e5] p-4"><h2 className="flex items-center gap-2 text-xl"><TriangleAlert aria-hidden />You have a copy of something that we took out</h2><ul className="mt-2 grid gap-1.5">{p.gone.map((g) => <li key={g.id} className="break-words"><b>{g.title}</b>{g.on && `, ${day(g.on)}`}: {g.why}</li>)}</ul><p className="mt-2">Look at your copy, and decide if you still want it.</p></section>}
                <Card area="centres" title="The shelf" note={`Answers show from ${p.least} centres on, without names`} className="mt-4">
                    <div className="grid items-end gap-3 sm:grid-cols-2"><Field label="Find" htmlFor="l-find"><input id="l-find" value={find} placeholder="Word in the name or in a line" onChange={(e) => setFind(e.target.value)} /></Field><Field label="Order" htmlFor="l-order"><select id="l-order" value={order} onChange={(e) => setOrder(e.target.value as Order)}><option value="helps">What helps most first</option><option value="new">New ones first</option><option value="title">By name</option></select></Field></div>
                    <div role="group" aria-label="Which kind" className="my-3 flex flex-wrap gap-2">{(['all', ...p.kinds] as (Kind | 'all')[]).map((k) => <button key={k} type="button" aria-pressed={kind === k} className={chip(kind === k)} onClick={() => setKind(k)}>{k === 'all' ? 'All' : kinds[k].many}</button>)}</div>
                    {rows.length ? <ul className="grid items-start gap-3 lg:grid-cols-2">{rows.map((i) => <One key={i.id} i={i} least={p.least} />)}</ul> : <p className="flex items-start gap-3 rounded-2xl bg-k-tint p-4"><Search aria-hidden className="shrink-0" />{p.items.length ? 'Nothing fits. Try another word.' : 'The shelf is empty. Yours can be the first one.'}</p>}
                </Card>
                <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                    {p.kinds.some((k) => k !== 'lesson') && <Card area="store" title="Lend something of yours" note="You see every word before it goes out">{p.mine.length ? <ul className="grid gap-2">{p.mine.map((m) => <li key={m.id} className="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-2 last:border-0 last:pb-0"><span className="min-w-0 flex-1 break-words"><b>{m.title}</b><span className="block text-mute">{kinds[m.kind].one}</span></span><Button quiet icon={Send} className={small} aria-label={`Look at it before sending: ${m.title}`} onClick={() => router.visit(`/centre/library/before/${m.kind}/${m.id}`)}>Look at it</Button></li>)}</ul> : <p>You have nothing in use yet that others could take: no steps, no list and no report.</p>}</Card>}
                    <Card area="day" title="What you have sent">{p.sent.length ? <ul className="grid gap-2">{p.sent.map((s) => <li key={s.id} className="border-b border-line pb-2 last:border-0 last:pb-0"><div className="flex flex-wrap items-center gap-2"><b className="min-w-0 flex-1 basis-40 break-words">{s.title}</b><KindPill kind={s.kind} /><Pill area={sentSays[s.state][1]}>{sentSays[s.state][0]}</Pill></div>{s.why && <p className="break-words">{s.why}</p>}{s.state === 'out' && <Helps a={s.says} least={p.least} />}{['waits', 'doctor', 'out'].includes(s.state) && <Button quiet className={`${small} mt-1.5`} aria-label={`Take it back: ${s.title}`} onClick={() => router.post(`/centre/library/${s.id}/back`, {}, { preserveScroll: true })}>Take it back</Button>}</li>)}</ul> : <p>Nothing yet.</p>}</Card>
                </div></>}
        </CentreShell>
    );
}
