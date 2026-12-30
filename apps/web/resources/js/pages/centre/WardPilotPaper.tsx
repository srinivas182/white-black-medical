import { missingWords, pointKinds, sameShare, type PilotBoard, type PilotHead, type PilotMissing, type PilotSign, type PilotTask, type PointKind } from '@bwm/domain/ward-pilot';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { at } from '@/kit/calls';
import { ownStyle } from '@/kit/look';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Button } from '@/kit/ui';
import { usePageCss } from '@/kit/wardpaper';

interface Paper { centre: string; printed: string; pilot: PilotHead; counts: PilotBoard['counts']; reasons: PilotBoard['reasons']; signs: PilotSign[]; days: PilotBoard['days']; missing: PilotMissing[]; ready: PilotBoard['ready']; talks: { day: string; go: 'on' | 'pause'; words: string | null; people: number; points: { kind: PointKind; words: string; task: PilotTask | null }[] }[] }
const cell = 'border border-ink px-2 py-1.5 text-left align-top';

/** The two weeks on paper. No patient stands on it, and nobody of the ward is counted. */
export default function WardPilotPaper({ paper: x, look }: CentreFrame & { paper: Paper }) {
    const p = x.pilot;
    usePageCss('@page { size: A4; margin: 14mm 12mm 16mm; @bottom-right { content: "Page " counter(page) " of " counter(pages); font: 9pt sans-serif; } }');
    const numbers: [string, string][] = [['Charts compared', `${x.counts.charts}, at least ${p.least} were wanted`], ['Lines that say the same', `${x.counts.same} of ${x.counts.lines} (${sameShare(x.counts.same, x.counts.lines)})`], ['Without a good reason', String(x.counts.open)], ['Could have harmed, no lead has looked yet', String(x.counts.care)], ['Tasks that are not finished', String(x.counts.tasks)], ['Days with a talk', `${x.days.talks.filter(Boolean).length} of ${x.days.talks.length}`]];
    return (
        <main className="mx-auto max-w-[56rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="centres" style={ownStyle(look.colour)}>
            <Head title={`Report of the pilot, ${p.ward}`} />
            <div className="mb-6 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/pilot/${p.id}`)}>Back to the pilot</Button><Button icon={Printer} className="max-sm:flex-1" onClick={() => window.print()}>Print the report</Button></div>
            <header className="border-b-2 border-ink pb-4"><p className="break-words">{x.centre}</p><h1 className="text-4xl break-words">{p.ward} beside {p.system}</h1><p className="mt-1">{day(p.from)} to {day(p.to)}. Printed {at(x.printed)}.</p></header>
            {p.stopped && <p className="mt-4 font-semibold break-words">Stopped by {p.stopped.by}, {at(p.stopped.at)}: {p.stopped.why}</p>}
            <section className="mt-5 break-inside-avoid"><h2 className="text-2xl">The numbers</h2><table className="mt-2 w-full border-collapse"><tbody>{numbers.map(([k, v]) => <tr key={k}><th scope="row" className={`${cell} w-1/2 font-normal`}>{k}</th><td className={`${cell} font-bold`}>{v}</td></tr>)}</tbody></table><p className="mt-2">The same thing may lie {p.minutes} minutes apart. {p.words}. Written by {p.by}.</p></section>
            <section className="mt-5 break-inside-avoid"><h2 className="text-2xl">Why lines were different</h2>{x.reasons.length === 0 ? <p>No difference.</p> : <table className="mt-2 w-full border-collapse"><tbody>{x.reasons.map((r) => <tr key={r.name}><th scope="row" className={`${cell} w-1/2 font-normal`}>{r.name}</th><td className={`${cell} num font-bold`}>{r.value}</td></tr>)}</tbody></table>}</section>
            <section className="mt-5"><h2 className="text-2xl">What was said</h2>{x.talks.length === 0 ? <p>No talk yet.</p> : <ul>{x.talks.map((t, i) => <li key={i} className="break-inside-avoid border-b border-line py-2 break-words"><b>{day(t.day)}</b>, {t.people} {t.people === 1 ? 'person' : 'people'}{t.go === 'pause' && `. Paused: ${t.words}`}{t.points.length === 0 ? '. Nothing special.' : <ul className="mt-1">{t.points.map((q, n) => <li key={n}><b>{pointKinds[q.kind].title}</b> {q.words}{q.task && ` Task: ${q.task.title}, ${q.task.state === 'fine' ? 'repaired' : 'not finished'}.`}</li>)}</ul>}</li>)}</ul>}</section>
            <section className="mt-5 break-inside-avoid"><h2 className="text-2xl">What was ready before</h2><ul className="mt-1">{x.ready.map((r) => <li key={r.key} className="break-words">{r.words}: {r.done ? `${r.done.by}, ${at(r.done.at)}` : 'not ticked'}</li>)}</ul></section>
            <section className="mt-5 break-inside-avoid"><h2 className="text-2xl">The two leads</h2>
                {x.missing.length > 0 && <p className="mt-1">Too early to sign: {x.missing.map((m) => missingWords[m].toLowerCase()).join('; ')}.</p>}
                <div className="mt-2 grid gap-4 sm:grid-cols-2 print:grid-cols-2">{([['doctor', p.doctor, 'doctors'], ['nurse', p.nurse, 'nurses']] as const).map(([k, name, of]) => { const s = x.signs.find((q) => q.kind === k); return <div key={k} className="border border-ink p-3"><p>For the {of}</p><p className="font-head text-xl font-bold break-words">{name}</p>{s ? <><p className="mt-1 break-words">{s.words}</p><p className="mt-1">Signed {at(s.at)}, after {s.charts} charts.{s.old && ' Something is new since.'}</p></> : <p className="mt-1">Has not signed.</p>}</div>; })}</div>
                <p className="mt-3">The program has counted. It does not say that a ward is safe. {p.system} leads until the hospital decides something else in writing.</p></section>
        </main>
    );
}
