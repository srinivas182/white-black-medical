import { cutBlanks, sameBlanks, share, wordStates, type WordBoard, type WordRow, type WordState } from '@bwm/domain/words';
import { router, useForm } from '@inertiajs/react';
import { BadgeCheck, CircleAlert, CircleDashed, Download, HeartPulse, PenLine, Plus, Search, Upload, UserRoundCheck, UsersRound } from 'lucide-react';
import { useRef, useState } from 'react';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { day } from '@/kit/money';
import { small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

const looks = { missing: ['support', CircleAlert], draft: ['day', PenLine], half: ['centres', CircleDashed], checked: ['money', BadgeCheck] } as const;
const chip = (on: boolean) => `min-h-11 rounded-xl border-2 px-3.5 font-semibold ${on ? 'border-k bg-k text-white' : 'border-line hover:border-k-light'}`;
const Blanks = ({ text }: { text: string }) => <>{cutBlanks(text).map((p, i) => (p.blank ? <span key={i} className="num rounded-md bg-[#e8ecff] px-1">{p.text}</span> : <span key={i}>{p.text}</span>))}</>;

function Write({ r, at, onDone }: { r: WordRow; at: string; onDone: () => void }) {
    const form = useForm({ text: r.text, version: r.version });
    const fits = form.data.text.trim() === '' || sameBlanks(r.en, form.data.text);
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.put(`${at}/${r.id}`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="Text" htmlFor={`w-${r.id}`} error={form.errors.text}><textarea id={`w-${r.id}`} rows={3} maxLength={1200} autoFocus value={form.data.text} onChange={(e) => { form.setData('text', e.target.value); form.clearErrors(); }} /></Field>
            {!fits && <p role="status" className="font-semibold">Keep each blank such as {'{0}'} as it is. A name, a day or a number comes there.</p>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save as a draft</Button></div>
        </form>
    );
}

function Check({ r, at, who, onDone }: { r: WordRow; at: string; who: string; onDone: (name: string) => void }) {
    const form = useForm({ name: who, read: false, version: r.version });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`${at}/${r.id}/check`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(form.data.name); } }); }}>
            <Field label="Who read it?" unit="first and last name of the native speaker" htmlFor={`c-${r.id}`} error={form.errors.name}><input id={`c-${r.id}`} maxLength={80} autoComplete="off" value={form.data.name} onChange={(e) => { form.setData('name', e.target.value); form.clearErrors(); }} /></Field>
            <label className="flex min-h-12 cursor-pointer items-center gap-3"><input type="checkbox" className="!min-h-0 size-6 shrink-0 accent-[var(--k)]" checked={form.data.read} onChange={(e) => { form.setData('read', e.target.checked); form.clearErrors(); }} /><span>This person speaks the language from home, and has compared it with the English.</span></label>
            {form.errors.read && <p role="alert" className="font-semibold text-bad">{form.errors.read}</p>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => onDone(who)}>Back</Button><Button type="submit" icon={UserRoundCheck} disabled={form.processing}>It is right</Button></div>
        </form>
    );
}

/** A language of another country. It begins empty. */
function AddLanguage({ onDone }: { onDone: () => void }) {
    const form = useForm({ key: '', title: '' });
    return (
        <form noValidate className="mb-4 grid gap-3 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post('/hq/words', { onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <div className="grid gap-3 sm:grid-cols-2"><Field label="Name in the language itself" htmlFor="l-title" error={form.errors.title}><input id="l-title" maxLength={60} autoComplete="off" value={form.data.title} onChange={(e) => { form.setData('title', e.target.value); form.clearErrors('title'); }} /></Field>
                <Field label="Short sign" unit="sw for Kiswahili" htmlFor="l-key" error={form.errors.key}><input id="l-key" maxLength={3} autoComplete="off" value={form.data.key} onChange={(e) => { form.setData('key', e.target.value); form.clearErrors('key'); }} /></Field></div>
            <p>Patients can choose it only when native speakers have read all texts of the first pages.</p>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Add the language</Button></div>
        </form>
    );
}

export default function Words({ board: b, ...frame }: HqFrame & { board: WordBoard }) {
    const [open, setOpen] = useState<{ id: string; how: 'write' | 'check' } | null>(null);
    const [who, setWho] = useState('');
    const [find, setFind] = useState(b.pick.find);
    const pick = useRef<HTMLInputElement>(null);
    const [adds, setAdds] = useState(false);
    const at = `/hq/words/${b.lang}`;
    const title = b.langs.find((l) => l.key === b.lang)?.title ?? b.lang;
    const go = (change: Partial<WordBoard['pick']>) => { setOpen(null); router.get(at, Object.fromEntries(Object.entries({ ...b.pick, find, ...change }).filter(([, v]) => v !== '')), { preserveScroll: true, preserveState: true }); };
    const series = [{ name: 'Written', values: b.weeks.written }, { name: 'Checked', values: b.weeks.checked }];
    return (
        <HqShell at="words" title="Languages" frame={frame}>
            <div role="group" aria-label="Language" className="mb-4 flex flex-wrap gap-2">{b.langs.map((l) => <button key={l.key} type="button" aria-pressed={l.key === b.lang} onClick={() => router.visit(`/hq/words/${l.key}`)} className={chip(l.key === b.lang)}>{l.title}</button>)}{!adds && <Button quiet icon={Plus} className={small} onClick={() => setAdds(true)}>Add a language</Button>}</div>
            {adds && <AddLanguage onDone={() => setAdds(false)} />}
            <section className="hero rounded-3xl p-5 lg:p-7">
                <h2 className="text-3xl">{b.test ? `${title}: a first try, only for tests` : b.offered ? `Patients can choose ${title}` : `${title} is not ready`}</h2>
                <p className="mt-1 max-w-[62ch] text-lg">{b.numbers.core > 0 ? `${b.numbers.core} texts of the first pages wait for a native speaker. Before that, nobody on the live system can choose it.` : 'The first pages are complete. What is not checked stays English.'}{!b.on && ' The function is turned off under Updates.'}</p>
                <div className="mt-4 flex flex-wrap gap-2.5"><Button quiet icon={UsersRound} onClick={() => router.visit(`${at}/trials`)}>Try the words with people</Button>{b.own && <Button quiet onClick={() => router.post(`${at}/off`)}>Take this language out</Button>}</div>
            </section>
            <Tiles tiles={[
                { area: 'money', icon: BadgeCheck, value: `${share(b.numbers.checked, b.numbers.all)}%`, label: 'Checked', note: `${b.numbers.checked} of ${b.numbers.all} texts` }, { area: 'day', icon: PenLine, value: String(b.numbers.draft), label: 'Not checked', note: b.test ? 'Shown on test systems only' : 'No patient sees them' },
                { area: 'support', icon: CircleAlert, value: String(b.numbers.missing), label: 'Missing', note: 'Stay English' }, { area: 'control', icon: UserRoundCheck, value: String(b.people.length), label: 'Native speakers', note: 'Read at least one text' },
            ]} />
            <div className="mt-4 grid items-start gap-4 xl:grid-cols-[1.6fr_1fr]">
                <Card title="Texts" note={`${b.found} found${b.found > b.rows.length ? `, the first ${b.rows.length} are here` : ''}`}>
                    <form role="search" className="relative mb-3" onSubmit={(e) => { e.preventDefault(); go({}); }}><label htmlFor="w-find" className="sr-only">Find a text</label><Search size={20} aria-hidden className="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-mute" /><input id="w-find" type="search" maxLength={80} autoComplete="off" placeholder="Find a text" className="!pl-11" value={find} onChange={(e) => setFind(e.target.value)} /></form>
                    <div role="group" aria-label="Which ones" className="mb-3 flex flex-wrap gap-2">{(['', 'missing', 'draft', 'half', 'checked'] as (WordState | '')[]).map((s) => <button key={s} type="button" aria-pressed={b.pick.state === s} onClick={() => go({ state: s })} className={chip(b.pick.state === s)}>{s === '' ? 'All' : wordStates[s]}</button>)}</div>
                    <div className="mb-4"><label htmlFor="w-place" className="mb-1 block font-semibold">Where it stands</label><select id="w-place" value={b.pick.place} onChange={(e) => go({ place: e.target.value })}><option value="">Everywhere</option>{b.places.map((p) => <option key={p.key} value={p.key}>{p.title}</option>)}</select></div>
                    {b.rows.length ? <ul className="grid gap-3">{b.rows.map((r) => {
                        const [area, icon] = looks[r.state];
                        return (
                            <li key={r.id} className="rounded-2xl border-[1.5px] border-line p-3.5" data-testid="word">
                                <div className="flex flex-wrap items-center gap-2"><span className="flex-1 text-mute">{r.place}</span>{r.careful && <Pill area="control" icon={HeartPulse}>Two people</Pill>}<Pill area={area} icon={icon}>{wordStates[r.state]}</Pill></div>
                                <p className="mt-1.5 font-semibold break-words"><Blanks text={r.en} /></p>
                                {r.text ? <p lang={b.lang} className="mt-1 text-lg break-words"><Blanks text={r.text} /></p> : <p className="mt-1 text-mute">No text yet</p>}
                                {r.ours && <p className="mt-1 text-mute">Our own first try</p>}
                                {r.by && <p className="mt-1 text-mute">Read by {r.by}{r.second && ` and ${r.second}`}{r.at && `, ${day(r.at)}`}</p>}
                                {open?.id === r.id ? (open.how === 'write' ? <Write r={r} at={at} onDone={() => setOpen(null)} /> : <Check r={r} at={at} who={who} onDone={(name) => { setWho(name); setOpen(null); }} />) : (
                                    <div className="mt-2.5 flex flex-wrap gap-2">
                                        {r.text && r.state !== 'checked' && <Button className={small} icon={UserRoundCheck} aria-label={`Read by a native speaker: ${r.en}`} onClick={() => setOpen({ id: r.id, how: 'check' })}>Was read</Button>}
                                        <Button quiet className={small} aria-label={`${r.text ? 'Change' : 'Write'}: ${r.en}`} onClick={() => setOpen({ id: r.id, how: 'write' })}>{r.text ? 'Change' : 'Write'}</Button>
                                        {(r.state === 'checked' || r.state === 'half') && <Button quiet className={small} aria-label={`Take back: ${r.en}`} onClick={() => router.post(`${at}/${r.id}/back`, { version: r.version }, { preserveScroll: true })}>Take back</Button>}
                                    </div>
                                )}
                            </li>
                        );
                    })}</ul> : <p>Nothing here.</p>}
                </Card>
                <div className="grid gap-4">
                    <Card title="Each place" note="How much is checked. The first three have to be complete"><BarList max={100} format={(n) => `${n}%`} rows={b.places.map((p) => ({ name: p.title, value: share(p.checked, p.all), note: `${p.checked} of ${p.all}${p.core ? ', needed first' : p.careful ? ', two people' : ''}` }))} /></Card>
                    <Card title="For a translator" note="A table for Excel. What comes back is a draft">
                        <div className="flex flex-wrap gap-2.5"><a href={`${at}/table`} className="inline-flex min-h-12 items-center gap-2 rounded-2xl border-[1.5px] border-line bg-white px-4 font-head font-bold"><Download size={20} aria-hidden />Take the table</a><Button quiet icon={Upload} onClick={() => pick.current?.click()}>Bring it back</Button>
                            <input ref={pick} type="file" accept=".csv,text/csv" className="hidden" aria-label="Table of a translator" onChange={(e) => { const file = e.target.files?.[0]; e.target.value = ''; if (file) router.post(`${at}/table`, { file }, { preserveScroll: true, forceFormData: true }); }} /></div>
                    </Card>
                    <ChartCard title="Per week" note="Last 8 weeks" first="Week from" labels={b.weeks.labels} series={series}><ColumnChart label="Written and checked per week" labels={b.weeks.labels} series={series} /></ChartCard>
                    <Card title="Who read them">{b.people.length ? <BarList rows={b.people} /> : <p>Nobody has read a text yet.</p>}</Card>
                    {b.older.length > 0 && <Card title="The English has changed" note="The text before, as a help. No patient sees it"><ul className="grid gap-2.5">{b.older.map((o) => <li key={o.en} className="break-words"><span className="text-mute">{o.en}</span><br />{o.text}</li>)}</ul></Card>}
                </div>
            </div>
        </HqShell>
    );
}
