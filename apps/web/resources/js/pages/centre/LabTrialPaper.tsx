import { limitWords, missingWords, pairReasons, pairSays, testSays, type LabTrialPaperPage } from '@bwm/domain/lab-trial';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import type { ReactNode } from 'react';
import { when } from '@/kit/lab';
import { OwnLogo, ownStyle, type OwnLook } from '@/kit/look';
import { day } from '@/kit/money';
import { Button } from '@/kit/ui';

const Part = ({ title, none, children }: { title: string; none: string | null; children: ReactNode }) => <section className="border-b border-line py-5"><h2 className="mb-2 text-xl">{title}</h2>{none ? <p>{none}</p> : children}</section>;

/** For the folder of the laboratory: what was compared, what differed and why, and who signed. */
export default function LabTrialPaper({ page: p, centre, look, made, by }: { page: LabTrialPaperPage; centre: string; look: OwnLook; made: string; by: string }) {
    const h = p.trial;
    return (
        <main className="mx-auto max-w-[52rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="centres" style={ownStyle(look.colour)}>
            <Head title={`Two systems side by side, ${centre}`} />
            <div className="mb-6 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/lab-trial')}>Back</Button><Button icon={Printer} onClick={() => window.print()}>Print or save</Button></div>
            <header className="border-b-2 border-ink pb-5"><OwnLogo logo={look.logo} className="mb-2 h-16 max-w-64 !p-0" /><p className="font-head text-2xl font-bold break-words">{centre}</p><h1 className="mt-2 text-3xl">Laboratory: two systems side by side</h1>
                <p className="mt-1 text-lg break-words">{h.system} and Black and White Medicals, {day(h.from)} to {day(h.to)}</p><p className="break-words">Begun by {h.by}. At least {h.least} results of each test.{h.ended && ` Finished by ${h.ended.by}, ${when(h.ended.at)}.`}{h.stopped && ` Stopped by ${h.stopped.by}, ${when(h.stopped.at)}: ${h.stopped.why}.`}</p></header>
            <Part title="Each test" none={null}><ul className="grid gap-4">{p.tests.map((t) => <li key={t.id} className="break-inside-avoid break-words"><b>{t.name}</b> ({testSays[t.state].words.toLowerCase()})<p>{t.both} in both systems: {t.same} the same, {t.round} the same with fewer digits, {t.within} allowed, {t.differs} different. {t.ours} only in ours, {t.theirs} only in the other one.</p>
                {t.missing.length > 0 && t.state === 'running' && <p>Missing: {missingWords(t, h).join('. ')}.</p>}{t.signs.map((s) => <p key={s.kind}>{s.counts ? 'Signed' : 'Signed before the test was changed, so it does not count any more'}: <b>{s.name}</b>, {s.kind === 'quality' ? 'for quality' : 'pathologist'}, {when(s.at)}, after {s.many} results.{s.words && ` ${s.words}`}</p>)}</li>)}</ul></Part>
            <Part title="What may differ" none={p.limits.length ? null : 'Nothing was written down. Both have to be exactly the same.'}><ul className="grid gap-2">{p.limits.map((l) => <li key={l.id} className="break-words"><b>{l.test}, {l.part}:</b> {limitWords(l).toLowerCase()}. From: {l.source}. {l.by}, {when(l.at)}.</li>)}</ul></Part>
            <Part title={`Differences and reasons, ${p.answers.length}`} none={p.answers.length ? null : 'None.'}><ul className="grid gap-2">{p.answers.map((a) => <li key={a.id} className="break-inside-avoid break-words"><b>{a.test}, tube {a.code}</b> ({pairSays[a.state].words.toLowerCase()}{a.care && ', could change the care'}): {pairReasons[a.reason].title}.{a.words && ` ${a.words}.`} {a.by}, {when(a.at)}.</li>)}</ul></Part>
            <Part title="Day by day" none={p.days.length ? null : 'Nothing was compared.'}><ul className="grid gap-1 sm:grid-cols-2">{p.days.map((d) => <li key={d.day}>{day(d.day)}: {d.same} the same, {d.differs} different, {d.one} only in one</li>)}</ul></Part>
            <p className="mt-5">This paper shows what stands in the program. It is no certificate, and it does not say that the laboratory is accredited. No name of a patient stands in it.</p>
            <p className="mt-3 text-mute">Made on {day(made)} by {by}</p>
        </main>
    );
}
