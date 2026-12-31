import { answersSay, goodShare, kinds, type DeskItem, type LibraryDesk } from '@bwm/domain/library';
import { router, useForm } from '@inertiajs/react';
import { BookOpenCheck, Lightbulb, Building2, Check, Copy, Library as Books, Stethoscope } from 'lucide-react';
import { useState } from 'react';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { Few } from '@/kit/few';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { DoctorLine, KindPill, Lines } from '@/kit/library';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import { Chips, small, taken, WordsForm, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

function ReadForm({ i }: { i: DeskItem }) {
    const form = useForm({ medical: i.care ? 'yes' : '', read: false as boolean });
    const e = form.errors as Record<string, string | undefined>;
    return (
        <form noValidate className="grid gap-3" onSubmit={(x) => { x.preventDefault(); form.transform((d) => ({ read: d.read, medical: d.medical === '' ? null : d.medical === 'yes' }) as never); form.post(`/hq/library/${i.id}/read`, { preserveScroll: true, onSuccess: (r) => { taken(r); } }); }}>
            <Chips label="Is it about care?" options={[['yes', 'Yes, a doctor reads it too'], ['no', 'No, only about work']]} value={form.data.medical} onPick={(v) => { form.setData('medical', v); form.clearErrors('medical'); }} error={e.medical} />
            {i.care && <p className="text-mute">It holds own words for people who give care, so a doctor has to read it.</p>}
            <div><label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.read} onChange={(x) => { form.setData('read', x.target.checked); form.clearErrors('read'); }} className="!size-6 !min-h-0 shrink-0" />I have read every line. No person, no phone, no price, and nothing that belongs to somebody else</label>{wrong(e.read)}</div>
            <Button type="submit" icon={Check} className="justify-self-start" disabled={form.processing}>{form.data.medical === 'yes' ? 'On to a doctor' : 'Centres may take it'}</Button>
        </form>
    );
}

function Waits({ i, today }: { i: DeskItem; today: string }) {
    const [no, setNo] = useState(false);
    return (
        <li data-testid="waits" className="grid content-start gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-center gap-2"><b className="min-w-0 flex-1 basis-40 font-head text-lg break-words">{i.title}</b><KindPill kind={i.kind} />{i.state === 'doctor' && <Pill area="day" icon={Stethoscope}>Waits for a doctor</Pill>}</div>
            <p className="break-words">{i.about}</p><p className="text-mute break-words">From {i.centre}, {day(i.sent)}. Other centres never see this name</p><Lines lines={i.lines} title={i.title} />
            {no ? <WordsForm path={`/hq/library/${i.id}/off`} name="why" label="Why not?" button="Say no" onDone={() => setNo(false)} /> : <>
                {i.state === 'waits' ? <ReadForm i={i} /> : i.mine ? <p>You have read it. Another person of HQ types which doctor has read it.</p> : <Few path={`/hq/library/${i.id}/doctor`} button="Centres may take it" onDone={() => setNo(false)} words={`Read by ${i.readBy ?? ''}. Now a registered doctor has read every line. Look up the number yourself.`} boxes={[{ key: 'name', label: 'Name of the doctor' }, { key: 'number', label: 'Number at the council', most: 40 }, { key: 'on', label: 'On which day?', date: { max: today }, first: today }]} />}
                <Button quiet className={`${small} justify-self-start`} aria-label={`Say no to ${i.title}`} onClick={() => setNo(true)}>Say no</Button></>}</li>
    );
}

export default function Library({ page: p, ...frame }: HqFrame & { page: LibraryDesk }) {
    const [off, setOff] = useState('');
    const series = [{ name: 'Sent to us', values: p.weeks.sent }, { name: 'Copies taken', values: p.weeks.taken }];
    const out = p.out.find((i) => i.id === off);
    return (
        <HqShell at="library" title="Library" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{p.waits.length ? `${p.waits.length} ${p.waits.length === 1 ? 'thing waits' : 'things wait'} for somebody to read` : 'Everything is read'}</h2><p className="mt-1 max-w-[62ch] text-lg">Centres lend their ways of working to each other. Nobody sees one before a person here has read every line.</p>{p.lessons && <Button quiet icon={Lightbulb} className="mt-4" onClick={() => router.visit('/hq/lessons')}>Lessons and starter sets</Button>}</section>
            <Tiles tiles={[{ area: 'day', icon: BookOpenCheck, value: String(p.waits.length), label: 'To read' }, { area: 'centres', icon: Books, value: String(p.numbers.out), label: 'On the shelf' }, { area: 'money', icon: Copy, value: String(p.numbers.taken), label: 'Copies taken' }, { area: 'support', icon: Building2, value: String(p.numbers.centres), label: 'Centres that took one' }]} />
            <Card area="day" title="To read" note="The one that waits longest is first" className="mt-4">{p.waits.length ? <ul className="grid items-start gap-3 lg:grid-cols-2">{p.waits.map((i) => <Waits key={`${i.id}${i.state}`} i={i} today={p.today} />)}</ul> : <p>Nothing waits.</p>}</Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]">
                <Card area="centres" title="On the shelf" note="New ones first">
                    {out && <div className="mb-3 rounded-2xl bg-k-tint p-3.5"><p className="font-semibold break-words">Take out "{out.title}"</p><DoctorLine i={out} /><WordsForm path={`/hq/library/${out.id}/off`} name="why" label="Why? Everybody with a copy reads it" button="Take it out" onDone={() => setOff('')} /></div>}
                    <List rows={p.out} id={(i) => i.id} caption="On the shelf" empty="Nothing yet." columns={[
                        { title: 'Name', cell: (i) => <span><b className="font-head text-lg break-words">{i.title}</b><span className="block text-mute break-words">{kinds[i.kind].one}. From {i.centre}</span></span> },
                        { title: 'Answers', cell: (i) => <span>{answersSay(i.says, p.least)}{goodShare(i.says) !== null && <span className="block text-mute">{goodShare(i.says)}%</span>}</span> },
                        { title: '', right: true, cell: (i) => (i.state === 'out' ? <Button quiet className={small} aria-label={`Take out: ${i.title}`} onClick={() => setOff(i.id)}>Take out</Button> : <Pill area="setup">Not offered</Pill>) },
                    ]} /></Card>
                <ChartCard title="By week" note="Last 8 weeks" first="Week of" labels={p.weeks.labels} series={series}><ColumnChart side labels={p.weeks.labels} series={series} label={`${p.weeks.sent.reduce((a, b) => a + b, 0)} were sent to us in 8 weeks, ${p.weeks.taken.reduce((a, b) => a + b, 0)} copies were taken.`} /></ChartCard>
            </div>
        </HqShell>
    );
}
