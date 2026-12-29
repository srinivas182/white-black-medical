import type { BandPaper } from '@bwm/domain/admissions';
import type { BandSize } from '@bwm/domain/ward-access';
import { router, useForm } from '@inertiajs/react';
import { Barcode, FileText, Printer, QrCode, ScanLine, ScrollText } from 'lucide-react';
import { useState } from 'react';
import { BedTabs } from '@/kit/beds';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Button, Card, Choice, Field, Pill } from '@/kit/ui';

type Page = BandSize & { printer: string | null; saved: boolean; tested: string | null; example: BandPaper };

function Scanned() {
    const form = useForm({ code: '' });
    return <form noValidate className="mt-4 grid gap-2.5 sm:grid-cols-[1fr_auto] sm:items-end" onSubmit={(e) => { e.preventDefault(); form.post('/centre/beds/bands/test', { preserveScroll: true, onFinish: () => form.reset() }); }}><Field label="Now scan the test band" unit="bent around something round, like a wrist" htmlFor="test-code" error={form.errors.code}><input id="test-code" inputMode="numeric" autoComplete="off" maxLength={40} value={form.data.code} onChange={(e) => { form.setData('code', e.target.value); form.clearErrors(); }} /></Field><Button type="submit" icon={ScanLine} disabled={form.processing}>Check it</Button></form>;
}

/** The size of the bands of this hospital, and a test band with a made-up name. */
export default function BandSetup({ page: p, ...frame }: CentreFrame & { page: Page }) {
    const form = useForm({ kind: p.kind, width: String(p.width), length: String(p.length), margin: String(p.margin), code: p.code, turned: p.turned, printer: p.printer ?? '' });
    const [d, set] = [form.data, form.setData];
    const [more, setMore] = useState(p.turned);
    const number = (k: 'width' | 'length' | 'margin', label: string) => <Field label={label} unit="millimetres" htmlFor={`band-${k}`} error={form.errors[k]}><input id={`band-${k}`} inputMode="numeric" autoComplete="off" value={d[k]} onChange={(e) => { set(k, e.target.value); form.clearErrors(k); }} /></Field>;
    const [w, l, m] = [Number(d.width), Number(d.length), Number(d.margin)];
    const fits = w >= 12 && w <= 60 && l >= 80 && l <= 300 && m >= 0 && w - 2 * m >= 12;
    const [inside, ends] = [w - 2 * m, Math.max(4, m)];
    const code = d.code === 'square' ? inside : Math.min(80, (l - 2 * ends) * 0.45);
    const words = Math.min(100, l - 2 * ends - 4 - code);
    const left = (l - words - 4 - code) / 2;
    const right = left + words + 4;
    return (
        <CentreShell at="beds" title="Size of the bands" frame={frame}>
            <BedTabs at="setup" can={{ ask: false, setup: false }} admits />
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{p.tested ? 'Your scanner reads the band' : p.saved ? 'Print the test band and scan it' : 'Which bands do you use?'}</h2><p className="mt-1 text-lg">{p.tested ? `Tested ${day(p.tested.slice(0, 10))}, ${p.width} × ${p.length} millimetres.` : 'The size stands on the box of the bands. The page is then exactly as large.'}</p></section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card title="1. The size" note={p.saved ? undefined : 'Nothing is saved yet. We print a strip for normal paper'}>
                    <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/centre/beds/bands/setup', { preserveScroll: true }); }}>
                        <div className="grid gap-2.5 sm:grid-cols-2" role="group" aria-label="Printer"><Choice on={d.kind === 'roll'} onPick={() => set('kind', 'roll')} title="Printer for bands" note="One band for each page" icon={ScrollText} area="centres" /><Choice on={d.kind === 'sheet'} onPick={() => set('kind', 'sheet')} title="Normal printer" note="A strip to cut out" icon={FileText} area="store" /></div>
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">{number('width', 'Width')}{number('length', 'Length')}{number('margin', 'Empty edge')}</div>
                        <div className="grid gap-2.5 sm:grid-cols-2" role="group" aria-label="Code"><Choice on={d.code === 'bars'} onPick={() => set('code', 'bars')} title="Bars" note="Every scanner reads them" icon={Barcode} area="support" /><Choice on={d.code === 'square'} onPick={() => set('code', 'square')} title="Square" note="Better on a thin wrist. Needs a scanner for squares" icon={QrCode} area="money" /></div>
                        <Field label="Which printer?" unit="in your words, can stay empty" htmlFor="band-printer" error={form.errors.printer}><input id="band-printer" autoComplete="off" maxLength={80} value={d.printer} onChange={(e) => set('printer', e.target.value)} /></Field>
                        {d.kind === 'roll' && (more ? <label className="flex min-h-11 cursor-pointer items-center gap-3 font-semibold"><input type="checkbox" className="size-6" checked={d.turned} onChange={(e) => set('turned', e.target.checked)} />The band comes out upright: turn it</label> : <Button quiet className="justify-self-start" onClick={() => setMore(true)}>It comes out wrong</Button>)}
                        <Button type="submit" className="sm:justify-self-start" disabled={form.processing}>Save the size</Button>
                    </form>
                </Card>
                <div className="grid gap-4">
                    <Card title="How it looks" note="Not the true size">{fits ? <svg viewBox={`-1 -1 ${l + 2} ${w + 2}`} role="img" aria-label={`A band of ${l} by ${w} millimetres with name, birth date and ${d.code === 'square' ? 'a square' : 'bars'}`} className="w-full">
                        <rect width={l} height={w} rx={d.kind === 'roll' ? 3 : 0} fill="#fff" stroke="#17223b" strokeWidth="0.8" strokeDasharray={d.kind === 'sheet' ? '3 2' : undefined} />
                        <rect x={left} y={m + inside * 0.12} width={words * 0.75} height={inside * 0.22} rx="1" fill="#17223b" /><rect x={left} y={m + inside * 0.45} width={words * 0.6} height={inside * 0.15} rx="1" fill="#5b667d" /><rect x={left} y={m + inside * 0.7} width={words * 0.4} height={inside * 0.11} rx="1" fill="#a9b2c4" />
                        {d.code === 'square' ? <rect x={right + inside * 0.08} y={m} width={inside * 0.84} height={inside * 0.84} fill="#17223b" /> : Array.from({ length: 30 }, (_, i) => <rect key={i} x={right + (i * code) / 30} y={m} width={code / (i % 3 === 0 ? 45 : 75)} height={inside * 0.62} fill="#17223b" />)}
                    </svg> : <p>Write a size that fits. The code needs 12 millimetres between the edges.</p>}</Card>
                    <Card title="2. The test band" note="With a made-up name">
                        <div className="mb-3 flex flex-wrap gap-1.5">{p.tested ? <Pill area="money">Your scanner reads it</Pill> : <Pill area="day">Nobody has scanned it yet</Pill>}</div>
                        <Button icon={Printer} disabled={!p.saved || form.isDirty} onClick={() => router.visit('/centre/beds/bands/test')}>Open the test band</Button>
                        {form.isDirty && <p className="mt-2 text-mute">Save the size first.</p>}
                        {p.saved && !form.isDirty && <Scanned />}
                    </Card>
                </div>
            </div>
            <p className="mt-4 text-mute">Your computer prints the page. Choose the printer for bands there, 100 percent, and no edges. We do not speak to the printer directly.</p>
        </CentreShell>
    );
}
