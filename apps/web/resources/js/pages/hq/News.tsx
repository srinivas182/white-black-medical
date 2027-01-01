import { router } from '@inertiajs/react';
import { ArrowLeft, Lightbulb, PenLine } from 'lucide-react';
import { useState } from 'react';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { day } from '@/kit/money';
import { Button, Card, Pill } from '@/kit/ui';

interface Piece { id: string; title: string; topic: string; day: string | null; state: 'draft' | 'asked' | 'agreed'; by: string; mine: boolean; note: string | null; outside: boolean; slug: string }
interface Props extends HqFrame { today: string; pieces: Piece[]; plan: { day: string; pieces: { id: string; title: string; state: string }[] }[]; ideas: { key: string; topic: string; title: string; text: string }[] }

const state = (p: Piece) => p.state === 'draft' ? <Pill area="day">{p.note ? 'Sent back' : 'Draft'}</Pill> : p.state === 'asked' ? <Pill area="support">{p.mine ? 'Waits for a second person' : 'Waits for your yes'}</Pill> : p.outside ? <Pill area="money">Online</Pill> : <Pill area="centres">Comes on {day(p.day!)}</Pill>;
const weekday = (d: string) => new Date(`${d}T12:00:00Z`).toLocaleDateString('en-GB', { weekday: 'short', timeZone: 'UTC' });

export default function News({ today, pieces, plan, ideas, ...frame }: Props) {
    const [show, setShow] = useState<'open' | 'online'>('open');
    const open = (id: string) => router.visit(`/hq/news/${id}`);
    const begin = (idea: string | null) => router.post('/hq/news', { idea });
    const gaps = plan.filter((d) => d.pieces.length === 0).length;
    const yours = pieces.filter((p) => p.state === 'asked' && !p.mine);
    const list = pieces.filter((p) => (show === 'online') === p.outside);
    return (
        <HqShell at="website" title="News" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-6">
                <div className="min-w-64 flex-1"><h2 className="text-3xl">{yours.length > 0 ? `${yours.length} ${yours.length === 1 ? 'piece waits' : 'pieces wait'} for your yes` : gaps === 0 ? 'Every day of the next two weeks has a piece' : `${gaps} of the next ${plan.length} days ${gaps === 1 ? 'is' : 'are'} empty`}</h2>
                    <p className="mt-1 text-lg">{yours.length > 0 ? 'Read it. Is each word true? Then say yes.' : 'Begin with a draft of ours, change it, and let a second person look. It comes online by itself on its day.'}</p></div>
                <div className="flex flex-wrap gap-2.5 max-sm:w-full max-sm:*:flex-auto">{yours[0] ? <Button onClick={() => open(yours[0]!.id)}>Read the first one</Button> : <Button icon={PenLine} onClick={() => begin(null)}>Write a new piece</Button>}<Button quiet icon={ArrowLeft} onClick={() => router.visit('/hq/website')}>Pages</Button></div>
            </section>
            <Card title="The next two weeks" note="One piece a day is enough. An empty day is no harm." className="mt-4">
                <ol className="grid gap-2 sm:grid-cols-2 lg:grid-cols-7">{plan.map((d) => (
                    <li key={d.day} className={`min-h-28 rounded-2xl border-[1.5px] p-3 ${d.pieces.length > 0 ? 'border-transparent bg-[#e2f5ec]' : 'border-dashed border-line'}`}>
                        <p className="font-semibold">{d.day === today ? 'Today' : `${weekday(d.day)} ${Number(d.day.slice(8))}`}</p>
                        {d.pieces.length === 0 ? <p className="text-mute">Empty</p> : <ul className="grid gap-1">{d.pieces.map((p) => <li key={p.id}><button type="button" onClick={() => open(p.id)} className="min-h-11 w-full text-left font-semibold underline decoration-1 underline-offset-4">{p.title}</button>{p.state !== 'agreed' && <span className="block text-sm">Not agreed yet</span>}</li>)}</ul>}
                    </li>
                ))}</ol>
            </Card>
            <div className="mt-4 grid items-start gap-4 xl:grid-cols-2">
                <Card title="What we have" action={<div className="flex gap-2" role="group" aria-label="Which ones">{([['open', 'Not online yet'], ['online', 'Online']] as const).map(([k, n]) => <button key={k} type="button" aria-pressed={show === k} onClick={() => setShow(k)} className={`min-h-11 rounded-full px-4 font-semibold ${show === k ? 'bg-ink text-white' : 'border-[1.5px] border-line'}`}>{n}</button>)}</div>}>
                    {list.length === 0 ? <p>{show === 'online' ? 'No piece is online yet.' : 'Nothing is open. Begin with a draft beside.'}</p> : <ul className="grid gap-2">{list.map((p) => <li key={p.id} className="flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] border-line p-3"><span className="min-w-48 flex-1"><b className="block">{p.title}</b><span className="text-mute">{p.topic}{p.day && `, ${day(p.day)}`}, written by {p.by}</span>{p.note && <span className="block">Sent back: {p.note}</span>}</span>{state(p)}<Button quiet aria-label={`Open ${p.title}`} onClick={() => open(p.id)}>Open</Button></li>)}</ul>}
                </Card>
                <Card title="Drafts that you can begin with" note="Written by us. Read each word before you use one.">
                    {ideas.length === 0 ? <p>All of them are used. Write the next one yourself, or ask us for more.</p> : <ul className="grid gap-2">{ideas.map((i) => <li key={i.key} className="flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] border-line p-3"><Lightbulb size={22} aria-hidden className="shrink-0" /><span className="min-w-48 flex-1"><b className="block">{i.title}</b><span className="text-mute">{i.topic}. {i.text}</span></span><Button quiet aria-label={`Begin with ${i.title}`} onClick={() => begin(i.key)}>Begin</Button></li>)}</ul>}
                </Card>
            </div>
        </HqShell>
    );
}
