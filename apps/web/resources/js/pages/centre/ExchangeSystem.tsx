import { kindWords, steps, systemSays, wayWords, whatWords, whyOf, type SystemPage } from '@bwm/domain/exchange';
import { router } from '@inertiajs/react';
import { ArrowLeft, Check, Copy, KeyRound, OctagonX } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { when } from '@/kit/lab';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small, WordsForm } from '@/kit/special';
import { Button, Card, Pill } from '@/kit/ui';

function CopyIt({ words, label }: { words: string; label: string }) {
    const [done, setDone] = useState(false);
    return <Button quiet icon={done ? Check : Copy} className={small} aria-label={label} onClick={() => void navigator.clipboard.writeText(words).then(() => setDone(true))}>{done ? 'Copied' : 'Copy'}</Button>;
}

/** One system: the key once, who said yes, and every time it asked. */
export default function ExchangeSystem({ system: s, newKey, ...frame }: CentreFrame & { system: SystemPage; newKey: string | null }) {
    const [more, setMore] = useState<'' | 'key' | 'stop'>('');
    const says = systemSays(s);
    const open = s.people.filter((p) => !p.ended);
    return (
        <CentreShell at="settings" title="Other system" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/exchange')}>All systems</Button></div>
            <section className="hero flex flex-wrap items-center justify-between gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-0"><h2 className="text-3xl break-words">{s.name}</h2><p className="mt-1 text-lg break-words">{s.company}. {s.why}</p></div><Pill area={says.area}>{says.words}</Pill></section>
            {newKey && <section aria-label="The key" className="mt-4 rounded-3xl bg-[#fff1cf] p-5"><h2 className="text-2xl">Give them this key now</h2><p className="mt-1">You see it only once. Do not send it by email or WhatsApp: read it out, or put it into their password safe.</p><p data-testid="exchange-key" className="my-3 rounded-2xl bg-white p-3.5 font-mono break-all">{newKey}</p><CopyIt words={newKey} label="Copy the key" /></section>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.3fr_1fr]">
                <div className="grid min-w-0 gap-4">
                    <Card title="What it asked" note="The last 40. Nobody can change these lines">{s.log.length ? <ul aria-label="What it asked" tabIndex={0} className="max-h-[30rem] overflow-y-auto">{s.log.map((l) => <li key={l.id} className="flex flex-wrap items-center justify-between gap-2 border-b border-line py-2 last:border-0"><span className="min-w-0 break-words"><b>{l.result === 'read' ? whatWords[l.what] : whyOf(l.why).title}</b><span className="block text-mute">{when(l.at)}{l.who && `, ${l.who}`}{l.result === 'read' && `, ${l.many} ${l.many === 1 ? 'line' : 'lines'}`}</span></span><Pill area={l.result === 'read' ? 'money' : 'store'}>{l.result === 'read' ? 'Read' : 'Refused'}</Pill></li>)}</ul> : <p>It has not asked yet.</p>}</Card>
                    <Card title={`${open.length} ${open.length === 1 ? 'patient' : 'patients'} said yes`} note="The patient says it in the own account, or here at the desk">{s.people.length ? <ul aria-label="Patients" tabIndex={0} className="max-h-96 overflow-y-auto">{s.people.map((p) => <li key={p.id} className="flex flex-wrap items-center justify-between gap-2 border-b border-line py-2 last:border-0"><span className="min-w-0 break-words"><b>{p.name}</b><span className="block text-mute">{p.ended ? `Stopped ${when(p.ended.at)}` : `${p.kinds.map((k) => kindWords[k].title).join(', ')}. ${wayWords[p.way]}, ${when(p.at)}`}</span></span>{!p.ended && frame.can.register && <Button quiet className={small} aria-label={`Open ${p.name}`} onClick={() => router.visit(`/centre/exchange/patients/${p.patientId}`)}>Open</Button>}</li>)}</ul> : <p>Nobody yet. Patients find it in their account under Share. At the desk, open the file and choose "Other systems".</p>}</Card>
                </div>
                <div className="grid min-w-0 gap-4">
                    <Card title="The agreement"><dl className="grid gap-2">{([['May read', s.kinds.map((k) => kindWords[k].title).join(', ')], ['Signed on', day(s.agreedOn)], ['Last day', day(s.until)], ['Call', s.contact], ['Let in by', s.madeBy], ...(s.stopped ? [['Stopped', `${when(s.stopped.at)}. ${s.stopped.why}`]] : [])] as [string, string][]).map(([k, v]) => <div key={k}><dt className="text-mute">{k}</dt><dd className="font-semibold break-words">{v}</dd></div>)}</dl></Card>
                    <Card title="For their programmer" note="Standard FHIR R4, reading only"><dl className="grid gap-2"><div><dt className="text-mute">Address</dt><dd className="font-mono break-all">{s.address}</dd></div><div><dt className="text-mute">Name of the key, made {when(s.keyAt)}</dt><dd className="font-mono break-all">{s.keyName}</dd></div></dl>
                        <div className="mt-3 flex flex-wrap gap-2"><CopyIt words={`${s.address}\n${s.keyName}\n\n${steps(s.address, s.keyName).join('\n')}`} label="Copy the address and the steps" /></div></Card>
                    {s.state === 'on' && <Card title="More">
                        {more === '' && <div className="flex flex-wrap gap-2.5"><Button icon={OctagonX} area="store" onClick={() => setMore('stop')}>Stop it</Button><Button quiet icon={KeyRound} onClick={() => setMore('key')}>New key</Button></div>}
                        {more === 'stop' && <WordsForm path={`/centre/exchange/${s.id}/stop`} name="words" label="Why? It stops at once" button="Stop it now" onDone={() => setMore('')} />}
                        {more === 'key' && <div className="grid gap-3"><p>The old key stops at once. Do it when somebody may have seen it, and once a year.</p><div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setMore('')}>Back</Button><Button onClick={() => router.post(`/centre/exchange/${s.id}/key`, {}, { onSuccess: () => setMore('') })}>Make a new key</Button></div></div>}
                    </Card>}
                </div>
            </div>
        </CentreShell>
    );
}
