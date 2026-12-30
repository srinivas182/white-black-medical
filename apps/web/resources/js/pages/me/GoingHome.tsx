import { newKey } from '@bwm/domain/bill';
import { dial, homeAloud, myTopics, topicKeys, type HomeKind, type HomeLine, type HomeText, type HomeTopic, type MyHomePage, type MyHomeRow } from '@bwm/domain/going-home';
import { lineWords } from '@bwm/domain/stay-medicines';
import { spoken, t } from '@bwm/domain/words';
import { router, useForm } from '@inertiajs/react';
import { AArrowUp, CalendarDays, Check, CircleStop, Ear, House, MessageCircleQuestion, Phone, Pill as PillIcon, Printer, Siren, Volume2 } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { HowAreYou, MyReport, MyThings } from '@/kit/afterhome';
import { MyShell, shortDay } from '@/kit/MyShell';
import { useAloud } from '@/kit/plain';
import { Chips, small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field } from '@/kit/ui';

const path = (r: MyHomeRow, step: string) => `/me/stay/${r.link}/home/${r.id}/${step}`;
const clock = (at: string) => `${shortDay(at.slice(0, 10))}, ${at.slice(11)}`;
const of = (r: MyHomeRow, k: HomeKind) => r.lines.filter((l) => l.kind === k);

function CallButton({ number, title, loud = false }: { number: string; title: string; loud?: boolean }) {
    return <a href={dial(number)} className={`flex min-h-16 flex-1 basis-52 items-center gap-3 rounded-2xl px-4 py-2 text-left font-semibold break-words ${loud ? 'bg-bad text-white' : 'border-2 border-k bg-white text-ink'}`}><Phone size={26} aria-hidden className="shrink-0" /><span className="min-w-0">{title}<b className="num block font-head text-2xl">{number}</b></span></a>;
}

function Lines({ lines, x, lang, big }: { lines: HomeLine[]; x: HomeText; lang: string; big: boolean }) {
    return <ul lang={lang} className={`grid gap-2.5 ${big ? 'text-3xl leading-snug' : 'text-xl'}`}>{lines.map((l) => <li key={l.key} className="flex items-start gap-3 break-words"><span aria-hidden className="mt-3 size-2.5 shrink-0 rounded-full bg-k" /><span className="min-w-0">{l.day && <b className="block">{shortDay(l.day)}{l.time && `, ${l.time}`}</b>}{x[l.key]}</span></li>)}</ul>;
}

/** Red, on top, and with the number beside it. Nobody has to look for it, and nothing here is a form. */
function Signs({ r, x, lang, big }: { r: MyHomeRow; x: HomeText; lang: string; big: boolean }) {
    const [now, call, who] = [of(r, 'now'), of(r, 'call'), of(r, 'contact')];
    const box = (k: string, kind: HomeKind, children: ReactNode) => <section key={k} data-area={kind === 'now' ? 'store' : 'day'} aria-labelledby={`part-${kind}`} className={`rounded-3xl border-[3px] p-4 sm:p-5 ${kind === 'now' ? 'border-bad bg-[#fff5f6]' : 'border-[#f0b429] bg-[#fffaf0]'}`}><h2 id={`part-${kind}`} lang={lang} className="mb-3 flex items-center gap-3 text-2xl">{kind === 'now' ? <Siren size={30} aria-hidden className="shrink-0 text-bad" /> : <Phone size={28} aria-hidden className="shrink-0" />}{x[`title.${kind}`]}</h2>{children}</section>;
    return (
        <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
            {now.length > 0 && box('now', 'now', <><Lines lines={now} x={x} lang={lang} big={big} /><div className="mt-4 flex flex-wrap gap-2.5">{r.emergency.map((e) => <CallButton key={e.number} loud number={e.number} title={e.title} />)}</div></>)}
            {(call.length > 0 || who.length > 0) && <div className="grid gap-4">{call.length > 0 && box('call', 'call', <Lines lines={call} x={x} lang={lang} big={big} />)}{who.length > 0 && <div className="flex flex-wrap gap-2.5" lang={lang}>{who.map((c) => <CallButton key={c.key} number={c.phone!} title={x[c.key]!} />)}</div>}</div>}
        </div>
    );
}

function Say({ r, topic, onDone }: { r: MyHomeRow; topic: HomeTopic; onDone: () => void }) {
    const form = useForm({ topic, words: '', key: newKey() });
    const about = myTopics()[topic];
    return (
        <form noValidate className="mt-3 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(path(r, 'said'), { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label={about.ask} unit={t`in your own words. You can speak it with the microphone of your keyboard`} htmlFor="say-words" error={form.errors.words}><textarea id="say-words" rows={3} maxLength={600} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>{t`Back`}</Button><Button type="submit" className="min-h-14 flex-1" disabled={form.processing}>{t`Send it`}</Button></div>
        </form>
    );
}

function SayBack({ r }: { r: MyHomeRow }) {
    const [does, setDoes] = useState<HomeTopic | null>(null);
    const topics = myTopics();
    // After going home nobody listens to it any more. What was said stays to read.
    if (!r.inside && Object.keys(r.said).length === 0) return null;
    return (
        <Card area="centres" title={t`Say it in your own words`} note={t`This is no test. It shows us if we explained it well`}><ul className="grid gap-3">{topicKeys.map((k) => { const s = r.said[k]; return (s || r.inside) && (
            <li key={k} className="rounded-2xl bg-k-tint p-3.5"><p className="flex items-center gap-2.5 font-head text-lg font-bold">{s?.right ? <Check size={24} aria-hidden className="shrink-0 text-good" /> : <Ear size={24} aria-hidden className="shrink-0 text-k" />}{topics[k].title}</p>
                {s && <p className="mt-1.5 break-words">"{s.words}"</p>}{s && <p className="mt-1 font-semibold">{s.right ? t`${s.heard!} has heard it. It is clear.` : s.right === null ? t`Somebody of the hospital talks with you about it.` : t`Somebody explains it to you once more. We did not say it well enough.`}</p>}
                {r.inside && (does === k ? <Say r={r} topic={k} onDone={() => setDoes(null)} /> : <Button quiet className={`${small} mt-2.5`} aria-label={s ? t`Say it again: ${topics[k].title}` : t`Say it: ${topics[k].title}`} onClick={() => setDoes(k)}>{s ? t`Say it again` : t`Say it`}</Button>)}</li>); })}</ul></Card>
    );
}

function Ask({ r }: { r: MyHomeRow }) {
    const form = useForm({ key: newKey(), words: '' });
    return (
        <Card area="control" title={t`Your questions`} note={r.mayAsk && r.asksUntil ? t`The hospital answers here until ${shortDay(r.asksUntil)}` : undefined}>
            {r.mayAsk ? <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(path(r, 'ask'), { preserveScroll: true, onSuccess: (p) => { if (taken(p)) form.setData({ key: newKey(), words: '' }); } }); }}><p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>{t`Do you feel worse, or do you see a warning sign?`}</b> {t`Do not write here. Call.`}</p><Field label={t`Your question`} unit={t`you can speak it with the microphone of your keyboard`} htmlFor="home-question" error={form.errors.words}><textarea id="home-question" rows={2} maxLength={400} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field><Button type="submit" quiet icon={MessageCircleQuestion} className="min-h-14 justify-self-start max-sm:w-full" disabled={form.processing}>{t`Ask the hospital`}</Button></form> : <p className="text-lg">{t`Please call. The number stands on this page.`}</p>}
            {r.asks.length > 0 && <ul className="mt-4 grid gap-2.5">{r.asks.map((a) => <li key={a.id} className="grid gap-2 rounded-2xl border-[1.5px] border-line p-3.5"><p className="font-head text-lg font-bold break-words">{a.words}</p>{a.reply ? <div className="rounded-2xl bg-k-tint p-3.5"><p className="break-words">{a.reply.words ?? t`You talked about it.`}</p><p className="text-mute">{a.reply.by}, {clock(a.reply.at)}</p></div> : <p className="text-mute">{t`The hospital has not answered yet.`}</p>}</li>)}</ul>}
        </Card>
    );
}

function One({ r }: { r: MyHomeRow }) {
    const mine = spoken();
    const [lang, setLang] = useState(r.langs.some((l) => l.key === mine) ? mine : 'en');
    const [big, setBig] = useState(false);
    const [busy, setBusy] = useState(false);
    const aloud = useAloud(lang);
    const x = r.texts[lang] ?? r.texts.en!;
    const next = of(r, 'next').filter((l) => l.day).sort((a, b) => `${a.day}${a.time ?? ''}`.localeCompare(`${b.day}${b.time ?? ''}`))[0];
    const clear = topicKeys.filter((k) => r.said[k]?.right).length;
    const m = r.medicines;
    const part = (k: HomeKind, area: 'money' | 'centres' | 'support' | 'control') => of(r, k).length > 0 && <Card area={area} title={x[`title.${k}`]}><Lines lines={of(r, k)} x={x} lang={lang} big={big} /></Card>;
    return (
        <>
            {r.after && <HowAreYou a={r.after} path={path(r, '').slice(0, -1)} numbers={[...r.emergency, ...of(r, 'contact').map((c) => ({ title: x[c.key]!, number: c.phone! }))]} />}
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{r.inside ? t`${r.who} goes home soon` : t`${r.who} is at home`}</h2><p className="mt-1.5 text-lg break-words">{t`Written by ${r.centre} for you. Signed by ${r.signed.by}, ${shortDay(r.signed.at.slice(0, 10))}.`}</p>
                <div className="mt-4 flex flex-wrap gap-2.5 print:hidden">{aloud.can && <Button icon={aloud.on ? CircleStop : Volume2} className="min-h-14 max-sm:w-full" onClick={() => (aloud.on ? aloud.stop() : aloud.read(homeAloud(r.lines, x)))}>{aloud.on ? t`Stop` : t`Read it to me`}</Button>}<Button quiet icon={AArrowUp} aria-pressed={big} className="max-sm:flex-1" onClick={() => setBig(!big)}>{big ? t`Smaller letters` : t`Bigger letters`}</Button><Button quiet icon={Printer} className="max-sm:flex-1" onClick={() => window.print()}>{t`Print`}</Button></div></section>
            {r.langs.length > 1 && <div className="mt-4"><Chips label={t`In which language do you want to read it?`} options={r.langs.map((l) => [l.key, l.title])} value={lang} onPick={setLang} /></div>}
            <Signs r={r} x={x} lang={lang} big={big} />
            <Tiles tiles={[{ area: 'money', icon: House, value: String(of(r, 'home').length), label: t`Things to do at home` }, { area: 'control', icon: PillIcon, value: m ? String(m.lines.filter((l) => l.state !== 'stopped').length) : t`Ask`, label: t`Medicines to take` }, { area: 'centres', icon: CalendarDays, value: next ? shortDay(next.day!) : t`None`, label: t`Next visit`, note: next?.time ?? undefined }, { area: 'support', icon: Ear, value: t`${clear} of ${topicKeys.length}`, label: t`Clear, in your words` }]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <div className="grid min-w-0 gap-4">{part('home', 'money')}
                    <Card area="control" title={t`Your medicines`}>{!m ? <p className="text-lg"><b>{t`There is no list yet.`}</b> {r.inside ? t`Ask before you go which medicines you take at home.` : t`Call the hospital and ask which medicines you take.`}</p> : <>{m.old && <p className="mb-3 rounded-2xl bg-[#fff1cf] p-3.5"><b>{t`The ward has changed something since.`}</b> {t`Ask your nurse which list counts now.`}</p>}<ul className={`grid gap-2.5 ${big ? 'text-3xl leading-snug' : 'text-xl'}`}>{m.lines.map((l, i) => <li key={i} className="border-b border-line pb-2.5 break-words last:border-0"><b>{l.name}</b><span className="block">{l.state === 'stopped' ? lineWords('stopped') : l.how}</span><span className="block text-lg text-mute">{l.for}</span></li>)}</ul></>}</Card>
                    {part('next', 'centres')}
                    {r.read ? <p className="flex items-center gap-2 font-semibold"><Check size={22} aria-hidden className="text-good" />{t`You have read it. Language: ${r.read}`}</p> : <Button icon={Check} className="min-h-14 w-full print:hidden" disabled={busy} onClick={() => router.post(path(r, 'read'), { lang, key: newKey() }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>{t`I have read it`}</Button>}</div>
                <div className="grid min-w-0 gap-4 print:hidden">{r.after && <MyReport a={r.after} path={path(r, '').slice(0, -1)} />}{r.after && <MyThings a={r.after} />}<SayBack r={r} /><Ask r={r} />{part('why', 'support')}{part('done', 'control')}</div>
            </div>
        </>
    );
}

/** Going home: which signs mean help, what to do, and whom to call. It stays here afterwards. */
export default function GoingHome({ page: { rows } }: { page: MyHomePage }) {
    const [at, setAt] = useState(rows[0]?.id ?? '');
    const r = rows.find((x) => x.id === at) ?? rows[0];
    return (
        <MyShell at="visits" title={t`Going home`} under={t`Your page for home`}>
            {rows.length > 1 && <div className="mb-4 flex flex-wrap gap-2 print:hidden" role="group" aria-label={t`Which one?`}>{rows.map((x) => <Button key={x.id} quiet={x.id !== r?.id} aria-pressed={x.id === r?.id} onClick={() => setAt(x.id)}>{x.who}, {shortDay(x.signed.at.slice(0, 10))}</Button>)}</div>}
            {r ? <One key={r.id} r={r} /> : <Card title={t`There is no page yet`}><p>{t`When you go home from a hospital, you read here what to do, which signs mean help, and whom to call. For that you need a code from the hospital once.`}</p></Card>}
        </MyShell>
    );
}
