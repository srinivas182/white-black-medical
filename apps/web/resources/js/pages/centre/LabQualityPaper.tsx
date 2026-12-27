import { stepWords, type LabPaper } from '@bwm/domain/lab-quality';
import { longFor } from '@bwm/domain/lab-results';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { when } from '@/kit/lab';
import { OwnLogo, ownStyle, type OwnLook } from '@/kit/look';
import { day } from '@/kit/money';
import { Button, Field } from '@/kit/ui';

const Part = ({ title, none, children }: { title: string; none: string | null; children: ReactNode }) => <section className="border-b border-line py-5"><h2 className="mb-2 text-xl">{title}</h2>{none ? <p>{none}</p> : children}</section>;

/** For somebody who inspects: what happened, without the name of a patient. */
export default function LabQualityPaper({ page: p, centre, look, made, by }: { page: LabPaper; centre: string; look: OwnLook; made: string; by: string }) {
    const [from, setFrom] = useState(p.from);
    const [to, setTo] = useState(p.to);
    return (
        <main className="mx-auto max-w-[52rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="control" style={ownStyle(look.colour)}>
            <Head title={`Laboratory quality, ${centre}`} />
            <div className="mb-6 flex flex-wrap items-end gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/lab-quality')}>Back</Button>
                <Field label="From" htmlFor="p-from"><input id="p-from" type="date" max={to} value={from} onChange={(e) => setFrom(e.target.value)} /></Field><Field label="To" htmlFor="p-to"><input id="p-to" type="date" max={made} value={to} onChange={(e) => setTo(e.target.value)} /></Field>
                <Button quiet disabled={!from || !to || from > to} onClick={() => router.visit(`/centre/lab-quality/paper?from=${from}&to=${to}`)}>Show</Button><Button icon={Printer} onClick={() => window.print()}>Print or save</Button></div>
            <header className="border-b-2 border-ink pb-5"><OwnLogo logo={look.logo} className="mb-2 h-16 max-w-64 !p-0" /><p className="font-head text-2xl font-bold break-words">{centre}</p><h1 className="mt-2 text-3xl">Quality of the laboratory</h1><p className="mt-1 text-lg">{day(p.from)} to {day(p.to)}</p></header>
            <Part title="Results in time" none={p.tests.length ? null : 'No result went out in this time.'}><ul className="grid gap-2">{p.tests.map((t) => <li key={t.name} className="break-words"><b>{t.name}:</b> {t.many} results, {t.percent}% in time{t.target !== null && ` (own time ${longFor(t.target)})`}. The middle one took {longFor(t.middle)}, 9 of 10 at most {longFor(t.slow)}.</li>)}</ul></Part>
            <Part title={`Corrected results, ${p.corrections.length}`} none={p.corrections.length ? null : 'None.'}><ul className="grid gap-2">{p.corrections.map((c) => <li key={c.id} className="break-words"><b>{when(c.at)}, {c.test}, tube {c.code}.</b> {c.reason}. {c.last ? (c.read ? `Read by the care team ${when(c.read.split(', ')[0]!)}, ${c.read.split(', ').slice(1).join(', ')}.` : 'Not read by the care team yet.') : 'Corrected again later.'}{c.fix && ` Repair ${c.fix.number}.`}</li>)}</ul></Part>
            <Part title={`Machines: ${p.checks} checks, ${p.machines.length} not good`} none={p.machines.length ? null : 'Every check was good.'}><ul className="grid gap-2">{p.machines.map((m) => <li key={m.id} className="break-words"><b>{when(m.at)}, {m.name}.</b> {m.closed ? 'Closed by a person' : m.values}{m.words && `. ${m.words}`}{m.fix && `. Repair ${m.fix.number}.`}</li>)}</ul></Part>
            <Part title={`Refused tubes, ${p.samples.length}`} none={p.samples.length ? null : 'None.'}><ul className="grid gap-2">{p.samples.map((s) => <li key={s.id} className="break-words"><b>{when(s.at)}, tube {s.code}.</b> {s.why}. {s.tests}{s.fix && `. Repair ${s.fix.number}`}.</li>)}</ul></Part>
            <Part title={`Repairs, ${p.fixes.length}`} none={p.fixes.length ? null : 'None was opened in this time.'}><ul className="grid gap-4">{p.fixes.map((f) => <li key={f.id} className="break-inside-avoid break-words"><p><b>{f.number}. {f.title}</b> ({stepWords[f.step].words.toLowerCase()})</p>{f.about && <p>{f.about}</p>}{f.why && <p>Why: {f.cause}. {f.why}</p>}{f.what && <p>Changed: {f.what}</p>}{f.proof && <p>Proof: {f.proof}</p>}{f.closedAt && <p>Closed by {f.closedBy}, {when(f.closedAt)}. This was not the person who did it.</p>}</li>)}</ul></Part>
            <Part title="Methods today" none={p.methods.length ? null : 'No method was written down.'}><ul className="grid gap-2">{p.methods.map((m) => <li key={m.name} className="break-words"><b>{m.name}</b>{m.tests.length > 0 && ` (${m.tests.join(', ')})`}: {m.number === null ? 'not approved yet.' : `version ${m.number}, approved by ${m.by}, ${when(m.at!)}. ${m.over ? 'Its last day has passed:' : 'Counts until'} ${day(m.until!)}. Read by ${m.readers} of ${m.people}.`}</li>)}</ul></Part>
            <p className="mt-5">This paper shows what stands in the program. It is no certificate, and it does not say that the laboratory is accredited. No name of a patient stands in it.</p>
            <p className="mt-3 text-mute">Made on {day(made)} by {by}</p>
        </main>
    );
}
