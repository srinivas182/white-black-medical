import { cardPoints, cardStart, spacedCode, tripRules, type CardPart, type CardPerson, type MyCards, type NewCard } from '@bwm/domain/trips';
import { say, t } from '@bwm/domain/words';
import { router, useForm } from '@inertiajs/react';
import { Eye, Hash, HeartPulse, Pencil, Phone, Pill, Plus, Printer, ShieldCheck, Siren, Smartphone, Trash2, TriangleAlert, X, type LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { MyShell } from '@/kit/MyShell';
import { day } from '@/kit/money';
import { chip } from '@/kit/passport';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field } from '@/kit/ui';

const parts: Record<CardPart, { icon: LucideIcon; title: string; ask: string; hint: string }> = {
    allergies: { icon: TriangleAlert, title: 'You must not get', ask: 'What must you not get?', hint: 'For example: penicillin' },
    medicines: { icon: Pill, title: 'You take', ask: 'Which medicines do you take?', hint: 'Only what a crew should know' },
    illnesses: { icon: HeartPulse, title: 'You have', ask: 'Which long illnesses do you have?', hint: 'In your own words' },
};
const keys = Object.keys(parts) as CardPart[];
const box = '!size-6 !min-h-0 shrink-0';

/** One list, line by line. What stands in the passport is only offered. */
function Lines({ part, lines, offers, onChange, error }: { part: CardPart; lines: string[]; offers: string[]; onChange: (lines: string[]) => void; error?: string }) {
    const [text, setText] = useState('');
    const add = (line: string) => { const l = line.trim(); if (l && !lines.includes(l) && lines.length < tripRules.mostRows) onChange([...lines, l]); setText(''); };
    const left = offers.filter((o) => !lines.includes(o));
    return (
        <fieldset className="min-w-0"><legend className="font-head text-xl font-bold">{say(parts[part].ask)}</legend>
            {lines.length > 0 && <ul className="mt-2 grid gap-2">{lines.map((l) => <li key={l} className="flex items-center gap-2 rounded-2xl bg-k-tint py-1.5 pr-1.5 pl-4"><b className="min-w-0 flex-1 break-words">{l}</b><button type="button" aria-label={t`Take away ${l}`} onClick={() => onChange(lines.filter((x) => x !== l))} className="grid size-11 shrink-0 place-items-center rounded-xl"><X size={20} aria-hidden /></button></li>)}</ul>}
            {left.length > 0 && <div className="mt-2"><p className="text-mute">{t`From your passport. Tap what a crew may read:`}</p><div className="mt-1.5 flex flex-wrap gap-2">{left.map((o) => <button key={o} type="button" onClick={() => add(o)} className={`${chip(false)} gap-1.5 text-left`}><Plus size={18} aria-hidden /><span className="min-w-0 break-words">{o}</span></button>)}</div></div>}
            <div className="mt-2 flex items-end gap-2"><div className="min-w-0 flex-1"><Field label={t`One more`} htmlFor={`add-${part}`} error={error}><input id={`add-${part}`} maxLength={100} autoComplete="off" placeholder={say(parts[part].hint)} value={text} onChange={(e) => setText(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); add(text); } }} /></Field></div><Button quiet icon={Plus} aria-label={t`Add: ${say(parts[part].title)}`} onClick={() => add(text)}>{t`Add`}</Button></div>
        </fieldset>
    );
}

function Write({ p, onDone }: { p: CardPerson; onDone: () => void }) {
    const form = useForm<NewCard>(cardStart(p));
    const d = form.data;
    const e = form.errors as Record<string, string | undefined>;
    const of = (start: string) => Object.entries(e).find(([k]) => k === start || k.startsWith(`${start}.`))?.[1];
    const person = (i: number, now: Partial<NewCard['contacts'][number]>) => form.setData('contacts', d.contacts.map((c, n) => (n === i ? { ...c, ...now } : c)));
    return (
        <Card title={p.card ? t`Change the card` : t`Make the card`} note={p.name} className="lg:p-7">
            <form noValidate className="grid gap-6" onSubmit={(x) => { x.preventDefault(); form.put(`/me/emergency/${p.id}`, { onSuccess: () => { onDone(); window.scrollTo(0, 0); } }); }}>
                <p className="flex items-start gap-3 rounded-2xl bg-[#fff1cf] p-4"><Eye aria-hidden className="shrink-0" /><span>{t`Something is private, for example HIV or your mental health? It stands on the card only when you write it. The name of a medicine can say it too.`}</span></p>
                {keys.map((k) => <Lines key={k} part={k} lines={d[k]} offers={k === 'illnesses' ? [] : p.offers[k]} onChange={(l) => { form.setData(k, l); form.clearErrors(); }} error={of(k)} />)}
                <Field label={t`Something else a crew has to know?`} unit={t`if you like`} htmlFor="more" error={of('more')}><textarea id="more" rows={2} maxLength={300} placeholder={t`For example: I do not hear well`} value={d.more} onChange={(x) => form.setData('more', x.target.value)} /></Field>
                <fieldset className="min-w-0"><legend className="font-head text-xl font-bold">{t`Whom should they call?`}</legend><p className="text-mute">{t`Ask these people first.`}</p>
                    {d.contacts.map((c, i) => <div key={i} className="mt-2 grid gap-2.5 rounded-2xl border-[1.5px] border-line p-3.5 sm:grid-cols-3"><Field label={t`Name`} htmlFor={`c-name-${i}`} error={of(`contacts.${i}.name`)}><input id={`c-name-${i}`} autoComplete="off" value={c.name} onChange={(x) => person(i, { name: x.target.value })} /></Field><Field label={t`Who is it?`} htmlFor={`c-who-${i}`}><input id={`c-who-${i}`} autoComplete="off" placeholder={t`For example: my sister`} value={c.who} onChange={(x) => person(i, { who: x.target.value })} /></Field><Field label={t`Phone`} htmlFor={`c-phone-${i}`} error={of(`contacts.${i}.phone`)}><input id={`c-phone-${i}`} inputMode="tel" autoComplete="off" value={c.phone} onChange={(x) => person(i, { phone: x.target.value })} /></Field><Button quiet icon={X} className={`${small} justify-self-start`} onClick={() => form.setData('contacts', d.contacts.filter((_, n) => n !== i))}>{t`Take away`}</Button></div>)}
                    {d.contacts.length < tripRules.mostContacts && <Button quiet icon={Plus} className="mt-2" onClick={() => form.setData('contacts', [...d.contacts, { name: '', who: '', phone: '' }])}>{t`Add a person to call`}</Button>}
                </fieldset>
                <section className="rounded-2xl bg-k-tint p-4"><h3 className="text-xl">{t`Before you say yes`}</h3><ul className="mt-2 grid list-disc gap-1.5 pl-6">{cardPoints.map((x) => <li key={x}>{say(x)}</li>)}</ul>
                    {p.private && <p className="mt-2 font-semibold">{t`${p.name} is 12 years or older. Decide this together. You will see that the card was opened, not where.`}</p>}
                    <label className="mt-3 flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" className={box} checked={d.yes} onChange={(x) => { form.setData('yes', x.target.checked); form.clearErrors('yes'); }} />{t`I have read it, and I say yes`}</label>
                    {p.adult && <label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" className={box} checked={d.asked} onChange={(x) => form.setData('asked', x.target.checked)} />{t`${p.name} is an adult. I asked, and the answer is yes.`}</label>}
                    {e.yes && <p role="alert" className="mt-1 font-semibold text-bad">{e.yes}</p>}
                </section>
                <div className="flex flex-wrap gap-2.5"><Button quiet className="min-h-14 max-sm:w-full" onClick={onDone}>{t`Back`}</Button><Button type="submit" icon={ShieldCheck} className="min-h-14 flex-1 max-sm:w-full" disabled={form.processing}>{t`Save the card`}</Button></div>
            </form>
        </Card>
    );
}

/** The card as it lies in a wallet. */
function Paper({ p }: { p: CardPerson }) {
    const c = p.card!;
    const [words, setWords] = useState(c.paper);
    return (
        <>
            <section aria-label={t`Emergency card`} className="mx-auto w-full max-w-xl rounded-3xl border-[3px] border-bad bg-white p-5 print:max-w-none">
                <div className="flex items-center gap-3"><Siren size={32} aria-hidden className="shrink-0 text-bad" /><div className="min-w-0"><p className="font-head text-2xl leading-tight font-bold break-words">{p.name}</p><p>{t`Born ${day(p.birthDate)}`}</p></div></div>
                <div className="mt-3 flex flex-wrap items-center gap-4"><img src={c.picture} alt={t`Code of the card`} className="size-32 shrink-0" /><div className="min-w-44 flex-1"><p className="font-semibold">{t`Emergency card`}</p><p className="num text-3xl leading-tight" data-testid="card-code">{spacedCode(c.code)}</p><p className="text-mute">{t`Crews with Black and White Medicals: scan it, or type the number.`}</p></div></div>
                {words && <dl className="mt-3 grid gap-2 border-t-2 border-line pt-3">{keys.map((k) => <div key={k}><dt className="text-mute">{say(parts[k].title)}</dt><dd className="font-semibold break-words">{c[k].length ? c[k].join('; ') : t`Nothing is written`}</dd></div>)}{c.more && <div><dt className="text-mute">{t`More`}</dt><dd className="break-words">{c.more}</dd></div>}{c.contacts.map((x) => <div key={x.phone}><dt className="text-mute">{t`Call`}</dt><dd className="font-semibold break-words">{x.name}{x.who && `, ${x.who}`}: {x.phone}</dd></div>)}</dl>}
                <p className="mt-2 text-sm text-mute">{t`Changed on ${day(c.changed)}`}</p>
            </section>
            <div className="mx-auto mt-3 grid w-full max-w-xl gap-3 print:hidden">
                <label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" className={box} checked={words} onChange={(e) => setWords(e.target.checked)} /><span>{t`Print the words too`}<span className="block font-normal text-mute">{t`Then every crew can read it, also without our program. And whoever finds it.`}</span></span></label>
                <Button icon={Printer} className="min-h-14" onClick={() => window.print()}>{t`Print the card`}</Button>
            </div>
        </>
    );
}

/** What a crew may read when you cannot speak. */
export default function Emergency({ mine: { people } }: { mine: MyCards }) {
    const [who, setWho] = useState(people[0]?.id ?? '');
    const [at, setAt] = useState<'write' | 'off' | 'number' | null>(null);
    const [busy, setBusy] = useState(false);
    const p = people.find((x) => x.id === who);
    const go = { onStart: () => setBusy(true), onFinish: () => { setBusy(false); setAt(null); } };
    if (!p) return <MyShell at="passport" title={t`Emergency card`} under={t`First step`}><section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{t`First tell us who you are`}</h2><Button className="mt-4" onClick={() => router.visit('/me?add=1')}>{t`Add me`}</Button></section></MyShell>;
    const c = p.card;
    return (
        <MyShell at="passport" title={t`Emergency card`} under={t`What a crew may read when you cannot speak`}>
            {people.length > 1 && <div role="group" aria-label={t`Whose card`} className="mb-4 flex flex-wrap gap-2 print:hidden">{people.map((x) => <button key={x.id} type="button" aria-pressed={who === x.id} className={chip(who === x.id)} onClick={() => { setWho(x.id); setAt(null); }}>{x.name}</button>)}</div>}
            {at === 'write' ? <Write key={p.id} p={p} onDone={() => setAt(null)} /> : !c ? (
                <>
                    <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{t`Help a crew to help you`}</h2><p className="mt-1 max-w-2xl text-lg">{t`You choose what stands on the card. It opens only with its number, and you see who opened it.`}</p><Button icon={Siren} className="mt-4 min-h-14 text-xl max-sm:w-full" onClick={() => setAt('write')}>{t`Make the card`}</Button></section>
                    <ul className="mt-4 grid gap-3 md:grid-cols-3">{([[Pencil, t`You write it`, t`Allergies, medicines, long illnesses, and whom to call.`], [Printer, t`You carry it`, t`On paper in your wallet, or as a picture on your phone.`], [Eye, t`You see who looked`, t`A message each time, with a name and a reason.`]] as const).map(([Icon, title, text]) => <li key={title} className="rounded-3xl bg-k-tint p-4"><Icon aria-hidden /><b className="mt-2 block font-head text-lg">{title}</b>{text}</li>)}</ul>
                </>
            ) : (
                <>
                    <div className="print:hidden"><Tiles tiles={[{ area: 'store', icon: TriangleAlert, value: String(c.allergies.length), label: t`Must not get` }, { area: 'money', icon: Pill, value: String(c.medicines.length), label: t`Medicines` }, { area: 'centres', icon: Phone, value: String(c.contacts.length), label: t`To call` }, { area: 'control', icon: Eye, value: String(p.looks.length), label: t`Opened` }]} /></div>
                    <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.2fr_1fr]">
                        <div className="min-w-0"><Paper key={`${p.id}${c.code}`} p={p} /></div>
                        <div className="grid min-w-0 gap-4 print:hidden">
                            <Card title={t`Who opened it`}>{p.looks.length ? <ul className="grid gap-2">{p.looks.map((l) => <li key={l.id} className="border-b border-line pb-2 break-words"><b>{day(l.at.slice(0, 10))}, {l.at.slice(11)}</b><span className="block">{l.by ? `${l.by}. ${say(l.reason ?? '')}` : t`Opened. Where and why is private.`}</span></li>)}</ul> : <p>{t`Nobody yet.`}</p>}</Card>
                            <Card title={t`Change something`}>
                                {at === null && <div className="grid gap-2.5"><Button icon={Pencil} className="min-h-14" onClick={() => { setAt('write'); window.scrollTo(0, 0); }}>{t`Change the card`}</Button><Button quiet icon={Hash} onClick={() => setAt('number')}>{t`I lost the card`}</Button><Button quiet icon={Trash2} onClick={() => setAt('off')}>{t`Delete the card`}</Button></div>}
                                {at === 'number' && <div className="grid gap-2.5"><p>{t`The card gets a new number. The old one opens nothing any more. Then print it again.`}</p><Button disabled={busy} onClick={() => router.post(`/me/emergency/${p.id}/number`, {}, go)}>{t`Give it a new number`}</Button><Button quiet onClick={() => setAt(null)}>{t`Back`}</Button></div>}
                                {at === 'off' && <div className="grid gap-2.5"><p>{t`Nobody can open it any more, and the words are erased here.`}</p><Button disabled={busy} onClick={() => router.delete(`/me/emergency/${p.id}`, go)}>{t`Yes, delete it`}</Button><Button quiet onClick={() => setAt(null)}>{t`Keep it`}</Button></div>}
                            </Card>
                            <p className="flex items-start gap-3 rounded-3xl bg-[#e8ecff] p-4"><Smartphone aria-hidden className="shrink-0" /><span>{t`Fill in the emergency information of your phone too. Any crew can read that from the locked screen, also without our program.`}</span></p>
                        </div>
                    </div>
                </>
            )}
        </MyShell>
    );
}
