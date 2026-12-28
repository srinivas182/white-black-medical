import { askWords, cameWords, type TrialPaper } from '@bwm/domain/claim-trial';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { when } from '@/kit/lab';
import { day } from '@/kit/money';
import { Button } from '@/kit/ui';

/** Every case with its messages, for the people of the switch. Printed, or saved as a PDF. */
export default function SwitchPaper({ page: p }: { page: TrialPaper }) {
    return (
        <main className="mx-auto max-w-[52rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="centres">
            <Head title="Trial of the switch" />
            <div className="mb-6 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/hq/switch-trial')}>Back</Button><Button icon={Printer} onClick={() => window.print()}>Print or save</Button></div>
            <header className="border-b-2 border-ink pb-5"><p className="font-head text-lg font-bold">Black and White Medicals</p><h1 className="mt-1 text-3xl">Trial of claims: {p.service}</h1>
                <p className="mt-1">{p.run.good} of {p.run.cases.length} cases passed on {when(p.run.at)}. Program {p.run.version}. Printed {day(p.today)}.</p>
                <p className="mt-2 font-semibold">{p.test ? 'This ran against our own test switch. It is no certificate, and no real medical aid was asked.' : 'This is no certificate. Only the switch gives one.'} Every person in it is made up.</p></header>
            <ol className="mt-6 grid gap-6">{p.run.cases.map((c, i) => <li key={c.key} className="min-w-0 break-inside-avoid"><h2 className="text-xl">{i + 1}. {c.title}</h2><p>We want: {c.wants}.</p><p><b>{c.good ? 'Passed' : 'Did not pass'}</b></p>
                <ul className="mt-1 grid gap-2">{c.steps.map((s, n) => <li key={n}><b>{askWords(s.ask)}</b> {cameWords(s.came)}<pre className="mt-1 text-xs break-all whitespace-pre-wrap">{JSON.stringify({ sent: s.sent, came: s.came })}</pre></li>)}</ul>
                <p className="mt-3 border-b border-ink pb-5 text-mute">The switch says:</p></li>)}</ol>
            <div className="mt-10 grid break-inside-avoid gap-8 sm:grid-cols-3"><p className="border-t border-ink pt-2">Name, for the switch</p><p className="border-t border-ink pt-2">Number of the certificate</p><p className="border-t border-ink pt-2">Day and signature</p></div>
        </main>
    );
}
