import { router } from '@inertiajs/react';
import { Settings } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { Outbox, type OutboxData } from '@/kit/Outbox';
import type { CentreFrame } from '@/kit/page';
import { Button } from '@/kit/ui';

export default function Messages({ messages, numbers, ways, days, mayConnect, ...frame }: CentreFrame & OutboxData & { mayConnect: boolean }) {
    return (
        <CentreShell at="messages" title="Messages" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{numbers.failed ? `${numbers.failed} ${numbers.failed === 1 ? 'message was' : 'messages were'} not sent` : 'All messages are on their way'}</h2><p className="mt-1 text-lg">WhatsApp first. When it does not arrive, the same words go by SMS.</p></div>
                {mayConnect && <Button icon={Settings} className="max-sm:w-full" onClick={() => router.visit('/centre/integrations')}>Connections</Button>}
            </section>
            <Outbox messages={messages} numbers={numbers} ways={ways} days={days} />
        </CentreShell>
    );
}
