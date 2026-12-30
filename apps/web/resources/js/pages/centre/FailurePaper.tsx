import { failKinds, type FailPlan } from '@bwm/domain/failures';
import { cssText, type CardNumber } from '@bwm/domain/ward-paper';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { ownStyle } from '@/kit/look';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Button } from '@/kit/ui';
import { Numbers, usePageCss } from '@/kit/wardpaper';

/** For the wall. When the program is gone, this is what is left. No patient stands on it. */
export default function FailurePaper({ sheet: s, look }: CentreFrame & { sheet: { centre: string; day: string; plan: FailPlan; numbers: CardNumber[]; newer: boolean } }) {
    const title = failKinds[s.plan.kind].title;
    usePageCss(`@page { size: A4; margin: 14mm 12mm 16mm; @bottom-left { content: ${cssText(`${title}. Plan of ${day(s.plan.agreed!.at)}`)}; font: 9pt sans-serif; } @bottom-right { content: "Page " counter(page) " of " counter(pages); font: 9pt sans-serif; } }`);
    return (
        <main className="mx-auto max-w-[52rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="centres" style={ownStyle(look.colour)}>
            <Head title={title} />
            <div className="mb-6 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/failures')}>All plans</Button><Button icon={Printer} className="max-sm:flex-1" onClick={() => window.print()}>Print the plan</Button></div>
            {s.newer && <p role="alert" className="mb-4 font-semibold text-bad">A newer plan counts. Do not hang this one up.</p>}
            <header className="border-b-2 border-ink pb-4"><p className="break-words">{s.centre}</p><h1 className="text-4xl">{title}</h1></header>
            <ol className="py-2">{s.plan.steps.map((x, i) => (
                <li key={x.key} className="flex break-inside-avoid gap-3 border-b border-line py-3">
                    <span aria-hidden className="mt-1 size-6 shrink-0 rounded border-2 border-ink" />
                    <span className="min-w-0 flex-1 text-xl break-words"><b>{i + 1}. {x.words}</b><span className="block text-lg">{x.who}{x.minutes !== null && `, within ${x.minutes} min`}</span></span>
                    <span className="mt-6 w-24 shrink-0 border-b border-ink text-center"><span className="sr-only">Time</span></span>
                </li>
            ))}</ol>
            <section className="break-inside-avoid"><h2 className="mt-4 mb-1 text-2xl">Call</h2>
                <p className="flex flex-wrap items-end gap-3 border-b border-line py-3 text-xl"><span>Support of the program, day and night:</span><span className="h-7 min-w-40 flex-1 border-b border-ink"><span className="sr-only">Write the number here</span></span></p>
                <Numbers list={s.numbers} big />
            </section>
            <p className="mt-6">Tick each step, and write the time beside it. Plan of {day(s.plan.agreed!.at)}, printed {day(s.day)}. A new one is out? Take this one down.</p>
        </main>
    );
}
