import { router } from '@inertiajs/react';
import { CalendarPlus } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Button, Card, Pill } from '@/kit/ui';

interface Line { id: string; patient: string; patientId: string; phone: string | null; service: string; serviceId: string; person: string | null; until: string; part: 'any' | 'morning' | 'afternoon'; offered: boolean }
const parts = { any: 'Any time', morning: 'Morning', afternoon: 'Afternoon' };

export default function WaitingList({ waiting, mayBook, ...frame }: CentreFrame & { waiting: Line[]; mayBook: boolean }) {
    return (
        <CentreShell at="diary" title="Waiting list" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{waiting.length === 0 ? 'Nobody waits' : `${waiting.length} ${waiting.length === 1 ? 'person waits' : 'people wait'} for an earlier time`}</h2><p className="mt-1 text-lg">When a visit is cancelled, you see at once who could take the time.</p></div>
                <Button quiet className="max-sm:w-full" onClick={() => router.visit('/centre/diary')}>Diary</Button>
            </section>
            <Card title="Longest waiting first" className="mt-4">
                <List rows={waiting} id={(w) => w.id} caption="Waiting list" empty="Nobody waits. You can put a patient on this list while you book a visit." columns={[
                    { title: 'Name', cell: (w) => <b className="font-head text-lg">{w.patient}</b> },
                    { title: 'For', cell: (w) => <span className="whitespace-normal">{w.service}{w.person && `, ${w.person}`}</span> },
                    { title: 'When', cell: (w) => `${parts[w.part]}, until ${day(w.until)}` },
                    { title: 'Phone', cell: (w) => w.phone ?? 'None' },
                    { title: 'State', cell: (w) => (w.offered ? <Pill area="support">Got an offer</Pill> : <Pill area="day">Waiting</Pill>) },
                    { title: '', right: true, cell: (w) => mayBook && <span className="inline-flex flex-wrap gap-2"><Button quiet className="!min-h-11 flex-1" onClick={() => router.delete(`/centre/diary/waiting/${w.id}`)} aria-label={`Take ${w.patient} off the list`}>Take off</Button><Button icon={CalendarPlus} className="!min-h-11 flex-1" onClick={() => router.visit(`/centre/patients/${w.patientId}/visit?service=${w.serviceId}`)} aria-label={`Book ${w.patient}`}>Book</Button></span> },
                ]} />
            </Card>
        </CentreShell>
    );
}
