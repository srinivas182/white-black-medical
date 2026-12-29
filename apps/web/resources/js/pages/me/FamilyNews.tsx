import { newsText, newsTopics, shownNewsCode, topicWords, type MyFamilyPage, type MyFamilyRow, type MyRelative, type NewsTopic } from '@bwm/domain/family-news';
import { t } from '@bwm/domain/words';
import { router, useForm } from '@inertiajs/react';
import { Check, KeyRound, UserPlus, Users, X } from 'lucide-react';
import { useState } from 'react';
import { MyShell, shortDay } from '@/kit/MyShell';
import { small, taken } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { VisitCard } from '@/kit/visits';

function Topics({ value, onChange, error }: { value: NewsTopic[]; onChange: (v: NewsTopic[]) => void; error?: string }) {
    return <fieldset><legend className="mb-1.5 font-semibold">{t`What may this person know?`}</legend><div className="grid gap-2">{newsTopics.map((k) => { const on = value.includes(k); return <button key={k} type="button" role="checkbox" aria-checked={on} onClick={() => onChange(on ? value.filter((x) => x !== k) : [...value, k])} className={`flex min-h-12 items-center gap-3 rounded-2xl border-2 p-3 text-left ${on ? 'border-k bg-k-tint' : 'border-line bg-white'}`}><span className={`grid size-7 shrink-0 place-items-center rounded-lg border-2 ${on ? 'border-k bg-k text-white' : 'border-[#8b94a8]'}`}>{on && <Check size={18} aria-hidden />}</span>{topicWords(k)}</button>; })}</div>{error && <p role="alert" className="mt-1 font-semibold text-[#a3123f]">{error}</p>}</fieldset>;
}

function Add({ r, onDone }: { r: MyFamilyRow; onDone: () => void }) {
    const form = useForm<{ for: string; name: string; phone: string; who: string; topics: NewsTopic[] }>({ for: r.id, name: '', phone: '', who: '', topics: [] });
    const field = (k: 'name' | 'phone' | 'who', label: string, unit?: string) => <Field label={label} unit={unit} htmlFor={`fam-${k}`} error={form.errors[k]}><input id={`fam-${k}`} type={k === 'phone' ? 'tel' : 'text'} autoComplete="off" maxLength={k === 'name' ? 80 : k === 'phone' ? 30 : 40} value={form.data[k]} onChange={(e) => { form.setData(k, e.target.value); form.clearErrors(k); }} /></Field>;
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/me/stay/${r.link}/family`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            {field('name', t`Name of this person`)}{field('phone', t`Phone of this person`)}{field('who', t`Who is it?`, t`for example my sister`)}
            <Topics value={form.data.topics} onChange={(v) => { form.setData('topics', v); form.clearErrors('topics'); }} error={form.errors.topics} />
            <p className="rounded-2xl bg-[#f4f6fb] p-3.5">{t`The hospital never writes about your illness or your results. You can take this back at any time.`}</p>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>{t`Back`}</Button><Button type="submit" className="min-h-14" disabled={form.processing}>{t`Yes, this person may know`}</Button></div>
        </form>
    );
}

function One({ r, p }: { r: MyFamilyRow; p: MyRelative }) {
    const [change, setChange] = useState(false);
    const [topics, setTopics] = useState(p.topics);
    const path = `/me/stay/${r.link}/family/${p.id}`;
    const send = (to: string, data: { topics?: NewsTopic[] } = {}) => router.post(to, data, { preserveScroll: true, onSuccess: () => setChange(false) });
    return (
        <li data-area={p.yes ? 'money' : 'control'} className="grid gap-3 rounded-3xl border-[1.5px] border-line p-4">
            <div className="flex flex-wrap items-start justify-between gap-2"><div className="min-w-0"><h3 className="text-xl break-words">{p.name}</h3><p className="text-mute">{[p.who, p.phone].filter(Boolean).join(', ')}</p></div><Pill area={p.yes ? 'money' : 'control'} icon={p.yes ? Check : X}>{p.yes ? t`Gets news` : t`Gets no news`}</Pill></div>
            {p.yes && !change && <><ul className="grid gap-1">{p.topics.map((k) => <li key={k} className="flex items-center gap-2"><Check size={18} aria-hidden className="shrink-0" />{topicWords(k)}</li>)}</ul>
                {p.way !== 'app' && <p className="text-mute">{p.way === 'paper' ? t`The hospital has a paper that you signed.` : t`The hospital decided this when you could not.`}</p>}
                {p.stopped ? <p className="rounded-2xl bg-[#fff1cf] p-3.5">{t`Closed after five wrong codes. Make a new code.`}</p> : p.code && <div className="rounded-2xl bg-k-tint p-4"><p>{t`Tell ${p.name} this code, best by voice:`}</p><p className="num font-head text-3xl font-bold tracking-wider">{shownNewsCode(p.code)}</p></div>}</>}
            {change && <><Topics value={topics} onChange={setTopics} /><div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setChange(false)}>{t`Back`}</Button><Button disabled={topics.length === 0} onClick={() => send(path, { topics })}>{t`Save`}</Button></div></>}
            {!change && <div className="flex flex-wrap gap-2.5">{p.yes && <Button icon={X} quiet aria-label={t`No more news for ${p.name}`} onClick={() => send(`${path}/stop`)}>{t`No more news`}</Button>}<Button quiet className={small} aria-label={p.yes ? t`Change what ${p.name} may know` : t`Yes again: ${p.name}`} onClick={() => setChange(true)}>{p.yes ? t`Change` : t`Yes again`}</Button>{p.yes && <Button quiet icon={KeyRound} className={small} aria-label={t`New code for ${p.name}`} onClick={() => send(`${path}/code`)}>{t`New code`}</Button>}</div>}
            {p.told.length > 0 && <details><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">{t`What ${p.name} was told`} ({p.told.length})</summary><ol className="grid gap-2">{p.told.map((n) => <li key={n.id} className="border-b border-line pb-2 last:border-0"><p className="break-words">{newsText(n, r.who)}</p><p className="text-mute">{shortDay(n.at.slice(0, 10))}, {n.at.slice(11)}</p></li>)}</ol></details>}
        </li>
    );
}

/** The patient decides who may be told, and takes it back at any time. */
export default function FamilyNews({ page: { rows, most } }: { page: MyFamilyPage }) {
    const [at, setAt] = useState(rows[0]?.id ?? '');
    const r = rows.find((x) => x.id === at) ?? rows[0];
    const [adds, setAdds] = useState(false);
    const many = r?.people.filter((p) => p.yes).length ?? 0;
    return (
        <MyShell at="visits" title={t`Who may be told`} under={t`Your stay`}>
            {rows.length > 1 && <div className="mb-4 flex flex-wrap gap-2" role="group" aria-label={t`Which stay?`}>{rows.map((x) => <Button key={x.id} quiet={x.id !== r?.id} aria-pressed={x.id === r?.id} onClick={() => { setAt(x.id); setAdds(false); }}>{x.who}, {x.day ? shortDay(x.day) : t`now`}</Button>)}</div>}
            {r ? (
                <>
                    <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{many === 0 ? t`Nobody is told anything` : many === 1 ? t`One person gets news` : t`${many} people get news`}</h2><p className="mt-1.5 text-lg">{t`${r.centre} tells your family only what you allow. Without your yes, not even that ${r.who} is there.`}</p></section>
                    <div className="mt-4 grid items-start gap-4 lg:grid-cols-[2fr_1fr]">
                        <Card title={t`People`}>{r.people.length > 0 && <ul className="mb-4 grid gap-3">{r.people.map((p) => <One key={`${p.id}${p.yes}${p.topics.join()}`} r={r} p={p} />)}</ul>}{adds ? <Add key={r.id} r={r} onDone={() => setAdds(false)} /> : r.people.length < most ? <Button icon={UserPlus} className="min-h-14 max-sm:w-full" onClick={() => setAdds(true)}>{t`Somebody may know`}</Button> : <p className="text-mute">{t`At most ${most} people. Ask them to tell the others.`}</p>}</Card>
                        {r.visits && <Card title={t`When people may visit`}><VisitCard v={r.visits} today={r.today} /></Card>}
                    </div>
                </>
            ) : <Card title={t`Nothing to decide now`}><p className="flex items-start gap-2"><Users size={22} aria-hidden className="mt-0.5 shrink-0" />{t`When you are in hospital, or a day is planned, and the hospital sends news to families, you decide here who may be told. For that you need a code from the hospital once.`}</p></Card>}
            <Button quiet className="mt-4 max-sm:w-full" onClick={() => router.visit('/me/stay')}>{t`Your stay`}</Button>
        </MyShell>
    );
}
