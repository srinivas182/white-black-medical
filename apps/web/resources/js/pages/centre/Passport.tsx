import { notShared, shareRules, type KnownBy, type SharedPassport, type ShareReason } from '@bwm/domain/share';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, DoorOpen, FileText, Hand, HeartPulse, Info, Pill, Send, ShieldAlert, Stethoscope } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Story, Trends } from '@/kit/passport';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Choice, Field } from '@/kit/ui';

/** Without the code nothing opens. */
function WithCode({ base }: { base: string }) {
    const form = useForm<{ code: string; known: KnownBy | '' }>({ code: '', known: '' });
    return (
        <Card title="The patient has a code" note="In the app: Passport, Share. 8 numbers.">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`${base}/open`); }}>
                <Field label="Code of the patient" htmlFor="code" error={form.errors.code}><input id="code" inputMode="numeric" autoComplete="off" maxLength={11} className="!text-2xl tracking-wide tabular-nums" value={form.data.code} onChange={(e) => { form.setData('code', e.target.value); form.clearErrors('code'); }} /></Field>
                <fieldset><legend className="mb-2 font-semibold">How do you know that it is this person?</legend><div className="grid gap-2">{(Object.keys(shareRules.known) as KnownBy[]).map((k) => <Choice key={k} on={form.data.known === k} onPick={() => { form.setData('known', k); form.clearErrors('known'); }} title={shareRules.known[k]} />)}</div>{form.errors.known && <p role="alert" className="mt-2 font-semibold text-bad">{form.errors.known}</p>}</fieldset>
                <Button type="submit" icon={DoorOpen} className="min-h-14" disabled={form.processing}>Open the passport</Button>
            </form>
        </Card>
    );
}

function AskFor({ base, may, asked }: { base: string; may: boolean; asked: SharedPassport['asked'] }) {
    const form = useForm<{ reason: ShareReason | '' }>({ reason: '' });
    const waits = { asked: 'You asked today. The patient has not answered yet.', ready: 'The patient said yes and has a code. Ask for it.', refused: 'The patient said no. That is fine, and it changes nothing in your care.' };
    return (
        <Card title="Ask the patient" note="The question goes to the phone. The patient chooses what and for how long.">
            {!may ? <p>This patient has not connected your centre in the app. Ask in person: Passport, Share, Make the code.</p> : asked ? <p className="rounded-2xl bg-k-tint p-3.5">{waits[asked]}</p> : (
                <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`${base}/ask`); }}>
                    <Field label="Why do you ask? The patient reads this" htmlFor="reason" error={form.errors.reason}><select id="reason" value={form.data.reason} onChange={(e) => { form.setData('reason', e.target.value as ShareReason); form.clearErrors(); }}><option value="">Choose</option>{Object.entries(shareRules.reasons).map(([k, words]) => <option key={k} value={k}>{words}</option>)}</select></Field>
                    <Button type="submit" quiet icon={Send} disabled={form.processing}>Ask</Button>
                </form>
            )}
        </Card>
    );
}

export default function Passport({ patient: p, mayAsk, asked, share: s, ...frame }: CentreFrame & SharedPassport) {
    const base = `/centre/patients/${p.id}/passport`;
    const back = <Button quiet icon={ArrowLeft} className="max-sm:w-full" onClick={() => router.visit(`/centre/patients/${p.id}`)}>Back to the file</Button>;
    const missing = s ? notShared(s.shows) : [];
    const basics = !!s?.shows.includes('basics');
    const now = s?.medicines.filter((m) => !m.ended) ?? [];
    return (
        <CentreShell at="patients" title="Health passport" frame={frame}>
            <section className="hero mb-4 flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{p.name}</h2><p className="mt-1 text-lg">Born {day(p.birthDate)}. {s ? `Open until ${s.until}. The patient sees your name.` : 'Closed. Only the patient can open it.'}</p></div>
                {back}
            </section>
            {!s && <div className="grid items-start gap-4 lg:grid-cols-2"><WithCode base={base} /><AskFor base={base} may={mayAsk} asked={asked} /></div>}
            {s && (
                <>
                    <p className="mb-4 flex items-start gap-3 rounded-3xl bg-[#fff1cf] p-4"><Info aria-hidden className="mt-0.5 shrink-0" /><span><b>This may not be all.</b> Ask the patient too. {missing.length > 0 && `Not shared: ${missing.join(', ')}. `}Nothing is copied into your file: write down what counts for your care.</span></p>
                    {basics && (
                        <div className="grid items-start gap-4 lg:grid-cols-2">
                            <Card area="store" title="Allergies" note="In the words of the patient">{s.allergies.length === 0 ? <p>Nothing written down. That does not mean that there are none.</p> : <ul className="grid gap-2.5">{s.allergies.map((a) => <li key={a.id} className="rounded-2xl bg-[#fde7ea] p-3"><b className="font-head text-lg break-words">{a.name}</b>{a.what && <span className="block break-words">{a.what}</span>}</li>)}</ul>}</Card>
                            <Card area="money" title="Medicines" note="In the words of the patient, not checked">{s.medicines.length === 0 ? <p>Nothing written down.</p> : <ul className="grid gap-2.5">{[...now, ...s.medicines.filter((m) => m.ended)].map((m) => <li key={m.id} className={`rounded-2xl border-[1.5px] border-line p-3 ${m.ended ? 'bg-[#f1f4fa]' : ''}`}><b className="font-head text-lg break-words">{m.name}</b><span className="block break-words">{[m.how, m.since && `since ${day(m.since)}`, m.from && `from ${m.from}`].filter(Boolean).join(', ')}</span>{m.ended && <span className="block text-mute">Stopped on {day(m.ended)}</span>}</li>)}</ul>}</Card>
                        </div>
                    )}
                    <Tiles tiles={[
                        { area: 'store', icon: ShieldAlert, value: basics ? String(s.allergies.length) : '?', label: 'Allergies', note: basics ? 'Written by the patient' : 'Not shared' },
                        { area: 'money', icon: Pill, value: basics ? String(now.length) : '?', label: 'Medicines', note: basics ? 'Taken now' : 'Not shared' },
                        { area: 'centres', icon: Stethoscope, value: s.shows.includes('visits') ? String(s.entries.filter((e) => e.kind === 'visit').length) : '?', label: 'Visits', note: s.shows.includes('visits') ? 'Shared with you' : 'Not shared' },
                        { area: 'control', icon: FileText, value: s.shows.includes('papers') ? String(s.entries.filter((e) => e.kind === 'paper').length) : '?', label: 'Papers', note: s.shows.includes('papers') ? 'Photos of the patient' : 'Not shared' },
                    ]} />
                    <Trends entries={s.entries} note="Machines and methods differ between centres." />
                    <Story title="The story" entries={s.entries} paperAt={`${base}/papers`} more={s.more ? 'The newest 200 lines are shown.' : null} />
                    <div className="mt-4 grid items-start gap-4 lg:grid-cols-2"><Card title="Vitals and treatment here" note="Your own file of this patient"><Button quiet icon={HeartPulse} onClick={() => router.visit(`/centre/patients/${p.id}/care`)}>Open</Button></Card><Card title="Need it longer?" note="Ask the patient for a new code. It takes the place of this one."><details><summary className="inline-flex min-h-11 cursor-pointer items-center gap-2 font-semibold"><Hand size={19} aria-hidden />Type a new code</summary><div className="mt-3"><WithCode base={base} /></div></details></Card></div>
                </>
            )}
        </CentreShell>
    );
}
