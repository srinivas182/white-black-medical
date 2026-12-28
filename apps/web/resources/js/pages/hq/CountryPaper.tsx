import { pointSays, type CountryQuestions } from '@bwm/domain/country-kit';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { day } from '@/kit/money';
import { Button } from '@/kit/ui';

/** Questions for one person who knows the country. Printed, or saved as a PDF and sent. */
export default function CountryPaper({ page: p }: { page: CountryQuestions }) {
    return (
        <main className="mx-auto max-w-[52rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="centres">
            <Head title={`Questions about ${p.title}`} />
            <div className="mb-6 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/hq/countries/${p.code}`)}>Back</Button><Button icon={Printer} onClick={() => window.print()}>Print or save</Button></div>
            <header className="border-b-2 border-ink pb-5"><p className="font-head text-lg font-bold">Black and White Medicals</p><h1 className="mt-1 text-3xl">{p.title}: questions for {p.who}</h1><p className="mt-1 text-mute">{day(p.day)}. We build a program for doctors and medical centres. Please tell us if this is right, and where it stands.</p></header>
            <ol className="mt-6 grid gap-6">{p.points.map((x, i) => (
                <li key={x.key} className="break-inside-avoid"><h2 className="text-xl">{i + 1}. {x.title}</h2><p className="mt-1">{x.ask}</p>
                    <p className="mt-2 rounded-2xl border-[1.5px] border-line p-3.5 break-words"><span className="text-mute">What we have: </span>{x.words || 'Nothing yet.'}{x.state !== 'empty' && <span className="block text-mute">{pointSays[x.state].words}</span>}</p>
                    <div className="mt-3 grid gap-5 text-mute" aria-hidden><p className="border-b border-ink pb-5">Right, or how it is:</p><p className="border-b border-ink pb-5">Law, page or letter:</p></div></li>))}</ol>
            <div className="mt-10 grid break-inside-avoid gap-8 sm:grid-cols-2"><p className="border-t border-ink pt-2">Name and what you do</p><p className="border-t border-ink pt-2">Day and signature</p></div>
        </main>
    );
}
