import { newKey } from '@bwm/domain/bill';
import { testHint, testKinds, testSays, type DeviceTest, type TestAnswer } from '@bwm/domain/ward-scan';
import { router } from '@inertiajs/react';
import { ArrowLeft, BadgeCheck, CircleCheck, Hand, OctagonX, Printer, Repeat } from 'lucide-react';
import { useState } from 'react';
import { ask } from '@/kit/ask';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { loud, ScanField, Way } from '@/kit/scan';
import { Chips } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card } from '@/kit/ui';

/** The page says a number, somebody scans the square with this number. */
export default function ScanTest({ test, ...frame }: CentreFrame & { test: DeviceTest }) {
    const [t, setT] = useState(test);
    const [printer, setPrinter] = useState('');
    const [said, setSaid] = useState<{ ok: boolean; words: string } | null>(null);
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const send = async (code: string) => {
        setBusy(true); setError('');
        const a = await ask<{ scan: TestAnswer; test: DeviceTest }>('POST', `/centre/beds/scan/devices/${t.id}/test`, { want: t.next, code, printer: printer || null, key: newKey() });
        setBusy(false);
        if (!a.ok) { setSaid(null); setError(a.message.text); return; }
        const s = testSays(a.data.scan, t.next);
        setSaid(s); setT(a.data.test);
        if (!s.ok) loud();
    };
    const done = t.row >= t.enough;
    const hint = done ? null : testHint(t.by);
    return (
        <CentreShell at="beds" title={`Test ${t.name}`} frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/beds/scan/setup')}>All devices</Button><Button quiet icon={Printer} onClick={() => router.visit('/centre/beds/scan/sheet')}>Print the test sheet</Button></div>
            <section className="hero grid items-center gap-4 rounded-3xl p-5 sm:grid-cols-[auto_1fr] lg:p-7"><p className="grid size-36 place-items-center rounded-3xl bg-white font-head text-7xl font-bold max-sm:mx-auto" aria-hidden>{t.next}</p><div><h2 className="text-3xl" aria-live="polite">Scan number {t.next}</h2><p className="mt-1 text-lg">{testKinds[t.kinds[t.next]!]}. {done ? `It has passed: ${t.row} right in a row.` : `${t.row} of ${t.enough} right in a row.`}</p><div className="mt-3"><Way now={t.row} all={t.enough} className="h-4" /></div></div></section>
            <Card area="support" title={`Number ${t.next}`} note="Hold the other squares away, so the scanner sees only one" className="mt-4"><div className="grid gap-4">
                <ScanField id="test-code" label="What the scanner reads" hint={t.kind === 'phone' ? 'on a phone, open this page there and type, or use a scanner app' : undefined} button="Send" error={error} busy={busy} onCode={(c) => void send(c)} />
                <div aria-live="polite">{said && <p role={said.ok ? 'status' : 'alert'} className={`flex items-start gap-3 rounded-2xl border-4 p-4 text-xl font-semibold ${said.ok ? 'border-good bg-[#e2f5ec]' : 'border-bad bg-[#fff5f6]'}`}>{said.ok ? <CircleCheck size={30} aria-hidden className="shrink-0 text-good" /> : <OctagonX size={30} aria-hidden className="shrink-0 text-bad" />}{said.words}</p>}</div>
                {hint && <p className="rounded-2xl bg-[#fff1cf] p-3.5">{hint}</p>}
                {t.printers.length > 0 && <Chips label="Who printed the sheet?" options={[['', 'I do not know'], ...t.printers.map((p) => [p.id, p.name] as [string, string])]} value={printer} onPick={setPrinter} />}
            </div></Card>
            <Tiles tiles={[{ area: 'money', icon: BadgeCheck, value: String(t.row), label: 'Right in a row' }, { area: 'centres', icon: Repeat, value: String(t.right), label: 'Right, all together' }, { area: 'store', icon: OctagonX, value: String(t.unread), label: 'Read as something else' }, { area: 'day', icon: Hand, value: String(t.other), label: 'Another number was scanned' }]} />
            <p className="mt-4 text-mute">You do not have to do all of it at once. The page remembers where you were.</p>
        </CentreShell>
    );
}
