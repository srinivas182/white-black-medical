import { router } from '@inertiajs/react';
import { Settings } from 'lucide-react';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { Outbox, type OutboxData } from '@/kit/Outbox';
import { Button } from '@/kit/ui';

export default function Messages({ messages, numbers, ways, days, ...frame }: HqFrame & OutboxData) {
    return (
        <HqShell at="messages" title="Messages" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{numbers.failed ? `${numbers.failed} not sent` : 'Nothing went wrong'}</h2><p className="mt-1 text-lg">Sign-in codes and answers from HQ. You do not see what centres send.</p></div>
                <Button icon={Settings} className="max-sm:w-full" onClick={() => router.visit('/hq/integrations')}>Connections</Button>
            </section>
            <Outbox messages={messages} numbers={numbers} ways={ways} days={days} />
        </HqShell>
    );
}
