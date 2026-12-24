import { router } from '@inertiajs/react';
import { BadgeCheck, FolderOpen, UserPlus } from 'lucide-react';
import { useState } from 'react';
import { day, idKinds } from './PatientForm';
import { Button } from './ui';

export interface Check { id: { kind: string; number: string } | null; maybe: { id: string; number: number; name: string; birthDate: string; why: string; sure: boolean }[] }

/** Somebody booked online. The desk looks at the ID and says which file it is. */
export function WhoIsThis({ patient, check }: { patient: { id: string; name: string }; check: Check }) {
    const [busy, setBusy] = useState(false);
    const [asked, setAsked] = useState<string | null>(null);
    const send = (body: { same?: string; id_seen: boolean }) => router.post(`/centre/patients/${patient.id}/check`, body, { preserveScroll: false, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setAsked(null); } });
    const chosen = check.maybe.find((m) => m.id === asked);
    return (
        <section aria-label="Check who this is" className="mt-4 rounded-3xl bg-[#fff1cf] p-4 sm:p-5">
            <h2 className="text-2xl">Who is this?</h2>
            <p className="mt-1">{patient.name} booked online. Look at the ID and at the face{check.id ? <>. The number should be <b className="break-words">{check.id.number}</b> ({idKinds[check.id.kind as keyof typeof idKinds]})</> : ''}.</p>
            {check.maybe.length > 0 && (
                <>
                    <h3 className="mt-4 text-lg">This may be the same person</h3>
                    <ul className="my-3 grid gap-2.5">
                        {check.maybe.map((m) => (
                            <li key={m.id} className="flex flex-wrap items-center gap-3 rounded-2xl bg-white p-3.5">
                                <span className="min-w-44 flex-1"><b className="font-head text-lg">{m.name}</b><span className="block">Born {day(m.birthDate)}, file {m.number}</span><span className="block text-mute">{m.why}</span></span>
                                <Button quiet icon={FolderOpen} className="max-sm:w-full" onClick={() => router.visit(`/centre/patients/${m.id}`)} aria-label={`Look at file ${m.number}`}>Look</Button>
                                <Button icon={BadgeCheck} className="max-sm:w-full" onClick={() => setAsked(m.id)} aria-label={`Same person as file ${m.number}`}>Same person</Button>
                            </li>
                        ))}
                    </ul>
                </>
            )}
            {chosen ? (
                <div role="alert" className="rounded-2xl border-2 border-warn bg-white p-4">
                    <p className="font-head text-lg font-bold">Put both files together?</p>
                    <p>The visits go to file {chosen.number} of {chosen.name}. This cannot be taken back.</p>
                    <div className="mt-3 flex flex-wrap gap-2.5"><Button quiet onClick={() => setAsked(null)}>Back</Button><Button disabled={busy} className="flex-1 sm:flex-none" onClick={() => send({ same: chosen.id, id_seen: true })}>Yes, one file</Button></div>
                </div>
            ) : (
                <div className="mt-3 flex flex-wrap gap-2.5">
                    <Button quiet={check.maybe.length > 0} icon={UserPlus} disabled={busy} className="max-sm:w-full" onClick={() => send({ id_seen: true })}>{check.maybe.length ? 'Somebody else: a new patient' : 'I saw the ID: a new patient'}</Button>
                    {check.id && <Button quiet disabled={busy} className="max-sm:w-full" onClick={() => send({ id_seen: false })}>New patient, no ID here</Button>}
                </div>
            )}
        </section>
    );
}

/** Shown once, on the screen of the desk. */
export function AppCode({ code, name }: { code: string; name: string }) {
    return (
        <section aria-label="Code for the app" className="hero mt-4 rounded-3xl p-5">
            <h2 className="text-2xl">Code for {name}</h2>
            <p data-testid="app-code" className="num my-2 text-5xl tracking-wide">{code.slice(0, 4)} {code.slice(4)}</p>
            <p>Look at the ID first. Give the code only to {name}, or to the parent of a child. In the app: Visits, "I have a code". It works once, for 15 minutes.</p>
        </section>
    );
}
