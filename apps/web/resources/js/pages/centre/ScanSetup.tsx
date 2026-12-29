import { newKey } from '@bwm/domain/bill';
import { deviceKinds, deviceLook, stopWords, testHint, testKinds, type DeviceKind, type LabelSize, type ScanDevice, type ScanSetup as Page, type TestKind } from '@bwm/domain/ward-scan';
import { router, useForm } from '@inertiajs/react';
import { Camera, CircleHelp, OctagonX, Plus, Printer, ScanLine, Signature } from 'lucide-react';
import { useState } from 'react';
import { BedTabs } from '@/kit/beds';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Way } from '@/kit/scan';
import { when } from '@/kit/shelf';
import { Chips, small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Choice, Field, Pill } from '@/kit/ui';

const icons = { scanner: ScanLine, phone: Camera, printer: Printer };

function Device({ d, enough, setup }: { d: ScanDevice; enough: number; setup: boolean }) {
    const look = deviceLook(d, enough);
    const Icon = icons[d.kind];
    const hint = d.kind === 'printer' || d.row >= enough ? null : testHint(d.by);
    return (
        <li className="grid content-start gap-3 rounded-2xl border-2 border-line p-3.5">
            <div className="flex flex-wrap items-start justify-between gap-2"><h3 className="flex min-w-0 items-start gap-2 text-xl"><Icon size={24} aria-hidden className="mt-0.5 shrink-0" /><span className="min-w-0 break-words">{d.name}<span className="block font-body text-base font-normal text-mute">{deviceKinds[d.kind].title}{d.last && `, last test ${when(d.last)}`}</span></span></h3><Pill area={look.area}>{look.words}</Pill></div>
            {d.kind !== 'printer' && <Way now={d.row} all={enough} />}
            {d.right + d.unread > 0 && <ul className="grid grid-cols-2 gap-1.5">{(Object.keys(testKinds) as TestKind[]).map((k) => <li key={k} className="rounded-xl bg-k-tint px-3 py-2"><span className="block">{testKinds[k]}</span><b className="num">{d.by[k].right} right</b>{d.by[k].unread > 0 && <b className="text-bad">, {d.by[k].unread} wrong</b>}</li>)}</ul>}
            {hint && <p>{hint}</p>}
            <div className="flex flex-wrap gap-2.5">{d.kind !== 'printer' && <Button quiet={d.row >= enough} className={small} aria-label={`Test ${d.name}`} onClick={() => router.visit(`/centre/beds/scan/devices/${d.id}/test`)}>Test it</Button>}{setup && <Button quiet className={small} aria-label={`Take ${d.name} off the list`} onClick={() => router.post(`/centre/beds/scan/devices/${d.id}/off`, {}, { preserveScroll: true })}>Off the list</Button>}</div>
        </li>
    );
}

function NewDevice({ onDone }: { onDone: () => void }) {
    const form = useForm<{ key: string; name: string; kind: DeviceKind | '' }>({ key: newKey(), name: '', kind: '' });
    return (
        <form noValidate className="mb-4 grid gap-4 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post('/centre/beds/scan/devices', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <fieldset><legend className="mb-1.5 font-semibold">What is it?</legend><div className="grid gap-2.5 sm:grid-cols-3">{(Object.keys(deviceKinds) as DeviceKind[]).map((k) => <Choice key={k} on={form.data.kind === k} onPick={() => { form.setData('kind', k); form.clearErrors('kind'); }} title={deviceKinds[k].title} note={deviceKinds[k].note} icon={icons[k]} />)}</div>{form.errors.kind && <p role="alert" className="mt-1.5 font-semibold text-bad">{form.errors.kind}</p>}</fieldset>
            <Field label="Name" unit="as the ward says it, for example: scanner of Ward A" htmlFor="device-name" error={form.errors.name}><input id="device-name" autoComplete="off" maxLength={80} value={form.data.name} onChange={(e) => { form.setData('name', e.target.value); form.clearErrors('name'); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Put it on the list</Button></div>
        </form>
    );
}

function Size({ s }: { s: LabelSize }) {
    const form = useForm({ kind: s.kind, width: String(s.width), height: String(s.height), margin: String(s.margin), code: s.code });
    const field = (k: 'width' | 'height' | 'margin', label: string) => <Field label={label} unit="mm" htmlFor={`size-${k}`} error={form.errors[k]}><input id={`size-${k}`} inputMode="numeric" maxLength={3} autoComplete="off" value={form.data[k]} onChange={(e) => { form.setData(k, e.target.value.replace(/\D/g, '')); form.clearErrors(k); }} /></Field>;
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/centre/beds/scan/labels/size', { preserveScroll: true }); }}>
            <Chips label="Which printer?" options={[['sheet', 'Normal printer, to cut out'], ['roll', 'Label printer, one on each page']]} value={form.data.kind} onPick={(v) => form.setData('kind', v)} error={form.errors.kind} />
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">{field('width', 'Width')}{field('height', 'Height')}{field('margin', 'Empty edge')}</div>
            <Chips label="Which code?" options={[['bars', 'Bars'], ['square', 'Square']]} value={form.data.code} onPick={(v) => form.setData('code', v)} error={form.errors.code} />
            <Button type="submit" quiet={!form.isDirty} className="sm:justify-self-start" disabled={form.processing}>Save the size</Button>
        </form>
    );
}

function Pairs({ p }: { p: Page }) {
    const [writes, setWrites] = useState(false);
    const form = useForm({ key: newKey(), item: '', name: '', strength: '', source: '' });
    const field = (k: 'name' | 'strength' | 'source', label: string, unit: string, most: number) => <Field label={label} unit={unit} htmlFor={`pair-${k}`} error={form.errors[k]}><input id={`pair-${k}`} autoComplete="off" maxLength={most} value={form.data[k]} onChange={(e) => { form.setData(k, e.target.value); form.clearErrors(k); }} /></Field>;
    return (
        <Card area="setup" title="Another name on the box" note="A pharmacist writes it, a second person signs it. No list of medicines comes from us" action={p.can.pairs && !writes ? <Button quiet icon={Plus} className={`${small} whitespace-nowrap`} onClick={() => setWrites(true)}>New pair</Button> : undefined}>
            {writes && <form noValidate className="mb-4 grid gap-4 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post('/centre/beds/scan/names', { preserveScroll: true, onSuccess: (x) => { if (taken(x)) { setWrites(false); form.reset(); form.setData('key', newKey()); } } }); }}>
                <Field label="Which box?" htmlFor="pair-item" error={form.errors.item}><select id="pair-item" value={form.data.item} onChange={(e) => { form.setData('item', e.target.value); form.clearErrors('item'); }}><option value="">Choose</option>{p.items.map((i) => <option key={i.id} value={i.id}>{i.name}</option>)}</select></Field>
                <div className="grid gap-4 sm:grid-cols-2">{field('name', 'Doctors write', 'the name', 120)}{field('strength', 'Strength', 'as doctors write it', 60)}</div>{field('source', 'Where do you know it from?', 'for example: the leaflet, edition', 300)}
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setWrites(false)}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
            </form>}
            {p.pairs.length === 0 ? <p>None yet. A box fits only when name and strength are the same as in the signed line.</p> : <ul className="grid gap-3">{p.pairs.map((n) => <li key={n.id} className="grid gap-2 rounded-2xl border-2 border-line p-3.5"><p className="text-lg break-words"><b>{n.item}</b> is what doctors write as <b>{n.name} {n.strength}</b></p><p className="text-mute break-words">From: {n.source}. {n.by}, {when(n.at)}</p>
                <p>{n.signed ? <><Pill area="money">Signed</Pill> {n.signed.by}, {when(n.signed.at)}</> : <><Pill area="day">Does not count yet</Pill> A second person has to sign it.</>}</p>
                <div className="flex flex-wrap gap-2.5 empty:hidden">{!n.signed && p.can.sign && !n.mine && <Button icon={Signature} className={small} aria-label={`Sign ${n.item}`} onClick={() => router.post(`/centre/beds/scan/names/${n.id}/sign`, {}, { preserveScroll: true })}>I agree, sign it</Button>}{p.can.pairs && <Button quiet className={small} aria-label={`Take away ${n.item}`} onClick={() => router.post(`/centre/beds/scan/names/${n.id}/off`, {}, { preserveScroll: true })}>Take it away</Button>}</div></li>)}</ul>}
        </Card>
    );
}

/** Can we trust the scanners? And what was stopped? */
export default function ScanSetup({ page: p, ...frame }: CentreFrame & { page: Page }) {
    const [adds, setAdds] = useState(false);
    const [all, setAll] = useState(false);
    const readers = p.devices.filter((d) => d.kind !== 'printer');
    const ready = readers.filter((d) => d.row >= p.enough).length;
    const series = [{ name: 'Went on', values: p.chart.fine }, { name: 'Stopped', values: p.chart.stopped }];
    return (
        <CentreShell at="beds" title="Scanners and labels" frame={frame}>
            <BedTabs at="scansetup" can={{ ask: false, setup: false }} />
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{readers.length === 0 ? 'Which scanners do you use?' : ready === readers.length ? 'Every scanner has passed the test' : `${readers.length - ready} of ${readers.length} ${readers.length === 1 ? 'scanner needs' : 'scanners need'} more test scans`}</h2><p className="mt-1 text-lg">A scanner has passed with {p.enough} right ones in a row. The test codes belong to nobody.</p></div>
                <Button icon={Printer} className="max-sm:w-full" onClick={() => router.visit('/centre/beds/scan/sheet')}>Print the test sheet</Button></section>
            <Tiles tiles={[{ area: 'centres', icon: ScanLine, value: String(p.numbers.scans), label: 'Scans, 14 days' }, { area: 'money', icon: Signature, value: String(p.numbers.fits), label: 'Fit a signed line' }, { area: 'store', icon: OctagonX, value: String(p.numbers.stopped), label: 'Stopped' }, { area: 'day', icon: CircleHelp, value: String(p.numbers.unread), label: 'Not read or not known' }]} />
            <Card area="support" title="Scanners, phones and printers" className="mt-4" action={p.can.setup && !adds ? <Button quiet icon={Plus} className={`${small} whitespace-nowrap`} onClick={() => setAdds(true)}>New device</Button> : undefined}>
                {adds && <NewDevice onDone={() => setAdds(false)} />}
                {p.devices.length === 0 ? <p>No device yet. Write each one down, then test it with the sheet.</p> : <ul className="grid gap-3 lg:grid-cols-2 xl:grid-cols-3">{p.devices.map((d) => <Device key={d.id} d={d} enough={p.enough} setup={p.can.setup} />)}</ul>}
            </Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <div className="grid gap-4">
                    <ChartCard title="Scans each day" note="The last 14 days" first="Day" labels={p.chart.labels} series={series}><ColumnChart label="Scans each day" labels={p.chart.labels} series={series} /></ChartCard>
                    <Pairs p={p} />
                </div>
                <div className="grid gap-4">
                    <Card area="store" title="What was stopped" note="The newest first, 14 days"><List rows={all ? p.stops : p.stops.slice(0, 6)} id={(s) => s.id} caption="What was stopped" empty="Nothing was stopped." columns={[
                    { title: 'Why', cell: (s) => <span className="break-words"><b>{stopWords(s.result)}</b>{s.thing && <span className="block text-base">{s.thing}</span>}</span> }, { title: 'Patient', cell: (s) => <span className="break-words">{s.patient ?? 'Not shown'}</span> }, { title: 'Who', cell: (s) => <span className="break-words">{s.by}</span> }, { title: 'When', right: true, cell: (s) => when(s.at) },
                ]} />{!all && p.stops.length > 6 && <Button quiet className={`${small} mt-3 max-sm:w-full`} onClick={() => setAll(true)}>Show all {p.stops.length}</Button>}</Card>
                    {p.can.setup && <Card area="setup" title="Size of your own labels" note="For things without a code, and for cupboards"><Size s={p.size} /></Card>}
                    <Card area="centres" title="Bands" note={p.band ? `The test band was scanned ${day(p.band.slice(0, 10))}` : 'Nobody has scanned the test band yet'}>{p.can.setup ? <Button quiet className="max-sm:w-full" onClick={() => router.visit('/centre/beds/bands/setup')}>Size of the bands</Button> : <p>Whoever runs the beds looks after the size.</p>}</Card>
                </div>
            </div>
            <p className="mt-4 text-mute">Your computer prints the pages. We do not speak to a printer or a scanner directly, and we have tested none of the devices that you can buy.</p>
        </CentreShell>
    );
}
