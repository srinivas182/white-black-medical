import { talkKinds, tookWords, type TalkBoard } from '@bwm/domain/talk';
import { router } from '@inertiajs/react';
import { Clock, MessagesSquare, Search, ThumbsUp, UserRound } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard } from '@/kit/charts';
import type { CentreFrame } from '@/kit/page';
import { TalkCard } from '@/kit/talks';
import { Tiles } from '@/kit/Tiles';
import { Button, Card } from '@/kit/ui';

export default function Talks({ board: b, ...frame }: CentreFrame & { board: TalkBoard }) {
    const n = b.numbers;
    const back = b.mine.filter((t) => t.state === 'advised').length;
    const kinds = b.kinds.map((k) => ({ name: talkKinds[k.name].title, value: k.value }));
    return (
        <CentreShell at="talks" title="Ask others" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{n.toMe > 0 ? `${n.toMe} ${n.toMe === 1 ? 'question waits' : 'questions wait'} for you` : back > 0 ? `${back === 1 ? 'An answer is' : `${back} answers are`} here` : 'Two heads know more'}</h2><p className="mt-1 text-lg">{n.toMe > 0 || back > 0 ? 'Who asked is waiting to go on.' : 'Open a patient, and ask a colleague or a doctor elsewhere.'}</p></div>
                <Button icon={Search} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/centre/patients')}>Ask about a patient</Button>
            </section>
            <p className="mt-4 rounded-3xl bg-[#fde7ea] p-4"><b>Not for an emergency.</b> If somebody is in danger now, call. Do not wait for an answer here.</p>
            <Tiles tiles={[
                { area: 'support', icon: UserRound, value: String(n.toMe), label: 'Wait for you' }, { area: 'centres', icon: MessagesSquare, value: String(n.open), label: 'Your open questions' },
                { area: 'day', icon: Clock, value: tookWords(n.hours), label: 'Until an answer', note: 'Half come faster, 90 days' }, { area: 'money', icon: ThumbsUp, value: n.used === null ? 'None yet' : `${n.used}%`, label: 'Advice was used', note: 'All or a part of it' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="support" title="You are asked">{b.toMe.length === 0 ? <p>Nobody waits for you.</p> : <ul className="grid gap-2.5">{b.toMe.map((t) => <TalkCard key={t.id} t={t} side="theirs" />)}</ul>}</Card>
                <Card area="centres" title="You asked">{b.mine.length === 0 ? <p>No open question.</p> : <ul className="grid gap-2.5">{b.mine.map((t) => <TalkCard key={t.id} t={t} side="mine" />)}</ul>}</Card>
                <Card title="Finished">{b.old.length === 0 ? <p>Nothing yet.</p> : <ul className="grid gap-2.5">{b.old.map((t) => <TalkCard key={t.id} t={t} side={t.by === frame.me.name ? 'mine' : 'theirs'} />)}</ul>}</Card>
                <ChartCard title="Who is asked" note="In the whole centre, 90 days" first="Who" labels={kinds.map((k) => k.name)} series={[{ name: 'Questions', values: kinds.map((k) => k.value) }]}><BarList rows={kinds} /></ChartCard>
            </div>
        </CentreShell>
    );
}
