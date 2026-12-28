import { plain } from '@bwm/domain/place';
import { router, useForm } from '@inertiajs/react';
import { CircleAlert, DatabaseBackup, Eye, Megaphone, Send, ShieldCheck, TimerReset } from 'lucide-react';
import { useEffect, useState } from 'react';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { List } from '@/kit/List';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Choice, Field, Pill } from '@/kit/ui';
import { SentNotices, type SentNotice } from '../vendor/Recalls';

interface Test { id: string; at: string; of: string; ok: boolean; seconds: number; checks: { title: string; ok: boolean; note: string }[] }
interface Props extends HqFrame, Found {
    backup: { fresh: boolean; proven: boolean; last: string | null; failed: string | null; missing: number; sizes: { labels: string[]; values: number[] }; tests: Test[] };
    notices: SentNotice[]; looks: number; reads: { id: number; actor: string; what: string; at: string }[]; readers: { name: string; value: number }[];
}

type Pick = { id: string; name: string };
interface Found { count: number; centres: Pick[]; products: Pick[] }
const says = { privacy: 'Open an incident of the kind Privacy and follow the steps.', news: '', recall: 'Do not use it. Put it aside and write on the box: called back.' };

/** Centres and products are searched on the server: there can be very many. */
function Tell({ count, centres, products, onBack }: Found & { onBack: () => void }) {
    const [find, setFind] = useState('');
    const [picked, setPicked] = useState<Pick[]>([]);
    const [kind, setKind] = useState<keyof typeof says>('privacy');
    const form = useForm({ title: '', words: '', todo: says.privacy, all: true, whole: false, batch: '' });
    const e = form.errors as Record<string, string | undefined>;
    const recall = kind === 'recall';
    useEffect(() => {
        const timer = setTimeout(() => router.get('/hq/safety', find.trim() ? { find: find.trim() } : {}, { only: ['centres', 'products'], preserveState: true, preserveScroll: true, replace: true }), 300);
        return () => clearTimeout(timer);
    }, [find]);
    const turn = (to: keyof typeof says) => { setKind(to); setPicked([]); setFind(''); form.setData((d) => ({ ...d, todo: says[to] })); form.clearErrors(); };
    const shown = [...picked, ...(recall ? products : centres).filter((c) => !picked.some((p) => p.id === c.id))];
    const send = () => {
        form.transform((d) => (recall ? { product: picked[0]?.id ?? '', whole: d.whole, batch: d.batch, words: d.words, todo: d.todo } : { kind, title: d.title, words: d.words, todo: d.todo, all: d.all, centres: picked.map((p) => p.id) }) as never);
        form.post(recall ? '/hq/safety/recall' : '/hq/safety', { preserveState: true, onSuccess: onBack });
    };
    const search = (label: string, error?: string) => (
        <div><Field label={label} htmlFor="find" error={error}><input id="find" type="search" autoComplete="off" maxLength={80} value={find} onChange={(ev) => setFind(ev.target.value)} /></Field>
            <div className="mt-2.5 grid gap-1">{shown.map((c) => { const on = picked.some((p) => p.id === c.id); return <label key={c.id} className="flex min-h-11 items-center gap-3 font-normal"><input type="checkbox" checked={on} onChange={() => { setPicked(on ? picked.filter((p) => p.id !== c.id) : recall ? [c] : [...picked, c]); form.clearErrors(); }} className="!size-5 shrink-0" /><span className="min-w-0 break-words">{c.name}</span></label>; })}{find.trim() !== '' && shown.length === 0 && <p className="text-mute">Nothing found.</p>}</div></div>
    );
    return (
        <Card area="support" title="Tell centres" note="Never write the name of a patient here. This cannot be taken back." className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(ev) => { ev.preventDefault(); send(); }}>
                <div className="grid gap-2.5 sm:grid-cols-3"><Choice on={kind === 'privacy'} title="A breach at HQ" note="The law wants that centres hear it at once" onPick={() => turn('privacy')} /><Choice on={recall} title="Call back a product" note="When the vendor does not do it" onPick={() => turn('recall')} /><Choice on={kind === 'news'} title="Another safety notice" note="For example a warning of an authority" onPick={() => turn('news')} /></div>
                {recall ? <>
                    {search('Find the product', e.product)}
                    {!form.data.whole && <Field label="Batch" unit="as it stands on the box" htmlFor="batch" error={e.batch}><input id="batch" autoComplete="off" maxLength={60} value={form.data.batch} onChange={(ev) => { form.setData('batch', ev.target.value); form.clearErrors('batch'); }} /></Field>}
                    <label className="flex min-h-11 items-center gap-3 font-normal"><input type="checkbox" checked={form.data.whole} onChange={(ev) => form.setData('whole', ev.target.checked)} className="!size-5 shrink-0" /><b>All batches. The product leaves the store.</b></label>
                </> : <Field label="Title" htmlFor="title" error={e.title}><input id="title" autoComplete="off" maxLength={160} value={form.data.title} onChange={(ev) => { form.setData('title', ev.target.value); form.clearErrors('title'); }} /></Field>}
                <Field label={recall ? 'What is wrong with it?' : 'What happened, and when'} htmlFor="words" error={e.words}><textarea id="words" rows={3} maxLength={1000} value={form.data.words} onChange={(ev) => { form.setData('words', ev.target.value); form.clearErrors('words'); }} /></Field>
                <Field label="What a centre has to do" htmlFor="todo" error={e.todo}><textarea id="todo" rows={2} maxLength={500} value={form.data.todo} onChange={(ev) => { form.setData('todo', ev.target.value); form.clearErrors('todo'); }} /></Field>
                {!recall && <><label className="flex min-h-11 items-center gap-3 font-normal"><input type="checkbox" checked={form.data.all} onChange={(ev) => form.setData('all', ev.target.checked)} className="!size-5 shrink-0" /><b>All {plain(count)} centres</b></label>{!form.data.all && search('Find centres', e.centres)}</>}
                <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={Send} className="min-h-14" disabled={form.processing}>{recall ? 'Tell all buyers now' : form.data.all ? 'Tell all centres now' : picked.length === 1 ? 'Tell 1 centre now' : `Tell ${picked.length} centres now`}</Button><Button quiet className="min-h-14" onClick={onBack}>Back</Button></div>
            </form>
        </Card>
    );
}

export default function Safety({ backup: b, notices, count, centres, products, reads, looks, readers, ...frame }: Props) {
    const [telling, setTelling] = useState(false);
    const good = b.fresh && b.proven;
    const waits = notices.reduce((sum, n) => sum + n.sent - n.done, 0);
    const test = b.tests[0];
    return (
        <HqShell at="safety" title="Safety" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <span className={`grid size-14 shrink-0 place-items-center rounded-2xl ${good ? 'bg-[#e2f5ec] text-[#0b6b45]' : 'bg-bad text-white'}`}>{good ? <ShieldCheck size={28} aria-hidden /> : <CircleAlert size={28} aria-hidden />}</span>
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{good ? 'The backup works' : !b.fresh ? 'There is no fresh backup' : 'The backup is not proven'}</h2><p className="mt-1 text-lg break-words">{b.failed ?? (good ? `Put back and compared on ${test?.at}.` : !b.fresh ? 'The last one is older than 26 hours, or there is none.' : 'No good test in the last 31 days. A backup that was never put back is only a hope.')}</p></div>
                {!telling && <Button icon={Megaphone} className="min-h-14 max-sm:w-full" onClick={() => setTelling(true)}>Tell centres</Button>}
            </section>
            <Tiles tiles={[
                { area: 'money', icon: DatabaseBackup, value: b.last ?? 'None', label: 'Last backup', note: b.missing > 0 ? `${b.missing} papers are missing on the disk` : 'Locked, one each night' }, { area: b.proven ? 'centres' : 'support', icon: TimerReset, value: test ? `${test.seconds} s` : 'Never', label: 'To put it back', note: test ? `Tested ${test.at}` : 'Not tested yet' },
                { area: 'support', icon: Megaphone, value: String(waits), label: 'Answers missing', note: 'From centres, about notices' }, { area: 'day', icon: Eye, value: String(looks), label: 'Looks by HQ', note: 'Last 30 days' },
            ]} />
            {telling && <Tell count={count} centres={centres} products={products} onBack={() => setTelling(false)} />}
            <Card area="support" title="Notices" note="A centre that does not answer needs a call." className="mt-4"><SentNotices rows={notices} empty="No notice was sent yet." /></Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card title="Last test" note={test ? `Of the backup from ${test.of}` : 'Run "php artisan backup:test" where the private key is'}>{test ? <ul className="grid gap-2.5">{test.checks.map((c) => <li key={c.title} className="flex items-start gap-3"><Pill area={c.ok ? 'money' : 'support'}>{c.ok ? 'Good' : 'Not good'}</Pill><span className="min-w-0 break-words">{c.title}{c.note && <span className="block text-mute">{c.note}</span>}</span></li>)}</ul> : <p>Nobody has put a backup back yet.</p>}</Card>
                {b.sizes.values.length === 0 ? <Card title="Size of the backups"><p>The chart starts with the first backup.</p></Card> : <ChartCard title="Size of the backups" note="A sudden small one is a warning" labels={b.sizes.labels} series={[{ name: 'MB', values: b.sizes.values }]} format={(n) => `${n} MB`}><ColumnChart label="Size of the backups in MB" labels={b.sizes.labels} series={[{ name: 'MB', values: b.sizes.values }]} format={(n) => `${n} MB`} /></ChartCard>}
                <Card title="Looks per person">{readers.length === 0 ? <p>Nothing yet.</p> : <BarList rows={readers} />}</Card>
            </div>
            <Card title="Who of HQ opened what" note="Last 30 days. Nobody can delete a line." className="mt-4"><List rows={reads} id={(r) => String(r.id)} caption="Who of HQ opened what" empty="Nobody looked at anything of a centre." columns={[{ title: 'Who', cell: (r) => <b>{r.actor}</b> }, { title: 'What', cell: (r) => r.what }, { title: 'When', cell: (r) => r.at }]} /></Card>
        </HqShell>
    );
}
