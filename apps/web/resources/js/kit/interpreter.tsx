import { t } from '@bwm/domain/words';
import { interpreters, type InRoom, type InterpreterKind } from '@bwm/domain/room';
import { Languages, UserMinus } from 'lucide-react';
import { useState } from 'react';
import { Button, Card, Choice, Field } from './ui';

type Step = (path: string, body?: Record<string, unknown>) => Promise<boolean>;
const words = { asked: 'The patient has to say yes first.', no: 'The patient said no. Ask who else would be fine.', coming: 'The patient said yes. The link is on its way.', here: 'Promised to say all and to tell nobody.' } as const;

/** The doctor asks somebody to translate. */
export function AskInterpreter({ now, may, step, busy, errors, fixed }: { now: InRoom | null; may: boolean; step: Step; busy: boolean; errors: Record<string, string>; fixed: (f: string) => void }) {
    const [open, setOpen] = useState(false);
    const [t, setT] = useState<{ name: string; language: string; phone: string; kind: InterpreterKind | ''; adult: boolean }>({ name: '', language: '', phone: '', kind: '', adult: false });
    const field = (k: 'name' | 'language' | 'phone') => ({ id: `tolk-${k}`, value: t[k], autoComplete: 'off', onChange: (e: { target: { value: string } }) => { setT({ ...t, [k]: e.target.value }); fixed(k); } });
    if (!now && !may) return null;
    return (
        <Card area="support" title="Interpreter" note={now ? undefined : 'When you and the patient do not speak the same language well'}>
            {now && <div className="mb-3 flex items-start gap-3"><Languages aria-hidden className="mt-0.5 shrink-0" /><span className="min-w-0 break-words"><b>{now.name}, {now.language}</b><span className="block text-mute">{words[now.state]}</span></span></div>}
            {now && now.state !== 'no' && <Button quiet icon={UserMinus} disabled={busy} onClick={() => void step('interpreter/end')}>{now.state === 'asked' ? 'Do not ask' : 'Interpreter goes out'}</Button>}
            {may && (!now || now.state === 'no') && !open && <Button quiet icon={Languages} onClick={() => setOpen(true)}>Ask an interpreter</Button>}
            {may && open && (!now || now.state === 'no') && (
                <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); void step('interpreter', t).then((ok) => ok && setOpen(false)); }}>
                    <fieldset><legend className="mb-1.5 font-semibold">Who is it?</legend><div className="grid gap-2">{(Object.keys(interpreters) as InterpreterKind[]).map((k) => <Choice key={k} on={t.kind === k} title={interpreters[k].title} note={interpreters[k].note} onPick={() => { setT({ ...t, kind: k }); fixed('kind'); }} />)}</div>{errors.kind && <p role="alert" className="mt-1 font-semibold text-bad">{errors.kind}</p>}</fieldset>
                    <Field label="Name of the interpreter" htmlFor="tolk-name" error={errors.name}><input {...field('name')} maxLength={80} /></Field>
                    <Field label="Language" htmlFor="tolk-language" error={errors.language}><input {...field('language')} maxLength={40} placeholder="isiZulu" /></Field>
                    <Field label="Mobile phone" htmlFor="tolk-phone" error={errors.phone}><input {...field('phone')} type="tel" maxLength={30} /></Field>
                    <label className="flex min-h-12 items-center gap-3 font-normal"><input type="checkbox" checked={t.adult} onChange={(e) => { setT({ ...t, adult: e.target.checked }); fixed('adult'); }} className="!size-6 !min-h-0 shrink-0" />This person is 18 or older</label>
                    {errors.adult && <p role="alert" className="font-semibold text-bad">{errors.adult}</p>}
                    <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setOpen(false)}>Back</Button><Button type="submit" className="flex-1" disabled={busy}>Ask the patient first</Button></div>
                </form>
            )}
        </Card>
    );
}

/** The patient decides who listens. */
export function MeetInterpreter({ now, doctor, step, busy }: { now: InRoom | null; doctor: string; step: Step; busy: boolean }) {
    if (!now || now.state === 'no') return null;
    if (now.state !== 'asked') return <p className="flex flex-wrap items-center gap-3 rounded-3xl bg-[#e8ecff] p-4"><Languages aria-hidden className="shrink-0" /><span className="min-w-48 flex-1 break-words">{t`${now.name} translates ${now.language}.`} {now.state === 'coming' && t`Will be here soon.`}</span><Button quiet disabled={busy} onClick={() => void step('interpreter/end')}>{t`Send out`}</Button></p>;
    return (
        <section aria-label={t`Interpreter`} data-area="support" className="rounded-3xl bg-k-tint p-4 sm:p-5">
            <h2 className="text-2xl break-words">{t`May ${now.name} translate for you?`}</h2>
            <p className="mt-1.5">{t`${doctor} asks. ${now.kind}, ${now.language}. This person hears everything and must tell nobody. You can say no, and you can send the person out at any time.`}</p>
            <div className="mt-3.5 flex flex-wrap gap-2.5 max-sm:*:w-full"><Button quiet className="min-h-14" disabled={busy} onClick={() => void step('interpreter', { yes: false })}>{t`No, thank you`}</Button><Button className="min-h-14" disabled={busy} onClick={() => void step('interpreter', { yes: true })}>{t`Yes, that is fine`}</Button></div>
        </section>
    );
}
