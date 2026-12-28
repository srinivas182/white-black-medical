import { needs } from '@bwm/domain/result-watch';
import { articles, courses, reachWords, teachHead, type TeachReportPage } from '@bwm/domain/teach';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, CalendarPlus, GraduationCap, HeartHandshake, Megaphone, PhoneCall, ThumbsDown } from 'lucide-react';
import { useState } from 'react';
import { BarList } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { when } from '@/kit/lab';
import { day } from '@/kit/money';
import { small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

function NewsForm({ onDone }: { onDone: () => void }) {
    const form = useForm({ title: '', words: '', key: crypto.randomUUID() });
    return (
        <form noValidate className="mb-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post('/hq/training/results', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="What is new?" htmlFor="n-title" error={form.errors.title}><input id="n-title" maxLength={80} autoComplete="off" value={form.data.title} onChange={(e) => { form.setData('title', e.target.value); form.clearErrors('title'); }} /></Field>
            <Field label="In a few simple words" htmlFor="n-words" error={form.errors.words}><textarea id="n-words" rows={4} maxLength={600} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Show it to the champions</Button></div>
        </form>
    );
}

/** Who knows how orders and results work, where training and trouble meet, and which answers fail. */
export default function Teaching({ page: p, ...frame }: HqFrame & { page: TeachReportPage }) {
    const [most, setMost] = useState(6);
    const [write, setWrite] = useState(false);
    const head = teachHead(p);
    const n = p.numbers;
    const judged = p.answers.filter((a) => a.yes !== null);
    const title = (key: string) => articles.find((a) => a.key === key)?.title ?? key;
    const shown = p.courses.filter((c) => c.all !== null);
    return (
        <HqShell at="training" title="Lessons about results" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/hq/training')}>Training</Button></div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{head.title}</h2><p className="mt-1 max-w-[62ch] text-lg">{head.text}</p>{p.counted && <p className="mt-2 text-mute">Counted {when(p.counted)}. HQ never sees who has done what.</p>}</div>
                {p.calls.length > 0 && <Button icon={CalendarPlus} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/hq/training')}>Plan a training</Button>}</section>
            <Tiles tiles={[
                { area: 'money', icon: GraduationCap, value: `${n.trained} of ${n.centres}`, label: 'Centres trained', note: `${n.begun} have begun` }, { area: 'support', icon: HeartHandshake, value: `${n.withChampion} of ${n.centres}`, label: 'With a champion', note: 'Said yes themselves' },
                { area: 'day', icon: PhoneCall, value: String(p.calls.length + p.callsMore), label: 'Centres to call', note: 'Something is missing' }, { area: 'store', icon: ThumbsDown, value: String(judged.filter((a) => a.yes! < 50).length), label: 'Answers that fail', note: 'Under half say yes' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]">
                <Card area="day" title="Where training and trouble meet" note="They have the functions and cannot use all of them. Nobody trained stands first">
                    {p.calls.length ? <><ul className="grid gap-2.5">{p.calls.slice(0, most).map((c) => { const r = reachWords[c.reach]; return (
                        <li key={c.id} className="rounded-2xl border-[1.5px] border-line p-3.5" data-testid="call"><div className="flex flex-wrap items-start justify-between gap-2"><b className="min-w-0 flex-1 font-head text-lg break-words">{c.name}</b><Pill area={r.area}>{r.title}</Pill></div>
                            <p><b>Missing:</b> {c.needs.map((k) => needs[k].title).join('. ')}.</p><p>{r.todo}</p>{c.champion && <p className="text-mute">Champion: {c.champion}</p>}</li>
                    ); })}</ul>
                        {p.calls.length > most && <Button quiet className="mt-3 w-full" onClick={() => setMost(most + 10)}>Show {Math.min(10, p.calls.length - most)} more</Button>}{p.callsMore > 0 && <p className="mt-2 text-mute">And {p.callsMore} more centres.</p>}</> : <p>Nowhere. Every centre can use what it has.</p>}
                </Card>
                <div className="grid gap-4">
                    <Card title="Courses" note="Centres where everybody has done it">
                        {shown.length > 0 && <BarList max={100} format={(v) => `${v}%`} rows={shown.map((c) => ({ name: courses.find((x) => x.key === c.key)?.title ?? c.key, value: Math.floor((100 * c.all!) / c.centres), note: `${c.all} of ${c.centres}` }))} />}
                        {shown.length < p.courses.length && <p className={shown.length ? 'mt-3 text-mute' : ''}>{shown.length ? 'The others stay' : 'The numbers stay'} hidden until {p.leastCentres} centres need the course.</p>}
                    </Card>
                    <Card area="store" title="Did our answers help?" note={`Of 100 people. From ${p.enoughVotes} people on`}>
                        {judged.length ? <BarList max={100} format={(v) => `${v}%`} rows={judged.slice(0, 8).map((a) => ({ name: title(a.key), value: a.yes!, note: `${a.votes} said it` }))} /> : <p>Too few people have said yes or no.</p>}
                    </Card>
                </div>
                <Card area="support" title="Champions" note="Only who said yes. Use the name only for this">
                    {write ? <NewsForm onDone={() => setWrite(false)} /> : <Button quiet icon={Megaphone} className={`${small} mb-3`} onClick={() => setWrite(true)}>Write news for them</Button>}
                    {p.champions.length ? <ul className="grid gap-2 sm:grid-cols-2">{p.champions.map((c, i) => <li key={`${c.centre}${i}`} className="rounded-2xl border-[1.5px] border-line p-3"><b className="block break-words">{c.name}</b><span className="block break-words">{c.centre}</span><span className="text-mute">Since {day(c.since)}</span></li>)}</ul> : <p>Nobody has said yes yet.</p>}
                    {p.news.length > 0 && <><h3 className="mt-4 text-lg">What they read</h3><ul className="mt-2 grid gap-2">{p.news.map((x) => <li key={x.id} className="rounded-2xl bg-k-tint p-3"><b className="break-words">{x.title}</b><p className="break-words">{x.words}</p><p className="text-mute">{day(x.day)}, {x.by}</p></li>)}</ul></>}
                </Card>
                <Card title="Looked for, and not found" note={`Only what ${p.leastPeople} people in ${p.leastPlaces} centres told us`}>{p.wishes.length ? <BarList rows={p.wishes} /> : <p>Nothing yet. Rare words are never shown here, and they are thrown away.</p>}</Card>
            </div>
        </HqShell>
    );
}
