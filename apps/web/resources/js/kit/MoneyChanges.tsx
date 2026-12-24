import { router } from '@inertiajs/react';
import { Check, Hand } from 'lucide-react';
import { useState } from 'react';
import { Button, Card } from './ui';

export interface MoneyChange { id: string; kind: 'online' | 'bank'; title: string; state: 'waiting' | 'agreed'; asker: string; agreedBy: string | null; new: string; starts: string | null; mayAgree: boolean }

/** A new account for the money of patients. Two people and a waiting time, because this is a common fraud. */
export function MoneyChanges({ changes }: { changes: MoneyChange[] }) {
    const [busy, setBusy] = useState(false);
    const send = (id: string, step: 'yes' | 'stop') => router.post(`/centre/money-changes/${id}/${step}`, {}, { onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    return changes.map((c) => (
        <Card key={c.id} area="store" title={`${c.asker} wants to change ${c.title}`} note={c.starts ? `It starts on ${c.starts}. Until then the old account goes on.` : 'It starts 24 hours after a yes by somebody else. Until then the old account goes on.'} className="mt-4">
            <p className="rounded-2xl bg-k-tint p-3.5"><span className="block text-mute">New</span><b className="break-words whitespace-pre-line">{c.new}</b></p>
            {c.mayAgree && <p className="mt-3">Call {c.asker} before you say yes. Do not trust a message only.</p>}
            <div className="mt-3.5 flex flex-wrap gap-2.5 max-sm:*:flex-auto">
                <Button quiet icon={Hand} disabled={busy} onClick={() => send(c.id, 'stop')} aria-label={`Stop the change of ${c.title}`}>Stop it</Button>
                {c.mayAgree && <Button icon={Check} disabled={busy} onClick={() => send(c.id, 'yes')} aria-label={`Yes to the change of ${c.title}`}>Yes, I know about it</Button>}
            </div>
        </Card>
    ));
}
