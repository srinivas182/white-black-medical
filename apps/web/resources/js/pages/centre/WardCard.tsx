import type { CardNumber } from '@bwm/domain/ward-paper';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { ownStyle } from '@/kit/look';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Button } from '@/kit/ui';
import { Numbers } from '@/kit/wardpaper';

/** Numbers for the wall. No patient stands on it. */
export default function WardCard({ card: c, look }: CentreFrame & { card: { centre: string; day: string; numbers: CardNumber[] } }) {
    return (
        <main className="mx-auto max-w-[48rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="centres" style={ownStyle(look.colour)}>
            <Head title="Card with phone numbers" />
            <div className="mb-6 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/beds/paper')}>Without network</Button><Button icon={Printer} className="max-sm:flex-1" onClick={() => window.print()}>Print the card</Button></div>
            <header className="border-b-2 border-ink pb-4"><p className="break-words">{c.centre}</p><h1 className="text-4xl">When the network is gone</h1></header>
            <ol className="list-decimal py-4 pl-6 text-xl"><li>Print the list of your ward: on a computer that is ready, open <b className="inline-block max-w-full break-words">{window.location.host}/desk</b></li><li>No printer? Write the names and beds down by hand.</li><li>Write each line with time and name.</li><li>Call with these numbers.</li></ol>
            <Numbers list={c.numbers} big />
            <p className="mt-6">This card is from {day(c.day)}. A new one is out? Take this one down.</p>
        </main>
    );
}
