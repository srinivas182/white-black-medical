import { dotted, doubtWords, share, trialHead, tryResults, type TrialBoard, type TrialRow, type TryResult } from '@bwm/domain/words';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, CircleHelp, MessageCircleQuestion, Pencil, UsersRound, X } from 'lucide-react';
import { useState } from 'react';
import { BarList, ChartCard } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

const icons = { yes: Check, partly: CircleHelp, no: X } as const;

/** One person, some texts. The list stays the same while somebody reads, also when others try at the same time. */
function Sitting({ b, onDone }: { b: TrialBoard; onDone: () => void }) {
    const [round] = useState<TrialRow[]>(b.next);
    const [person] = useState(() => crypto.randomUUID());
    const [n, setN] = useState(0);
    const form = useForm({ said: '' });
    const r = round[n];
    if (!r) return <Card area="money" title="Thank you" note="Give the person something to drink, and say what will change" className="mt-4"><Button onClick={onDone}>{round.length ? 'Close' : 'Back'}</Button></Card>;
    const save = (result: TryResult) => { form.transform((d) => ({ ...d, result, person, mark: r.mark })); form.post(`/hq/words/${b.lang}/${r.id}/try`, { preserveScroll: true, preserveState: true, onSuccess: () => { form.setData('said', ''); setN(n + 1); } }); };
    return (
        <Card area="centres" title={`Text ${n + 1} of ${round.length}`} note="Show the phone. Ask: what does this say, in your own words? Do not help, and do not nod" className="mt-4">
            <p lang={b.lang} className="rounded-2xl bg-k-tint p-5 text-2xl break-words">{dotted(r.text)}</p>
            {b.lang !== 'en' && <details className="mt-2"><summary className="flex min-h-11 cursor-pointer items-center font-semibold">Only for you: the English</summary><p className="break-words">{dotted(r.en)}</p></details>}
            <div className="mt-3"><Field label="What did the person think it says? (you can leave it empty)" htmlFor="t-said" error={form.errors.said}><textarea id="t-said" rows={2} maxLength={300} value={form.data.said} onChange={(e) => form.setData('said', e.target.value)} /></Field></div>
            <p className="mt-2 text-mute">No name, and nothing about the health of the person.</p>
            <div className="mt-3 grid gap-2.5 sm:grid-cols-3">{(Object.entries(tryResults) as [TryResult, string][]).map(([k, w]) => <Button key={k} quiet icon={icons[k]} className="min-h-14" disabled={form.processing} onClick={() => save(k)}>{w}</Button>)}</div>
            <Button quiet className={`${small} mt-3`} onClick={onDone}>Stop here</Button>
        </Card>
    );
}

export default function WordTrialsPage({ board: b, ...frame }: HqFrame & { board: TrialBoard }) {
    const [on, setOn] = useState(false);
    const head = trialHead(b);
    const title = b.langs.find((l) => l.key === b.lang)?.title ?? b.lang;
    const go = (lang: string, place: string) => router.get(`/hq/words/${lang}/trials`, place ? { place } : {}, { preserveScroll: true });
    // While somebody reads, nothing else stands on the page: no other text, and no number.
    if (on) return <HqShell at="words" title="Try the words" frame={frame}><Sitting b={b} onDone={() => { setOn(false); router.reload(); }} /></HqShell>;
    const results = [{ name: 'Understood', value: b.numbers.yes }, { name: 'Partly or not', value: b.numbers.answers - b.numbers.yes }];
    return (
        <HqShell at="words" title="Try the words" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit(b.lang === 'en' ? '/hq/words' : `/hq/words/${b.lang}`)}>Languages</Button></div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><p className="font-semibold">{title}</p><h2 className="text-3xl break-words">{head.title}</h2><p className="mt-1 max-w-[62ch] text-lg">{head.text}</p></div>
                {b.next.length > 0 && <Button icon={UsersRound} className="min-h-14 max-sm:w-full" onClick={() => setOn(true)}>Sit down with a person</Button>}</section>
            <div className="mt-4 grid gap-3 sm:grid-cols-2">
                <Field label="Language" htmlFor="t-lang"><select id="t-lang" value={b.lang} onChange={(e) => go(e.target.value, b.place)}>{b.langs.map((l) => <option key={l.key} value={l.key}>{l.title}</option>)}</select></Field>
                <Field label="Where it stands" htmlFor="t-place"><select id="t-place" value={b.place} onChange={(e) => go(b.lang, e.target.value)}><option value="">Everywhere</option>{b.places.map((p) => <option key={p.key} value={p.key}>{p.title}</option>)}</select></Field>
            </div>
            <Tiles tiles={[
                { area: 'money', icon: Check, value: b.numbers.answers ? `${share(b.numbers.yes, b.numbers.answers)}%` : 'None yet', label: 'Understood', note: `${b.numbers.answers} answers` }, { area: 'centres', icon: UsersRound, value: String(b.numbers.people), label: 'People who tried', note: 'In this language' },
                { area: 'day', icon: Pencil, value: String(b.numbers.tried), label: 'Texts tried', note: `Of ${b.numbers.texts}` }, { area: 'support', icon: MessageCircleQuestion, value: String(b.numbers.doubts), label: 'Told by patients', note: b.on ? 'We do not know who' : 'Turned off under Updates' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.6fr_1fr]">
                <Card title="Not clear" note="Most answers on top. A few people already show the big problems">
                    {b.bad.length ? <ul className="grid gap-3">{b.bad.map((r) => (
                        <li key={r.id} data-testid="unclear" className="rounded-2xl border-[1.5px] border-line p-3.5">
                            <div className="flex flex-wrap items-center gap-2"><span className="min-w-0 flex-1 text-mute">{r.place}</span>{r.careful && <Pill area="control">Health or consent</Pill>}</div>
                            <p lang={b.lang} className="mt-1 text-lg font-semibold break-words">{r.text}</p>{b.lang !== 'en' && <p className="text-mute break-words">{r.en}</p>}
                            {r.yes + r.partly + r.no > 0 && <p className="mt-1.5"><b>{r.yes} understood</b>, {r.partly} partly, {r.no} not</p>}
                            {r.said.length > 0 && <ul className="mt-1.5 grid gap-1">{r.said.map((s, i) => <li key={i} className="rounded-xl bg-k-tint px-3 py-2 break-words">{s}</li>)}</ul>}
                            {Object.keys(r.doubts).length > 0 && <p className="mt-1.5">Patients: {doubtWords(r.doubts)}</p>}
                            {b.lang === 'en' ? <p className="mt-1.5 text-mute">The English stands in the program. Tell the technical team.</p> : <Button quiet icon={Pencil} className={`${small} mt-2.5`} aria-label={`Write it simpler: ${r.en}`} onClick={() => router.get(`/hq/words/${b.lang}`, { find: r.en.slice(0, 80) })}>Write it simpler</Button>}
                        </li>
                    ))}</ul> : <p>None.</p>}
                </Card>
                <div className="grid min-w-0 gap-4">
                    <ChartCard title="Answers" note="Of the texts as they stand now. After a change they begin again" first="Answer" labels={results.map((r) => r.name)} series={[{ name: 'Answers', values: results.map((r) => r.value) }]}>{b.numbers.answers ? <BarList rows={results} /> : <p>Nothing to count yet.</p>}</ChartCard>
                    <Card title="How to do it"><ol className="grid list-decimal gap-1.5 pl-5"><li>Ask people who really use a clinic, also some who read little.</li><li>Say: we test our words, not you. You can stop at any time.</li><li>Show one text. Ask what it says, in their own words.</li><li>Write down what they say. Do not explain it before.</li></ol></Card>
                </div>
            </div>
        </HqShell>
    );
}
