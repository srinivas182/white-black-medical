import { callSays, linkSays, seconds, type LinkPage } from '@bwm/domain/claims';
import { startNeeds, type StartNeed } from '@bwm/domain/claim-start';
import { router } from '@inertiajs/react';
import { ArrowLeft, CircleAlert, FileCheck2, Hourglass, MessageCircleQuestion, Settings, Timer } from 'lucide-react';
import { useEffect } from 'react';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { CentreShell } from '@/kit/CentreShell';
import { when } from '@/kit/lab';
import type { CentreFrame } from '@/kit/page';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

/** What is missing before the first real claim. HQ opens a centre, never the program by itself. */
function Before({ needs }: { needs: StartNeed[] }) {
    const mine = needs.filter((n) => startNeeds[n].who === 'centre');
    return (
        <Card area="day" title="Before your first real claim" note="HQ opens each centre. Until then you send by hand, as before" className="mt-4">
            {needs.length === 0 ? <p>Nothing is missing. Ask HQ to open your centre.</p> : <ul className="grid gap-2.5 lg:grid-cols-2">{[...mine, ...needs.filter((n) => !mine.includes(n))].map((n) => <li key={n} className="rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-start justify-between gap-2"><b className="min-w-0 flex-1 break-words">{startNeeds[n].title}</b><Pill area={startNeeds[n].who === 'hq' ? 'control' : 'day'}>{startNeeds[n].who === 'hq' ? 'HQ does it' : 'You do it'}</Pill></div><p className="mt-1 text-mute">{startNeeds[n].todo}</p></li>)}</ul>}
        </Card>
    );
}

/** What went to the medical aids and came back. Names stand here, illnesses never. */
export default function ClaimLink({ page: p, mayConnect, ...frame }: CentreFrame & { page: LinkPage; mayConnect: boolean }) {
    const n = p.numbers;
    const series = [{ name: 'Answered', values: p.days.answered }, { name: 'No answer', values: p.days.silent }];
    const state = p.works ? p.state : 'off';
    // The test switch needs no yes of HQ.
    const waits = p.start != null && !p.start.needs.includes('test_only');
    useEffect(() => { if (n.waiting === 0) return; const t = setInterval(() => router.reload({ only: ['page'] }), 10_000); return () => clearInterval(t); }, [n.waiting]);
    return (
        <CentreShell at="claims" title="Link to the medical aids" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/claims')}>All claims</Button></div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{state === 'works' ? (waits ? 'The link works, and HQ has not opened your centre yet' : 'The link works') : state === 'down' ? 'The medical aids do not answer' : 'The link is not connected'}</h2>
                    <p className="mt-1 text-lg">{state === 'works' && waits ? 'Send your claims by hand until then, as before.' : state === 'works' ? 'The program asks by itself when somebody books, and takes finished claims there.' : state === 'down' ? `Since ${p.downSince ? when(p.downSince) : 'a short time ago'}. Nothing is lost: we try again by ourselves.` : 'Until then you ask and send by hand, as before. Nothing is lost.'}</p>
                    <p className="mt-2"><Pill area={linkSays[state].area}>{linkSays[state].words}</Pill>{p.workedAt && <span className="ml-2">Last answer {when(p.workedAt)}</span>}</p></div>
                {state === 'off' && mayConnect && <Button icon={Settings} className="max-sm:w-full" onClick={() => router.visit('/centre/integrations')}>Connect it under Integrations</Button>}
            </section>
            {p.start && <Before needs={p.start.needs as StartNeed[]} />}
            <Tiles tiles={[{ area: 'centres', icon: MessageCircleQuestion, value: String(n.asked), label: 'Members asked', note: '14 days' }, { area: 'money', icon: FileCheck2, value: String(n.sent), label: 'Claims answered', note: '14 days' }, { area: 'day', icon: Hourglass, value: String(n.waiting), label: 'Wait for an answer' }, { area: 'setup', icon: Timer, value: n.ms === null ? 'None yet' : seconds(n.ms), label: 'Time for an answer', note: 'The middle one' }]} />
            {p.open.length > 0 && <Card area="support" title="No answer yet" note="We try 6 times in about 6 hours. After that a person decides" className="mt-4"><ul className="grid gap-2.5 lg:grid-cols-2">{p.open.map((j, i) => <li key={i} className={`rounded-2xl border-[1.5px] p-3.5 ${j.state === 'lost' ? 'border-bad bg-[#fff5f6]' : 'border-line'}`}><div className="flex flex-wrap items-start justify-between gap-2"><div className="min-w-0"><b className="font-head text-lg break-words">{j.patient}</b><p>{j.kind === 'send' ? 'Claim' : 'Is this person a member?'}, since {when(j.at)}</p></div>{j.state === 'lost' ? <Pill area="support" icon={CircleAlert}>{j.kind === 'send' ? 'You decide' : 'Ask by hand'}</Pill> : <Pill area="day">Try {j.tries + 1}</Pill>}</div><p className="mt-1 text-mute">{j.note}{j.next && ` Next try ${when(j.next)}.`}</p><Button quiet className={`mt-2 ${small}`} aria-label={`Open ${j.kind === 'send' ? 'the claim' : 'the medical aid'} of ${j.patient}`} onClick={() => router.visit(j.claimId ? `/centre/claims/${j.claimId}` : `/centre/claims/patients/${j.patientId}`)}>Open</Button></li>)}</ul></Card>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1fr_1.2fr]">
                <ChartCard title="Answers" note="Last 14 days" first="Day" labels={p.days.labels} series={series}><ColumnChart label="Answers" labels={p.days.labels} series={series} /></ChartCard>
                <Card title="The last ones" note="No illness stands here, and nobody can change these lines">{p.log.length ? <ul className="grid gap-2">{p.log.map((c) => <li key={c.id} className="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-2 last:border-0"><span className="min-w-0 break-words"><b>{c.patient}</b><span className="block text-mute">{when(c.at)}, {seconds(c.ms)}</span></span><Pill area={c.result === 'yes' ? 'money' : c.result === 'no' ? 'day' : c.result === 'new' ? 'setup' : 'support'}>{callSays(c)}</Pill></li>)}</ul> : <p>Nothing went out yet.</p>}</Card>
            </div>
        </CentreShell>
    );
}
