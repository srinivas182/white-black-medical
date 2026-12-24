import { Head, router } from '@inertiajs/react';
import { FlaskConical } from 'lucide-react';
import { money } from '@/kit/money';
import { Button } from '@/kit/ui';

/** Stands in for the page of a payment service on test systems. */
export default function TestPay({ reference, cents }: { reference: string; cents: number }) {
    const end = (paid: boolean) => router.post(`/demo/pay/${reference}`, { paid });
    return (
        <main data-area="setup" className="mx-auto grid min-h-dvh w-full max-w-lg content-center gap-4 px-4 py-8">
            <Head title="Test payment" />
            <FlaskConical size={40} aria-hidden className="text-k" />
            <h1 className="text-4xl">Test payment</h1>
            <p className="text-lg">This page plays the payment service. No card, no money.</p>
            <p className="num text-5xl">{money(cents)}</p>
            <Button className="min-h-14" onClick={() => end(true)}>Play: it is paid</Button>
            <Button quiet className="min-h-14" onClick={() => end(false)}>Play: the bank refused it</Button>
        </main>
    );
}
