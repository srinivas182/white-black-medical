import { land } from '@bwm/domain/place';
import { useForm } from '@inertiajs/react';
import { BadgeCheck, Check, ExternalLink, FlaskConical, Power, TriangleAlert } from 'lucide-react';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { day } from '@/kit/money';
import { Button, Card, Field, IconBox } from '@/kit/ui';

interface Band { to: number | null; points: number }
interface Props extends HqFrame {
    levels: { version: string; title: string; source: string; link: string; fromAge: number; limits: string[]; words: Record<string, string>; bands: Record<string, Band[]>; awake: Record<string, number> };
    approval: { doctor: string; registration: string; note: string; by: string; at: string; test: boolean } | null; mayTest: boolean;
    measures: { key: string; title: string; unit: string; decimals: number }[]; awake: Record<string, string>;
}

/** "41 to 50" from the edges, with the smallest step of this value. */
function range(bands: Band[], i: number, decimals: number): string {
    const step = decimals ? 0.1 : 1;
    const from = i === 0 ? null : (bands[i - 1]!.to ?? 0) + step;
    const to = bands[i]!.to;
    const text = (n: number) => n.toFixed(decimals).replace('.', ',');
    return from === null ? `${text(to!)} or less` : to === null ? `${text(from)} or more` : from.toFixed(1) === to.toFixed(1) ? text(to) : `${text(from)} to ${text(to)}`;
}
const looks = ['', 'bg-[#fff1cf]', 'bg-[#fff1cf]', 'bg-[#fde7ea] font-semibold'];

export default function Levels({ levels: l, approval, measures, awake, mayTest, ...frame }: Props) {
    const form = useForm({ doctor: '', registration: '', note: '', read: false });
    const stop = useForm({ note: '' });
    const test = useForm({ tester: '' });
    return (
        <HqShell at="settings" title="Warning levels" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <IconBox icon={approval ? BadgeCheck : TriangleAlert} />
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{approval?.test ? 'On for a test' : approval ? 'The levels are on' : 'Draft. The levels are off'}</h2><p className="mt-1 text-lg">{approval?.test ? `${approval.doctor} tests them since ${day(approval.at)}. Only made-up patients. For real patients a doctor must approve them.` : approval ? `Approved by ${approval.doctor}, ${approval.registration}, on ${day(approval.at)}. Written down by ${approval.by}.` : 'No centre sees a sign until a doctor approved exactly these numbers.'}</p>{approval && <p className="mt-1">{approval.note}</p>}</div>
            </section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]">
                <Card title={l.title} note={`Version: ${l.version}`}>
                    <p>{l.source}</p>
                    <p className="mt-1"><a href={l.link} target="_blank" rel="noreferrer" className="inline-flex min-h-11 items-center gap-1.5 font-semibold underline underline-offset-4">Open the source<ExternalLink size={18} aria-hidden /></a></p>
                    <div className="mt-3 grid gap-4 sm:grid-cols-2">
                        {measures.filter((m) => l.bands[m.key]).map((m) => (
                            <table key={m.key} className="w-full tabular-nums"><caption className="mb-1 text-left font-head text-lg font-bold">{m.title} <span className="font-sans text-base font-normal text-mute">{m.unit}</span></caption>
                                <thead><tr className="border-b-[1.5px] border-line text-left"><th className="py-1.5">Value</th><th className="py-1.5 text-right">Points</th></tr></thead>
                                <tbody>{l.bands[m.key]!.map((b, i) => <tr key={i} className={`border-b border-line ${looks[b.points]}`}><td className="px-1.5 py-1.5">{range(l.bands[m.key]!, i, m.decimals)}</td><td className="px-1.5 text-right">{b.points}</td></tr>)}</tbody>
                            </table>
                        ))}
                        <table className="w-full"><caption className="mb-1 text-left font-head text-lg font-bold">Awake?</caption><thead><tr className="border-b-[1.5px] border-line text-left"><th className="py-1.5">Answer</th><th className="py-1.5 text-right">Points</th></tr></thead><tbody>{Object.entries(awake).map(([k, word]) => <tr key={k} className={`border-b border-line ${looks[l.awake[k] ?? 0]}`}><td className="px-1.5 py-1.5">{word}</td><td className="px-1.5 text-right">{l.awake[k]}</td></tr>)}</tbody></table>
                    </div>
                </Card>
                <div className="grid gap-4">
                    <Card title="What staff read"><dl className="grid gap-2">{Object.entries(l.words).map(([n, word]) => <div key={n} className={`flex justify-between gap-4 rounded-2xl px-3.5 py-2.5 ${looks[Number(n)]}`}><dt>{n} {n === '1' ? 'point' : 'points'}</dt><dd className="text-right">{word}</dd></div>)}</dl></Card>
                    <Card title="Limits"><ul className="grid list-disc gap-2 pl-5">{l.limits.map((t) => <li key={t}>{t}</li>)}</ul></Card>
                    {approval ? (
                        <Card title="Turn them off">
                            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); stop.post('/hq/settings/levels/stop'); }}><Field label="Why?" htmlFor="stop" error={stop.errors.note}><input id="stop" value={stop.data.note} onChange={(e) => stop.setData('note', e.target.value)} /></Field><Button type="submit" quiet icon={Power} disabled={stop.processing}>Turn the levels off</Button></form>
                        </Card>
                    ) : (
                        <Card title="A doctor approved them" note="Only with a signed paper. One changed number, and it is needed again.">
                            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/hq/settings/levels', { onSuccess: () => window.scrollTo(0, 0) }); }}>
                                <Field label="Name of the doctor" htmlFor="doctor" error={form.errors.doctor}><input id="doctor" autoComplete="off" value={form.data.doctor} onChange={(e) => form.setData('doctor', e.target.value)} /></Field>
                                <Field label={`${land().offices.council.name} number`} htmlFor="registration" error={form.errors.registration}><input id="registration" autoComplete="off" value={form.data.registration} onChange={(e) => form.setData('registration', e.target.value)} placeholder="MP0123456" /></Field>
                                <Field label="Where is the signed paper?" unit="and its date" htmlFor="note" error={form.errors.note}><input id="note" autoComplete="off" value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} /></Field>
                                <div><label className="flex min-h-12 items-center gap-3 font-normal"><input type="checkbox" className="!min-h-6 !w-6 shrink-0 accent-k" checked={form.data.read} onChange={(e) => form.setData('read', e.target.checked)} />The doctor has seen each number and each limit on this page.</label>{form.errors.read && <p role="alert" className="mt-1 font-semibold text-bad">{form.errors.read}</p>}</div>
                                <Button type="submit" icon={Check} disabled={form.processing}>Turn the levels on</Button>
                            </form>
                        </Card>
                    )}
                    {!approval && mayTest && (
                        <Card area="day" title="Only try them out" note="This is a test system with made-up patients. No doctor is needed for that.">
                            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); test.post('/hq/settings/levels/test', { onSuccess: () => window.scrollTo(0, 0) }); }}><Field label="Who tests?" htmlFor="tester" error={test.errors.tester}><input id="tester" autoComplete="off" value={test.data.tester} onChange={(e) => test.setData('tester', e.target.value)} /></Field><Button type="submit" quiet icon={FlaskConical} disabled={test.processing}>Turn on for a test</Button></form>
                        </Card>
                    )}
                </div>
            </div>
        </HqShell>
    );
}
