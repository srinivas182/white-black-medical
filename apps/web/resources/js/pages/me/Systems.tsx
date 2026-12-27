import { firstTicks, inOrder, kindWords, whatWords, type ExchangeKind, type MySystem, type MySystems } from '@bwm/domain/exchange';
import { fileParts } from '@bwm/domain/inspect';
import { say, t } from '@bwm/domain/words';
import { router } from '@inertiajs/react';
import { Check, Eye, LockKeyhole, MonitorSmartphone, ShieldCheck, X } from 'lucide-react';
import { useState } from 'react';
import { Kinds } from '@/kit/exchange';
import { when } from '@/kit/lab';
import { day } from '@/kit/money';
import { MyShell } from '@/kit/MyShell';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

/** One system: who, why, what it reads, and every time that it did. */
function One({ s }: { s: MySystem }) {
    const [ask, setAsk] = useState(false);
    const [kinds, setKinds] = useState<ExchangeKind[]>(firstTicks(s.offers));
    const go = (step: 'yes' | 'stop') => router.post(`/me/systems/${s.link}/${s.id}/${step}`, step === 'yes' ? { kinds } : {}, { preserveScroll: true, onSuccess: () => setAsk(false) });
    return (
        <section aria-label={t`${s.name} for ${s.who}`} className="grid gap-3 rounded-3xl border-[1.5px] border-line bg-white p-4 sm:p-5">
            <div className="flex flex-wrap items-start justify-between gap-2"><div className="min-w-0"><h2 className="text-2xl break-words">{s.name}</h2><p className="break-words">{t`${s.company}. For ${s.who}, from the file at ${s.centre}`}</p></div>
                <Pill area={s.yes ? 'money' : s.state === 'on' ? 'day' : 'control'}>{s.yes ? t`Can read` : s.state === 'on' ? t`Cannot read` : t`Closed by the centre`}</Pill></div>
            <p className="rounded-2xl bg-k-tint p-3.5 break-words"><b>{t`Why:`}</b> {s.why}</p>
            {s.yes ? <><p><b>{t`They can read:`}</b> {s.yes.kinds.map((k) => say(kindWords[k].title)).join(', ')}. {t`Until ${day(s.until)}. Your name and birth date go with it.`}</p>
                <Button icon={X} className="min-h-14 sm:justify-self-start" onClick={() => go('stop')}>{t`Stop it now`}</Button></>
                : s.state === 'on' && (ask ? <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); go('yes'); }}>
                    <Kinds label={t`What may they read?`} offers={s.offers} value={kinds} onChange={setKinds} />
                    <p>{t`Your name and birth date go with it. It ends by itself on ${day(s.until)}. You can stop it at any time, but what they have read stays with them.`}</p>
                    <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setAsk(false)}>{t`Back`}</Button><Button type="submit" icon={Check} className="min-h-14 flex-1 sm:flex-none" disabled={kinds.length === 0}>{t`I say yes`}</Button></div>
                </form> : <><p>{t`You do not have to. Your care stays the same.`}</p><Button quiet className="min-h-14 sm:justify-self-start" onClick={() => setAsk(true)}>{t`Choose what they may read`}</Button></>)}
            {(s.yes || s.reads.length > 0) && <div><p className="font-semibold">{t`What they have read`}</p>{s.reads.length === 0 ? <p>{t`Nothing yet.`}</p> : <ul className="max-h-60 overflow-y-auto" tabIndex={0} aria-label={t`What they have read`}>{s.reads.map((r) => <li key={r.id} className="flex flex-wrap justify-between gap-x-4 border-b border-line py-1.5 last:border-0"><span>{say(whatWords[r.what])}</span><span className="text-mute">{when(r.at)}</span></li>)}</ul>}</div>}
        </section>
    );
}

/** Other computer systems. Nobody reads without a yes, and the patient sees every time. */
export default function Systems({ page: p }: { page: MySystems }) {
    const rows = inOrder(p.rows);
    const open = rows.filter((s) => s.yes);
    return (
        <MyShell at="passport" title={t`Other systems`} under={t`You decide`}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{open.length === 0 ? t`No other system reads about you` : open.length === 1 ? t`1 other system can read about you` : t`${open.length} other systems can read about you`}</h2><p className="mt-1.5 text-lg">{t`A hospital or another clinic can work with its own computer. It reads here only what you allow.`}</p></div></section>
            <Tiles tiles={[
                { area: 'money', icon: ShieldCheck, value: String(open.length), label: t`Can read` },
                { area: 'day', icon: MonitorSmartphone, value: String(rows.filter((s) => !s.yes && s.state === 'on').length), label: t`Would like to` },
                { area: 'centres', icon: Eye, value: String(rows.reduce((n, s) => n + s.reads.length, 0)), label: t`Times read`, note: t`The last ones` },
                { area: 'control', icon: LockKeyhole, value: t`Always`, label: t`Stays here`, note: t`HIV tests and closed notes` },
            ]} />
            {p.young.length > 0 && <p className="mt-4 rounded-3xl bg-[#e8ecff] p-4">{t`Nothing about ${p.young.join(', ')} goes to another system. From 12 to 17 years it stays here.`}</p>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">{rows.map((s) => <One key={`${s.link}${s.id}${s.yes?.at}`} s={s} />)}</div>
            {rows.length === 0 && <Card title={t`Nothing to decide`} className="mt-4"><p>{t`None of your centres has let another system in. If one does, it stands here, and nothing is read before you say yes.`}</p></Card>}
            {!!p.inspectors?.length && <Card area="control" title={t`Inspectors`} note={t`An office checked your centre. The law lets it read parts of a file. You need not do anything.`} className="mt-4"><ul className="grid gap-3 lg:grid-cols-2">{p.inspectors.map((i) => <li key={i.id} className="rounded-2xl border-[1.5px] border-line p-3.5 break-words"><b className="font-head text-lg">{i.office}</b><p>{t`About ${i.who}, from the file at ${i.centre}`}</p><p>{t`They could read:`} {i.parts.map((x) => say(fileParts[x])).join(', ')}. {i.named ? t`With the name.` : t`Without the name.`}</p><p>{t`Why:`} {i.why}</p><p className="text-mute">{i.law}</p><p className="mt-1 font-semibold">{i.looks.length ? i.looks.map((l) => t`Read on ${when(l)}`).join('. ') : t`Nobody has read it yet.`}</p></li>)}</ul></Card>}
            <Button quiet className="mt-4 max-sm:w-full" onClick={() => router.visit('/me/share')}>{t`Back to sharing`}</Button>
        </MyShell>
    );
}
