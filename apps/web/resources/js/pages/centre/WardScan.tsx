import { scanSays, type Scan, type ScanHome, type ScanPatient } from '@bwm/domain/ward-scan';
import { router } from '@inertiajs/react';
import { Archive, Check, OctagonX, ScanLine, Syringe, UserRound, UsersRound } from 'lucide-react';
import { useState } from 'react';
import { BedTabs } from '@/kit/beds';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { ScanCard, ScanField, useScan, WhoCard } from '@/kit/scan';
import { Tiles } from '@/kit/Tiles';
import { Button, Card } from '@/kit/ui';

/** First the band, then the box. One field, and it is always ready. */
export default function WardScan({ scan: h, ...frame }: CentreFrame & { scan: ScanHome }) {
    const [who, setWho] = useState<ScanPatient | null>(null);
    const [mine, setMine] = useState(h.mine);
    const { last, error, busy, send, clear } = useScan({ stay: who?.stay }, (s: Scan) => {
        if (s.result === 'cupboard' && s.cupboard) router.visit(`/centre/beds/cupboards/${s.cupboard}`);
        if (s.result === 'patient' && s.patient) setWho(s.patient);
        setMine((m) => ({ scans: m.scans + 1, patients: m.patients + (s.result === 'patient' && !who ? 1 : 0), fits: m.fits + (s.result === 'fits' ? 1 : 0), stopped: m.stopped + (scanSays(s.result).look === 'stop' ? 1 : 0) }));
    });
    const gives = !!frame.can.medicineRound && frame.new.includes('medicine-round');
    const next = () => { setWho(null); clear(); };
    return (
        <CentreShell at="beds" title="Scan" frame={frame}>
            {!who && <BedTabs at="scan" can={{ ask: false, setup: false }} shift={!!frame.can.wardShift && frame.new.includes('ward-nurse')} round={!!frame.can.round && frame.new.includes('ward-round')} medicines={!!frame.can.stayMedicines && frame.new.includes('stay-medicines')} />}
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                {who ? <><WhoCard s={who} /><Button quiet icon={UserRound} className="min-h-14 max-sm:w-full" onClick={next}>Next patient</Button></> : <div className="min-w-60 flex-1"><h2 className="text-3xl">First the band</h2><p className="mt-1 text-lg">Scan the band at the wrist, never a copy from a door or a trolley. Then the box.</p></div>}
            </section>
            <div aria-live="polite" className="mt-4 empty:hidden">{last && <ScanCard s={last} name={who?.name} />}</div>
            <Card area="support" title={who ? 'Now the box' : 'Scan the band'} note="A scanner types it by itself. With the camera of a phone, use the care app" className="mt-4">
                <div className="grid gap-4"><ScanField id="scan-code" label={who ? 'Code of the box' : 'Code of the band'} hint="or type the numbers under the bars" error={error} busy={busy} onCode={(c) => void send(c)} />
                    {who && <div className="flex flex-wrap gap-2.5 max-sm:*:w-full">{gives && <Button icon={Syringe} onClick={() => router.visit(`/centre/stays/${who.stay}/give`)}>Give and write it down</Button>}{h.medicines && frame.can.stayMedicines && <Button quiet onClick={() => router.visit(`/centre/stays/${who.stay}/medicines`)}>All signed medicines</Button>}{h.can.take && <Button quiet icon={Archive} onClick={() => router.visit(`/centre/stays/${who.stay}/items`)}>Take from a cupboard</Button>}</div>}
                    {!h.medicines && <p className="text-mute">Doctors do not sign medicines in the program here. So a scan can only say who this is, and if a box has ended or was pulled back.</p>}</div>
            </Card>
            <Tiles tiles={[{ area: 'centres', icon: ScanLine, value: String(mine.scans), label: 'My scans today' }, { area: 'support', icon: UsersRound, value: String(mine.patients), label: 'Patients' }, { area: 'money', icon: Check, value: String(mine.fits), label: 'Fit a signed line' }, { area: 'store', icon: OctagonX, value: String(mine.stopped), label: 'Stopped' }]} />
            <p className="mt-4 text-mute">A scan compares words and numbers. It does not know the dose, the time, or how the patient is. That a medicine was given is not written on this page: {gives ? 'open the medicine round' : 'use the medicine paper of your hospital'}.</p>
        </CentreShell>
    );
}
