import { testRowSays, type CountryTestRow, type CountryTestsPage } from '@bwm/domain/local-lab';
import { router } from '@inertiajs/react';
import { ArrowLeft, Clock, Plus, Search, Tags, TestTubes, UserRoundCheck } from 'lucide-react';
import { useState } from 'react';
import { Few } from '@/kit/few';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { day } from '@/kit/money';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

function Row({ t, p }: { t: CountryTestRow; p: CountryTestsPage }) {
    const [read, setRead] = useState(false);
    const [busy, setBusy] = useState(false);
    const path = `/hq/countries/${p.code}/tests/${t.id}`;
    return (
        <li data-testid="test" className="rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-center gap-2"><b className="min-w-0 flex-1 basis-40 font-head text-lg break-words">{t.title}</b><Pill area={testRowSays[t.state][1]}>{testRowSays[t.state][0]}</Pill></div>
            {t.names.length > 0 && <p className="break-words">Also called: {t.names.join(', ')}</p>}<p className="text-mute break-words">{t.source}. Written by {t.by}</p>{t.checked && <p className="break-words">Read by {t.checked.expert}, {t.checked.is}, {day(t.checked.on)}. Typed by {t.checked.by}</p>}
            {read ? <Few path={`${path}/check`} button="Centres may use it" onDone={() => setRead(false)} words="Somebody who works in a laboratory there says that all these names mean the same test." boxes={[{ key: 'expert', label: 'Who has read it?' }, { key: 'is', label: 'What does this person do there?' }, { key: 'on', label: 'On which day?', date: { max: p.today }, first: p.today }]} />
                : t.state !== 'off' && <div className="mt-2 flex flex-wrap gap-2">{t.state === 'waits' && (t.mine ? <p className="w-full text-mute">You have written it. Another person of HQ types who has read it.</p> : <Button icon={UserRoundCheck} className={small} aria-label={`Somebody has read it: ${t.title}`} onClick={() => setRead(true)}>Somebody has read it</Button>)}<Button quiet className={small} disabled={busy} aria-label={`Do not use it any more: ${t.title}`} onClick={() => router.post(`${path}/off`, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>Do not use it any more</Button></div>}</li>
    );
}

export default function CountryTests({ page: p, ...frame }: HqFrame & { page: CountryTestsPage }) {
    const [adds, setAdds] = useState(false);
    const [find, setFind] = useState('');
    const fits = (t: CountryTestRow) => [t.title, ...t.names].some((n) => n.toLowerCase().includes(find.trim().toLowerCase()));
    const [waits, used, off] = (['waits', 'used', 'off'] as const).map((s) => p.tests.filter((t) => t.state === s));
    const now = [...waits!, ...used!].filter(fits);
    return (
        <HqShell at="countries" title={`Tests in ${p.title}`} frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/hq/countries/${p.code}`)}>{p.title}</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{waits!.length ? (waits!.length === 1 ? 'One test waits for a reader' : `${waits!.length} tests wait for a reader`) : 'Nothing waits for a reader'}</h2><p className="mt-1 max-w-[62ch] text-lg">How do people there call a blood test? Only names stand here. Units and ranges come from each laboratory itself.</p></section>
            <Tiles tiles={[{ area: 'money', icon: TestTubes, value: String(used!.length), label: 'Tests in use' }, { area: 'centres', icon: Tags, value: String(used!.reduce((n, t) => n + 1 + t.names.length, 0)), label: 'Names in use' }, { area: 'day', icon: Clock, value: String(waits!.length), label: 'Wait for a reader' }, { area: 'setup', icon: Search, value: String(off!.length), label: 'Not used any more' }]} />
            <Card area="money" title="Tests and their names" note="One name may mean only one test" className="mt-4" action={adds ? undefined : <Button icon={Plus} className={small} onClick={() => setAdds(true)}>Add a test</Button>}>
                {adds && <div className="mb-4"><Few path={`/hq/countries/${p.code}/tests`} button="Write it down" onDone={() => setAdds(false)} boxes={[{ key: 'title', label: 'Name that most people use', most: 80 }, { key: 'names', label: 'Other names and short names', unit: 'a comma between them', most: 600 }, { key: 'source', label: 'Where does it stand?', unit: 'for example a handbook', most: 300 }]} /></div>}
                {p.tests.length > 8 && <div className="mb-3"><Field label="Find a test" htmlFor="ct-find"><input id="ct-find" value={find} onChange={(e) => setFind(e.target.value)} /></Field></div>}
                {now.length ? <ul className="grid items-start gap-3 lg:grid-cols-2">{now.map((t) => <Row key={t.id} t={t} p={p} />)}</ul> : <p className="flex items-start gap-3 rounded-2xl bg-k-tint p-4"><Search aria-hidden className="shrink-0" />{find ? 'No test has this name.' : 'No names yet. Centres use the names from the handbook of their laboratory until then.'}</p>}
            </Card>
            {off!.length > 0 && <Card title="Not used any more" className="mt-4"><ul className="grid items-start gap-3 lg:grid-cols-2">{off!.map((t) => <Row key={t.id} t={t} p={p} />)}</ul></Card>}
        </HqShell>
    );
}
