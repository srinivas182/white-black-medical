import { tones } from '@bwm/design/tones';
import { sitePage, sitePages, siteSection, siteSections, siteTone, siteTones, siteWord, type SiteContent } from '@bwm/domain/website';
import { router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Check, Eye, History, ImagePlus, Monitor, Newspaper, RotateCcw, Save, Send, Smartphone, Trash2, Undo2 } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { day } from '@/kit/money';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { Site, type SiteProps } from '@/site/Site';

interface Old { id: string; number: number; state: string; by: string; agreed: string | null; at: string | null }
interface Props extends HqFrame { site: Pick<SiteProps, 'packages' | 'extras' | 'vendor' | 'news'>; live: SiteContent; added: string | null; older: Old[]; open: { content: SiteContent; state: 'draft' | 'asked'; by: string; mine: boolean; note: string | null } | null }

/** An empty list comes from PHP as [], and not as {}. */
const tidy = (c: SiteContent): SiteContent => ({ order: c.order, off: c.off, tones: { ...c.tones }, words: { ...c.words }, pictures: { ...c.pictures } });
const when = (at: string | null) => (at ? day(at.slice(0, 10)) : '');

/** The same page as outside, only smaller. */
function Look({ page, content, site, phone }: { page: string; content: SiteContent; site: Props['site']; phone: boolean }) {
    const box = useRef<HTMLDivElement>(null);
    const [width, setWidth] = useState(0);
    useEffect(() => {
        const watch = new ResizeObserver(([e]) => setWidth(e!.contentRect.width));
        watch.observe(box.current!);
        return () => watch.disconnect();
    }, []);
    const full = phone ? 390 : 1440;
    const size = Math.min(1, width / full);
    return (
        <div ref={box} className="h-[34rem] overflow-y-auto rounded-3xl border-[1.5px] border-line" tabIndex={0} role="region" aria-label="How the page looks">
            {width > 0 && <div inert style={{ width: full, zoom: size, marginInline: 'auto' }}><Site page={page} content={content} {...site} still /></div>}
        </div>
    );
}

export default function Website({ site, live, added, older, open, ...frame }: Props) {
    const start = useMemo(() => tidy(open?.content ?? live), [open, live]);
    const [now, setNow] = useState(start);
    const [page, setPage] = useState('home');
    const [at, setAt] = useState('start');
    const [phone, setPhone] = useState(false);
    const [no, setNo] = useState('');
    const pick = useRef<HTMLInputElement>(null);
    const wanted = useRef('start');
    useEffect(() => setNow(start), [start]);
    useEffect(() => { if (added) setNow((c) => ({ ...c, pictures: { ...c.pictures, [wanted.current]: added } })); }, [added]);
    const asked = open?.state === 'asked';
    const changed = JSON.stringify(now) !== JSON.stringify(start);
    const section = siteSection(at);
    const all = sitePage(page).parts;
    const order = [...now.order.filter((k) => all.includes(k)), ...all.filter((k) => !now.order.includes(k))].filter((k) => k !== all[0] && k !== all.at(-1));
    const rows = [all[0]!, ...order, all.at(-1)!];
    const others = siteSections.map((s) => s.key).filter((k) => !all.includes(k) && now.order.includes(k));
    const pagesWith = sitePages.filter((p) => p.parts.includes(at));
    const stay = { preserveScroll: true, preserveState: true };
    const move = (key: string, by: number) => { const next = [...order]; const i = next.indexOf(key); [next[i], next[i + by]] = [next[i + by]!, next[i]!]; setNow({ ...now, order: [...next, ...others] }); };
    const flip = (key: string) => setNow({ ...now, off: now.off.includes(key) ? now.off.filter((k) => k !== key) : [...now.off, key] });
    const save = (then?: () => void) => router.put('/hq/website', now as never, { ...stay, onSuccess: (p) => { if ((p.props.message as { kind?: string } | null)?.kind === 'done') then?.(); } });
    const send = (file: File | undefined) => { if (!file) return; wanted.current = at; router.post('/hq/website/pictures', { picture: file }, { ...stay, forceFormData: true, only: ['added', 'message', 'errors'] }); };
    return (
        <HqShell at="website" title="Website" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-6">
                <div className="min-w-64 flex-1">
                    <h2 className="text-3xl">{asked ? (open.mine ? 'A second person has to look' : `${open.by} asks for your yes`) : changed ? 'Not saved yet' : open ? 'Your draft is saved' : 'This is what everybody sees'}</h2>
                    <p className="mt-1 text-lg">{asked ? (open.mine ? 'Another person of HQ opens this page and decides.' : 'Look at the page below. Is each word true? Then put it online.') : open?.note ? `Sent back: ${open.note}` : open || changed ? 'The website itself has not changed. Save, then ask for a second look.' : 'Tap a part, change it, and save. Nothing goes online without a second person.'}</p>
                </div>
                <div className="flex flex-wrap gap-2.5 max-sm:w-full max-sm:*:flex-auto">
                    <a href={sitePage(page).path} target="_blank" rel="noreferrer" className="inline-flex min-h-12 items-center justify-center gap-2 rounded-2xl border-[1.5px] border-line bg-white px-5 font-head font-bold"><Eye size={20} aria-hidden />Open this page</a>
                    {!asked && (changed || !open) && <Button icon={Save} disabled={!changed} onClick={() => save()}>Save the draft</Button>}
                    {!asked && open && !changed && <Button icon={Send} onClick={() => router.post('/hq/website/ask', {}, stay)}>Ask for a second look</Button>}
                    {asked && open.mine && <Button quiet icon={Undo2} onClick={() => router.post('/hq/website/take-back', {}, stay)}>Take it back</Button>}
                    {asked && !open.mine && <Button icon={Check} onClick={() => router.post('/hq/website/decide', { yes: true }, stay)}>Put it online</Button>}
                </div>
                {asked && !open.mine && <form className="flex w-full flex-wrap items-end gap-2.5" onSubmit={(e) => { e.preventDefault(); router.post('/hq/website/decide', { yes: false, note: no }, stay); }}><div className="min-w-60 flex-1"><Field label="Or say what should change" htmlFor="no"><input id="no" maxLength={300} value={no} onChange={(e) => setNo(e.target.value)} /></Field></div><Button quiet type="submit" disabled={no.trim() === ''}>Send it back</Button></form>}
            </section>
            <div className="mt-4 flex flex-wrap items-center gap-2.5">
                <nav aria-label="Pages of the website" className="flex min-w-0 flex-1 flex-wrap gap-2">{sitePages.map((p) => <button key={p.key} type="button" aria-pressed={p.key === page} onClick={() => { setPage(p.key); setAt(p.parts[0]!); }} className={`min-h-11 rounded-full px-4 font-semibold ${p.key === page ? 'bg-ink text-white' : 'border-[1.5px] border-line bg-white'}`}>{p.name}</button>)}</nav>
                <Button icon={Newspaper} quiet onClick={() => router.visit('/hq/news')}>Write news</Button>
            </div>
            <div className="mt-4 grid items-start gap-4 xl:grid-cols-[19rem_minmax(0,1fr)_21rem]">
                <Card title="Parts of the page">
                    <ul className="grid gap-1">{rows.map((k) => {
                        const s = siteSection(k); const on = s.fixed || !now.off.includes(k); const i = order.indexOf(k);
                        return (
                            <li key={k} className={`flex items-center gap-1 rounded-2xl ${k === at ? 'bg-k-tint' : ''}`}>
                                <button type="button" aria-current={k === at} onClick={() => setAt(k)} className="flex min-h-12 flex-1 items-center gap-2.5 px-2.5 text-left font-semibold"><span aria-hidden className="h-7 w-3 shrink-0 rounded border border-line" style={{ background: tones[siteTone(now, k) as keyof typeof tones].back }} /><span className={on ? '' : 'text-mute line-through'}>{s.name}</span></button>
                                {!asked && i >= 0 && k === at && <><button type="button" aria-label={`Move ${s.name} up`} disabled={i === 0} onClick={() => move(k, -1)} className="grid size-11 place-items-center rounded-xl disabled:opacity-30"><ArrowUp size={20} aria-hidden /></button><button type="button" aria-label={`Move ${s.name} down`} disabled={i === order.length - 1} onClick={() => move(k, 1)} className="grid size-11 place-items-center rounded-xl disabled:opacity-30"><ArrowDown size={20} aria-hidden /></button></>}
                            </li>
                        );
                    })}</ul>
                </Card>
                <div className="grid min-w-0 gap-4">
                    <div className="flex flex-wrap gap-2" role="group" aria-label="Size">{([[false, 'Computer', Monitor], [true, 'Phone', Smartphone]] as const).map(([p, name, Icon]) => <button key={name} type="button" aria-pressed={phone === p} onClick={() => setPhone(p)} className={`inline-flex min-h-11 items-center gap-2 rounded-full px-4 font-semibold ${phone === p ? 'bg-ink text-white' : 'border-[1.5px] border-line'}`}><Icon size={18} aria-hidden />{name}</button>)}</div>
                    <Look page={page} content={now} site={site} phone={phone} />
                    <Card title="Prices come from Packages" note="Change a price or a list there, and the website shows it." action={frame.maySeeInvoices ? <Button quiet onClick={() => router.visit('/hq/packages')}>Packages</Button> : undefined}>{null}</Card>
                </div>
                <Card title={section.name} note={[section.note, pagesWith.length > 1 && `Stands on ${pagesWith.length} pages. A change counts on all of them.`].filter(Boolean).join(' ') || undefined}>
                    <fieldset disabled={asked} className="grid gap-3.5">
                        <legend className="sr-only">{section.name}</legend>
                        {!section.fixed && <button type="button" role="switch" aria-checked={!now.off.includes(at)} onClick={() => flip(at)} className="flex min-h-12 items-center justify-between rounded-2xl border-[1.5px] border-line px-3.5 font-semibold">Show this part<span className={`rounded-full px-3 py-1 ${now.off.includes(at) ? 'bg-line' : 'bg-good text-white'}`}>{now.off.includes(at) ? 'Off' : 'On'}</span></button>}
                        <div><p className="mb-1.5 font-semibold" id="tone">Colour</p><div role="radiogroup" aria-labelledby="tone" className="flex flex-wrap gap-2">{siteTones.map((t) => { const c = tones[t as keyof typeof tones]; const on = siteTone(now, at) === t; return <button key={t} type="button" role="radio" aria-checked={on} aria-label={c.title} title={c.title} onClick={() => setNow({ ...now, tones: { ...now.tones, [at]: t } })} className="grid size-11 place-items-center rounded-xl border-[1.5px] border-line" style={{ background: c.back, color: c.on }}>{on && <Check size={22} aria-hidden />}</button>; })}</div></div>
                        {section.words.map((w) => { const value = siteWord(now, at, w.key); const change = (v: string) => setNow({ ...now, words: { ...now.words, [`${at}.${w.key}`]: v } }); return <Field key={w.key} label={w.label} unit={`${value.length} of ${w.most}`} htmlFor={`f-${w.key}`}>{w.most > 70 ? <textarea id={`f-${w.key}`} rows={w.most > 150 ? 4 : 2} maxLength={w.most} value={value} onChange={(e) => change(e.target.value)} /> : <input id={`f-${w.key}`} maxLength={w.most} value={value} onChange={(e) => change(e.target.value)} />}</Field>; })}
                        {section.picture && <div><p className="font-semibold">Picture</p><p className="mb-2 text-mute">{section.picture} No real patients, and only a picture that you may use.</p><div className="flex flex-wrap gap-2.5"><input ref={pick} type="file" accept="image/png,image/jpeg,image/webp" className="hidden" aria-label="Picture for the website" onChange={(e) => { send(e.target.files?.[0]); e.target.value = ''; }} /><Button quiet icon={ImagePlus} onClick={() => pick.current?.click()}>Choose a picture</Button>{now.pictures[at] && <Button quiet onClick={() => { const { [at]: _, ...rest } = now.pictures; setNow({ ...now, pictures: rest }); }}>Use ours again</Button>}</div></div>}
                        <Button quiet icon={RotateCcw} onClick={() => { const keep = Object.fromEntries(Object.entries(now.words).filter(([k]) => !k.startsWith(`${at}.`))); const { [at]: _, ...rest } = now.tones; setNow({ ...now, words: keep, tones: rest }); }}>Our standard texts for this part</Button>
                    </fieldset>
                </Card>
            </div>
            <div className="mt-4"><Card title="Older versions" note="One that comes back is a draft first.">
                {older.length === 0 ? <p>The website still has our standard texts. Your first version will stand here.</p> : <ul className="grid gap-2">{older.map((v) => <li key={v.id} className="flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] border-line p-3"><History size={20} aria-hidden /><span className="min-w-48 flex-1"><b>Version {v.number}</b>, {when(v.at)}<span className="block text-mute">Written by {v.by}{v.agreed && `, put online by ${v.agreed}`}</span></span>{v.state === 'live' ? <Pill area="money">Online now</Pill> : !asked && <Button quiet onClick={() => router.post(`/hq/website/versions/${v.id}`, {}, stay)}>Bring it back</Button>}</li>)}</ul>}
                {open && !asked && <Button quiet icon={Trash2} className="mt-3" onClick={() => router.delete('/hq/website', stay)}>Throw the draft away</Button>}
            </Card></div>
        </HqShell>
    );
}
