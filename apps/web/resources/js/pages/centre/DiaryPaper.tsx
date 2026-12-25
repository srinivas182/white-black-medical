import { addDays } from '@bwm/domain/visit';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, ChevronLeft, ChevronRight, Printer } from 'lucide-react';
import { OwnLogo, ownStyle, type OwnLook } from '@/kit/look';
import { day as dayText } from '@/kit/money';
import { Button } from '@/kit/ui';
import type { VisitLine } from '@/kit/VisitList';

type Line = VisitLine & { phone: string | null; number: number };

/** The day on paper, for when the power or the internet is off. One list per person, with room to write. */
export default function DiaryPaper({ day, today, made, by, centre, look, visits }: { day: string; today: string; made: string; by: string; centre: string; look: OwnLook; visits: Line[] }) {
    const go = (to: string) => router.get('/centre/diary/paper', { day: to });
    const people = [...new Set(visits.map((v) => v.person))].sort();
    return (
        <main className="mx-auto max-w-[56rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="day" style={ownStyle(look.colour)}>
            <Head title={`Visits ${day}`} />
            <div className="mb-6 flex flex-wrap gap-2.5 print:hidden">
                <Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/diary?day=${day}`)}>Diary</Button>
                <Button quiet icon={ChevronLeft} aria-label="Day before" onClick={() => go(addDays(day, -1))} />
                <Button quiet icon={ChevronRight} aria-label="Day after" onClick={() => go(addDays(day, 1))} />
                <Button icon={Printer} className="max-sm:w-full" onClick={() => window.print()}>Print or save as PDF</Button>
            </div>
            <header className={`flex flex-wrap items-end justify-between gap-4 border-b-2 pb-4 ${look.colour ? 'border-k' : 'border-ink'}`}><div><OwnLogo logo={look.logo} className="mb-2 h-14 max-w-56 !p-0" /><p className="font-head text-xl font-bold break-words">{centre}</p></div><div className="sm:text-right"><h1 className="text-3xl">{day === today ? 'Visits today' : 'Visits'}</h1><p className="text-lg">{dayText(day)}, {visits.length} {visits.length === 1 ? 'visit' : 'visits'}</p></div></header>
            {visits.length === 0 && <p className="py-6 text-lg">Nothing is booked on this day.</p>}
            {people.map((p) => (
                <section key={p} className="py-5">
                    <h2 className="mb-2 text-xl break-words">{p}</h2>
                    <ul>{visits.filter((v) => v.person === p).map((v) => (
                        <li key={v.id} className="grid break-inside-avoid grid-cols-[4rem_1fr] gap-x-3 gap-y-1 border-t border-line py-2.5 sm:grid-cols-[4rem_1fr_12rem_4rem] print:grid-cols-[4rem_1fr_12rem_4rem]">
                            <b className="num text-lg">{v.time}</b>
                            <span className="min-w-0 break-words"><b>{v.patient}</b> (file {v.number})<span className="block">{v.service}, {v.minutes} min{v.room && `, ${v.room}`}{v.video && ', online: call by phone'}</span><span className="num block">{v.phone ?? 'No phone number'}</span></span>
                            <span className="self-end border-b border-ink pt-6 text-mute max-sm:col-start-2 print:col-start-auto">Remark</span>
                            <span className="self-center max-sm:col-start-2 print:col-start-auto"><span aria-hidden className="mr-2 inline-block size-5 rounded border-2 border-ink align-middle" />Here</span>
                        </li>
                    ))}</ul>
                </section>
            ))}
            <section className="break-inside-avoid border-t border-line py-5"><h2 className="mb-1 text-xl">Came without a booking</h2><p className="text-mute">Name, phone number, time</p>{[0, 1, 2, 3].map((i) => <div key={i} className="h-10 border-b border-ink" />)}</section>
            <p className="text-mute">Made {made} by {by}. This paper has names of patients: keep it with you. When everything works again, type in what you wrote and shred it.</p>
        </main>
    );
}
