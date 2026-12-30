import { keeps, tubes, type Keep, type LabPlace, type LabTest, type Tube } from '@bwm/domain/lab';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, BookOpenCheck, Plus, Tags } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { Cap, NothingYet } from '@/kit/lab';
import { List } from '@/kit/List';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken, wrong } from '@/kit/special';
import { Button, Card, Choice, Field, Pill } from '@/kit/ui';

const Tick = ({ on, set, children }: { on: boolean; set: (v: boolean) => void; children: string }) => <label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={on} onChange={(e) => set(e.target.checked)} className="!size-6 !min-h-0 shrink-0" />{children}</label>;

function PlaceForm({ old, onDone }: { old: LabPlace | null; onDone: () => void }) {
    const form = useForm({ id: old?.id ?? null, name: old?.name ?? '', own: old?.own ?? (null as boolean | null), phone: old?.phone ?? '', active: old?.active ?? true });
    const errors = form.errors as Record<string, string | undefined>;
    return (
        <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post('/centre/tests/setup/places', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="Name of the laboratory" htmlFor="lab-name" error={errors.name}><input id="lab-name" maxLength={80} autoComplete="off" value={form.data.name} onChange={(e) => { form.setData('name', e.target.value); form.clearErrors('name'); }} /></Field>
            <div className="grid gap-2.5 sm:grid-cols-2"><Choice on={form.data.own === false} title="Outside" note="Another company. It answers with the code on the bag" onPick={() => { form.setData('own', false); form.clearErrors('own'); }} /><Choice on={form.data.own === true} title="Ours" note="Tests are done here. Your people say what came" onPick={() => { form.setData('own', true); form.clearErrors('own'); }} /></div>
            {wrong(errors.own)}
            <Field label="Phone" unit="if a tube is missing" htmlFor="lab-phone" error={errors.phone}><input id="lab-phone" type="tel" maxLength={30} value={form.data.phone} onChange={(e) => { form.setData('phone', e.target.value); form.clearErrors('phone'); }} /></Field>
            {old && <Tick on={form.data.active} set={(v) => form.setData('active', v)}>We work with it now</Tick>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save the laboratory</Button></div>
        </form>
    );
}

function TestForm({ old, labs, onDone }: { old: LabTest | null; labs: LabPlace[]; onDone: () => void }) {
    const form = useForm({ id: old?.id ?? null, lab: old?.labId ?? (labs.length === 1 ? labs[0]!.id : ''), name: old?.name ?? '', tube: (old?.tube ?? '') as Tube | '', keep: (old?.keep ?? '') as Keep | '', hours: old?.hours ? String(old.hours) : '', prepare: old?.prepare ?? '', alone: old?.alone ?? false, careful: old?.careful ?? false, active: old?.active ?? true, copied: false as boolean });
    const errors = form.errors as Record<string, string | undefined>;
    return (
        <form noValidate className="grid gap-4 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post('/centre/tests/setup/tests', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <p className="flex items-start gap-3"><BookOpenCheck aria-hidden className="mt-0.5 shrink-0 text-k" />Open the handbook of the laboratory beside you. We do not know what a test needs.</p>
            <Chips label="Laboratory" options={labs.map((l) => [l.id, l.name])} value={form.data.lab} onPick={(k) => { form.setData('lab', k); form.clearErrors('lab'); }} error={errors.lab} />
            <Field label="Test, as it stands in the handbook" htmlFor="test-name" error={errors.name}><input id="test-name" maxLength={80} autoComplete="off" value={form.data.name} onChange={(e) => { form.setData('name', e.target.value); form.clearErrors('name'); }} /></Field>
            <Chips label="Tube" options={Object.entries(tubes) as [Tube, string][]} value={form.data.tube} onPick={(k) => { form.setData('tube', k); form.clearErrors('tube'); }} error={errors.tube} />
            <Chips label="Kept how?" options={Object.entries(keeps) as [Keep, string][]} value={form.data.keep} onPick={(k) => { form.setData('keep', k); form.clearErrors('keep'); }} error={errors.keep} />
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="At the laboratory within" unit="hours. Empty: no limit" htmlFor="test-hours" error={errors.hours}><input id="test-hours" inputMode="numeric" maxLength={3} value={form.data.hours} onChange={(e) => { form.setData('hours', e.target.value.replace(/\D/g, '')); form.clearErrors('hours'); }} /></Field>
                <Field label="What the patient does before" unit="if something" htmlFor="test-prepare" error={errors.prepare}><input id="test-prepare" maxLength={200} placeholder="Eat nothing for 8 hours" value={form.data.prepare} onChange={(e) => { form.setData('prepare', e.target.value); form.clearErrors('prepare'); }} /></Field>
            </div>
            <Tick on={form.data.alone} set={(v) => form.setData('alone', v)}>Needs a tube of its own</Tick>
            <Tick on={form.data.careful} set={(v) => form.setData('careful', v)}>Has rules of its own, such as an HIV test: talk before, tell in person</Tick>
            {old && <Tick on={form.data.active} set={(v) => form.setData('active', v)}>Can be ordered</Tick>}
            <div><Tick on={form.data.copied} set={(v) => { form.setData('copied', v); form.clearErrors('copied'); }}>I have compared this with the handbook</Tick>{wrong(errors.copied)}</div>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save the test</Button></div>
        </form>
    );
}

export default function TestsSetup({ labs, tests, results, outside, local, ...frame }: CentreFrame & { labs: LabPlace[]; tests: LabTest[]; results: boolean; /** Results of other laboratories are typed here too. */ outside: boolean; /** Common names of tests. */ local: boolean }) {
    const [place, setPlace] = useState<LabPlace | 'new' | null>(null);
    const [test, setTest] = useState<LabTest | 'new' | null>(null);
    const working = labs.filter((l) => l.active);
    const labOf = (id: string) => labs.find((l) => l.id === id)?.name ?? '';
    return (
        <CentreShell at="tests" title="Laboratories and tests" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/tests')}>Tests</Button>{local && <Button quiet icon={Tags} onClick={() => router.visit('/centre/tests/local')}>Names and other laboratories</Button>}</div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{labs.length ? `${tests.filter((t) => t.active).length} tests can be ordered` : 'First, which laboratory?'}</h2><p className="mt-1 text-lg">Copied by you from the handbook of the laboratory. Look at it again when a new handbook comes.</p></section>
            <Card area="setup" title="Laboratories" className="mt-4" action={place === null ? <Button icon={Plus} className={small} onClick={() => setPlace('new')}>Add a laboratory</Button> : undefined}>
                {place !== null && <div className="mb-3"><PlaceForm key={place === 'new' ? 'new' : place.id} old={place === 'new' ? null : place} onDone={() => setPlace(null)} /></div>}
                {labs.length ? <ul className="grid gap-2.5 md:grid-cols-2">{labs.map((l) => <li key={l.id} className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><div className="min-w-0"><b className="font-head text-lg break-words">{l.name}</b><p className="text-mute">{l.own ? 'Ours' : 'Outside'}{l.phone && `, ${l.phone}`}{!l.active && '. Not used now'}</p></div><Button quiet className={small} aria-label={`Change ${l.name}`} onClick={() => setPlace(l)}>Change</Button></li>)}</ul> : place === null && <NothingYet>No laboratory yet.</NothingYet>}
            </Card>
            {working.length > 0 && <Card area="money" title="Tests" className="mt-4" action={test === null ? <Button icon={Plus} className={small} onClick={() => setTest('new')}>Add a test</Button> : undefined}>
                {test !== null && <div className="mb-3"><TestForm key={test === 'new' ? 'new' : test.id} old={test === 'new' ? null : test} labs={working} onDone={() => setTest(null)} /></div>}
                <List rows={tests} id={(t) => t.id} caption="Tests" empty="No test yet." columns={[
                    { title: 'Test', cell: (t) => <span className="flex min-w-0 items-center gap-3"><Cap tube={t.tube} /><span className="min-w-0"><b className="font-head text-lg break-words">{t.name}</b><span className="block text-mute break-words">{labOf(t.labId)}{t.careful && '. Rules of its own'}</span></span></span> },
                    { title: 'Tube', cell: (t) => <span>{tubes[t.tube]}{t.alone && ', alone'}<span className="block text-mute">{keeps[t.keep]}</span></span> },
                    { title: 'Within', cell: (t) => (t.hours ? `${t.hours} hours` : 'No limit') },
                    { title: 'Compared', cell: (t) => (t.active ? <span className="break-words">{t.copied}</span> : <Pill area="control">Not ordered now</Pill>) },
                    { title: '', right: true, cell: (t) => <span className="flex flex-wrap justify-end gap-2">{results && (outside || labs.find((l) => l.id === t.labId)?.own) && <Button quiet={t.result} className={small} aria-label={`Result of ${t.name}`} onClick={() => router.visit(`/centre/bench/tests/${t.id}`)}>{t.result ? 'Result' : 'Describe the result'}</Button>}<Button quiet className={small} aria-label={`Change ${t.name}`} onClick={() => { setTest(t); window.scrollTo(0, 0); }}>Change</Button></span> },
                ]} />
            </Card>}
            {results && labs.some((l) => l.own) && <div className="mt-4"><Button quiet onClick={() => router.visit('/centre/bench/machines')}>Machines of our laboratory</Button></div>}
        </CentreShell>
    );
}
