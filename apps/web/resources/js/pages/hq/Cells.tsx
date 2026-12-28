import type { CellLine } from '@bwm/domain/watch';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Boxes, Building2, Copy, Gauge, Plus, Rocket, Siren } from 'lucide-react';
import { useState } from 'react';
import { CellPill } from '@/kit/cells';
import { BarList } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { small, taken, WordsForm } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

function Add({ onDone }: { onDone: () => void }) {
    const form = useForm({ name: '', title: '', address: '', secret: '' });
    const line = (k: 'name' | 'title' | 'address' | 'secret', label: string, hint?: string) => <Field label={label} unit={hint} htmlFor={`cell-${k}`} error={form.errors[k]}><input id={`cell-${k}`} autoComplete="off" autoCapitalize="none" value={form.data[k]} onChange={(e) => { form.setData(k, e.target.value); form.clearErrors(k); }} /></Field>;
    return (
        <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post('/hq/cells', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            {line('title', 'Name for people', 'for example Cape Town 2')}{line('name', 'Short name', 'for example za-2')}{line('address', 'Address', 'begins with https://')}{line('secret', 'Secret from the other side', 'leave empty on the first side')}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Add it</Button></div>
        </form>
    );
}

function One({ c }: { c: CellLine }) {
    const [out, setOut] = useState(false);
    const share = c.used === null || !c.room ? null : Math.min(100, Math.floor((100 * c.used) / c.room));
    return (
        <li data-area={share !== null && share >= 80 ? 'day' : 'centres'} className="rounded-2xl border-[1.5px] border-line p-4">
            <div className="mb-1 flex flex-wrap gap-1.5"><CellPill c={c} />{c.own && <Pill area="control">You are here</Pill>}{c.test && <Pill area="setup">Test cell</Pill>}</div>
            <h3 className="text-xl break-words">{c.title}</h3>
            <p className="break-words text-mute">{[c.title === c.name ? null : c.name, c.address, c.seen && `heard ${c.seen}`].filter(Boolean).join(', ')}</p>
            {c.used !== null && <><p className="mt-2"><b className="num text-lg">{c.used}</b> of {c.room} centres{share! >= 100 ? '. It is full' : share! >= 80 ? '. Prepare the next one' : ''}</p><svg viewBox="0 0 100 6" preserveAspectRatio="none" className="mt-1 h-3 w-full" aria-hidden><rect width="100" height="6" className="fill-k-tint" /><rect width={share!} height="6" className="fill-k" /></svg></>}
            {c.version && <p className="mt-2">Program {c.version}{c.alarms > 0 && `, ${c.alarms} ${c.alarms === 1 ? 'alarm' : 'alarms'}`}</p>}
            {!c.samePhones && <p className="mt-2 rounded-xl bg-[#fff1cf] p-3"><b>People cannot be found there.</b> PHONE_INDEX_KEY has to be the same in both cells.</p>}
            {c.state === 'waiting' && <p className="mt-2">Add this cell there too, with the same secret. Then they hear each other within a minute.</p>}
            {!c.own && (out ? <WordsForm path={`/hq/cells/${c.name}/remove`} label="Why?" button="Take it off the list" onDone={() => setOut(false)} /> : <Button quiet className={`${small} mt-3`} aria-label={`Take off the list: ${c.title}`} onClick={() => setOut(true)}>Take off the list</Button>)}
        </li>
    );
}

export default function Cells({ cells, secret, ...frame }: HqFrame & { cells: CellLine[]; secret: { cell: string; word: string } | null }) {
    const [adding, setAdding] = useState(false);
    const [copied, setCopied] = useState(false);
    const live = cells.filter((c) => c.used !== null);
    const [used, room] = [live.reduce((n, c) => n + c.used!, 0), live.filter((c) => !c.test).reduce((n, c) => n + c.room!, 0)];
    const versions = Object.entries(live.reduce<Record<string, number>>((n, c) => ({ ...n, [c.version!]: (n[c.version!] ?? 0) + 1 }), {})).map(([name, value]) => ({ name: `Program ${name}`, value }));
    const bad = cells.filter((c) => ['trouble', 'silent'].includes(c.state));
    return (
        <HqShell at="updates" title="Cells" frame={frame}>
            <Button quiet icon={ArrowLeft} className="mb-3 !min-h-11" onClick={() => router.visit('/hq/updates')}>Updates</Button>{frame.maySeeInvoices && <Button quiet icon={Gauge} className="mb-3 ml-2.5 !min-h-11" onClick={() => router.visit('/hq/room')}>How full is this cell?</Button>}
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{bad.length ? `${bad[0]!.title} ${bad[0]!.state === 'silent' ? 'is silent' : 'has an alarm'}` : cells.length === 1 ? 'One cell, and it works' : `${cells.length} cells`}</h2><p className="mt-1 text-lg">Each cell has its own centres, database and address. When one breaks, the others go on.</p></div>
                {!adding && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => setAdding(true)}>Add a cell</Button>}
            </section>
            <Tiles tiles={[
                { area: 'centres', icon: Boxes, value: String(cells.length), label: 'Cells' }, { area: 'support', icon: Building2, value: String(used), label: 'Centres', note: `Room for ${room}` },
                { area: 'money', icon: Rocket, value: String(versions.length), label: versions.length === 1 ? 'Program version' : 'Program versions', note: versions.length > 1 ? 'An update is on its way' : 'All the same' }, { area: 'store', icon: Siren, value: String(bad.length), label: 'Need somebody' },
            ]} />
            {secret && <div className="mt-4 rounded-3xl bg-[#fff1cf] p-5"><h2 className="text-xl">The secret for {secret.cell}</h2><p>You see it only now. Add this cell there under Cells, and paste it. Never send it by email or WhatsApp.</p><code data-testid="cell-secret" className="mt-2 block rounded-xl bg-white p-3 break-all">{secret.word}</code><Button quiet icon={Copy} className="mt-3" onClick={() => void navigator.clipboard?.writeText(secret.word).then(() => setCopied(true))}>{copied ? 'Copied' : 'Copy'}</Button></div>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[2fr_1fr]">
                <Card title="All cells">{adding && <div className="mb-4"><Add onDone={() => setAdding(false)} /></div>}<ul className="grid gap-3 lg:grid-cols-2">{cells.map((c) => <One key={c.name} c={c} />)}</ul></Card>
                <div className="grid gap-4">
                    <Card title="Who has which program" note="Cells per version">{versions.length ? <BarList rows={versions} /> : <p>Nothing yet.</p>}</Card>
                    <Card title="How a new program goes round"><ol className="grid list-decimal gap-2 pl-5"><li>The test cell, with made-up centres.</li><li>One live cell. A day of rest.</li><li>A tenth of the others, half, then all.</li><li>A cell that does not work gets its old program back, and nobody else gets the new one.</li></ol></Card>
                </div>
            </div>
        </HqShell>
    );
}
