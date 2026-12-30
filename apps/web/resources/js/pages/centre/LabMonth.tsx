import { hoursSay, type LabMonthPage } from '@bwm/domain/local-lab';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, ChevronLeft, ChevronRight, Printer } from 'lucide-react';
import { OwnLogo, ownStyle, type OwnLook } from '@/kit/look';
import { day } from '@/kit/money';
import { Button } from '@/kit/ui';

const go = (month: string) => router.visit(`/centre/tests/local/month?month=${month}`);

/** For the owner or the folder of the laboratory. Only sums, so nobody can be found in it by name. */
export default function LabMonth({ page: p, centre, look, made, by }: { page: LabMonthPage; centre: string; look: OwnLook; made: string; by: string }) {
    const n = p.numbers;
    const most = Math.max(1, ...p.rows.map((r) => r.own + r.outside));
    return (
        <main className="mx-auto max-w-[52rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="centres" style={ownStyle(look.colour)}>
            <Head title={`Laboratory, ${p.title}, ${centre}`} />
            <div className="mb-6 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/tests/local')}>Back</Button><Button quiet icon={ChevronLeft} onClick={() => go(p.before)}>Month before</Button>{p.after && <Button quiet icon={ChevronRight} onClick={() => go(p.after!)}>Next month</Button>}<Button icon={Printer} onClick={() => window.print()}>Print or save</Button></div>
            <header className="border-b-2 border-ink pb-5"><OwnLogo logo={look.logo} className="mb-2 h-16 max-w-64 !p-0" /><p className="font-head text-2xl font-bold break-words">{centre}</p><h1 className="mt-2 text-3xl">Laboratory, {p.title}</h1>{!p.over && <p className="mt-1 text-lg">This month is not over yet.</p>}</header>
            <dl className="my-5 grid grid-cols-2 gap-3 sm:grid-cols-4 print:grid-cols-4">{([[String(n.tests), 'Tests'], [String(n.tubes), 'Tubes taken'], [hoursSay(n.hours), 'From blood to doctor'], [String(n.bad), 'Tubes refused or lost']] as const).map(([v, w]) => <div key={w} className="flex flex-col-reverse justify-end rounded-2xl border-[1.5px] border-line p-3.5"><dt>{w}</dt><dd className="num font-head text-2xl font-bold">{v}</dd></div>)}</dl>
            <section className="border-t border-line py-5"><h2 className="mb-2 text-xl">Each test</h2>{p.rows.length === 0 ? <p>No test in this month.</p> : <table className="w-full text-left"><thead><tr className="border-b-[1.5px] border-line"><th className="py-2 pr-2">Test</th><th className="py-2 pr-2 text-right">Ours</th><th className="py-2 pr-2 text-right">Outside</th><th className="py-2 text-right">Time</th></tr></thead><tbody>{p.rows.map((r) => <tr key={r.title} className="break-inside-avoid border-b border-line align-top"><td className="py-2 pr-2 break-words">{r.title}<span aria-hidden className="mt-1 block h-2 rounded-full bg-k" style={{ width: `${100 * (r.own + r.outside) / most}%` }} /></td><td className="py-2 pr-2 text-right font-bold tabular-nums">{r.own}</td><td className="py-2 pr-2 text-right font-bold tabular-nums">{r.outside}</td><td className="py-2 text-right">{hoursSay(r.hours)}</td></tr>)}</tbody></table>}
                <p className="mt-2 text-mute">Time is the middle one: half of the results came faster. It counts from taking the blood until a doctor could read the result.{p.unnamed > 0 && ` ${p.unnamed} ${p.unnamed === 1 ? 'test has' : 'tests have'} no common name yet, so the same test can stand here twice.`}</p></section>
            <section className="border-t border-line py-5"><h2 className="mb-2 text-xl">Each laboratory</h2>{p.labs.length === 0 ? <p>None in this month.</p> : <ul className="grid gap-2">{p.labs.map((l) => <li key={l.name} className="break-inside-avoid break-words"><b>{l.name}</b>{l.own && ', our own'}: {l.tubes} {l.tubes === 1 ? 'tube' : 'tubes'} taken for it, {l.tests} {l.tests === 1 ? 'test' : 'tests'}, time {hoursSay(l.hours).toLowerCase()}, {l.bad} refused or lost</li>)}</ul>}</section>
            {p.reasons.length > 0 && <section className="border-t border-line py-5"><h2 className="mb-2 text-xl">Why tubes were refused or lost</h2><ul className="grid gap-1">{p.reasons.map((r) => <li key={r.name} className="flex justify-between gap-3"><span className="min-w-0 break-words">{r.name}</span><b className="tabular-nums">{r.value}</b></li>)}</ul></section>}
            <p className="border-t border-line pt-5">This paper shows what stands in the program. It is no official form of {p.country} and no certificate, and it does not say that the laboratory is accredited. It holds sums only, no patient and no colleague.</p><p className="mt-2 text-mute">Made on {day(made)} by {by}</p>
        </main>
    );
}
