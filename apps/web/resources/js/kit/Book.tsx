import { Building2, CalendarCheck, Video } from 'lucide-react';
import { useState } from 'react';
import { doctorOf, doctors, patientOf, rand, today } from '@/visit/sample';
import { step, useVisits } from '@/visit/store';
import { book, type Visit, type VisitType } from '@/visit/visit';
import { Button, Choice, Field, Notice, Steps, type Message } from './ui';

/** Book a visit in three short steps. The patient and the front desk use the same one. */
export function Book({ patientId, who, onBooked }: { patientId: string; who: 'patient' | 'desk'; onBooked: (visit: Visit) => void }) {
    const visits = useVisits();
    const [at, setAt] = useState(0);
    const [doctorId, setDoctor] = useState('d1');
    const [type, setType] = useState<VisitType>('centre');
    const [time, setTime] = useState('');
    const [reason, setReason] = useState('');
    const [message, setMessage] = useState<Message | null>(null);
    const doctor = doctorOf(doctorId);
    const taken = (t: string) => visits.some((v) => v.doctorId === doctorId && v.time === t && v.stage !== 'done');

    const next = () => {
        if (at === 1 && !time) return setMessage({ kind: 'stopped', title: 'Choose a time', text: 'Tap one of the open times, then go on.' });
        setMessage(null);
        setAt(at + 1);
    };
    const save = () => {
        const result = step((all) => book(all, { id: crypto.randomUUID(), patientId, doctorId, time, type, reason }));
        if (result.ok) return onBooked(result.visit);
        setMessage({ kind: 'stopped', title: 'Not booked yet', text: result.reason });
    };

    return (
        <div>
            <Steps names={['Doctor', 'Time', 'Reason']} current={at} />
            <Notice message={message} />
            {at === 0 && (
                <div className="grid gap-2.5 lg:grid-cols-3" role="group" aria-label="Doctor">
                    {doctors.map((d) => <Choice key={d.id} on={d.id === doctorId} onPick={() => { setDoctor(d.id); setTime(''); setType('centre'); }} title={d.name} note={`${d.kind}, ${rand(d.priceCents)}`} />)}
                </div>
            )}
            {at === 1 && (
                <div className="grid gap-5">
                    <div className="grid gap-2.5 sm:grid-cols-2" role="group" aria-label="Kind of visit">
                        <Choice on={type === 'centre'} onPick={() => setType('centre')} title="At the centre" note="See the doctor in person" icon={Building2} area="centres" />
                        {doctor.types.includes('video') && <Choice on={type === 'video'} onPick={() => setType('video')} title="Video visit" note="From home, on your phone" icon={Video} area="support" />}
                    </div>
                    <div>
                        <p className="mb-2 font-semibold">{today}</p>
                        <div className="grid grid-cols-3 gap-2.5 sm:grid-cols-4" role="group" aria-label="Time">
                            {doctor.times.map((t) => (
                                <button key={t} type="button" disabled={taken(t)} aria-pressed={time === t} onClick={() => setTime(t)} className={`num min-h-14 rounded-2xl border-2 text-xl disabled:border-line disabled:bg-[#f1f4fa] disabled:text-mute disabled:line-through ${time === t ? 'border-k bg-k text-white' : 'border-line hover:border-k-light'}`}>{t}</button>
                            ))}
                        </div>
                    </div>
                </div>
            )}
            {at === 2 && (
                <div className="grid gap-4">
                    <p className="rounded-2xl bg-k-tint p-4 text-lg">{who === 'desk' && <><b>{patientOf(patientId).name}</b>, </>}<b>{doctor.name}</b>, {time}, {type === 'video' ? 'video visit' : 'at the centre'}. {rand(doctor.priceCents)}.</p>
                    <Field label={who === 'patient' ? 'Why do you want to see the doctor?' : 'Reason for the visit'} htmlFor="reason"><textarea id="reason" rows={3} maxLength={300} value={reason} onChange={(e) => setReason(e.target.value)} placeholder="For example: cough for five days" /></Field>
                </div>
            )}
            <div className="mt-5 flex gap-2.5">
                {at > 0 && <Button quiet onClick={() => { setMessage(null); setAt(at - 1); }}>Back</Button>}
                {at < 2 ? <Button className="flex-1 sm:flex-none" onClick={next}>Next</Button> : <Button className="flex-1 sm:flex-none" icon={CalendarCheck} onClick={save}>Book this visit</Button>}
            </div>
        </div>
    );
}
