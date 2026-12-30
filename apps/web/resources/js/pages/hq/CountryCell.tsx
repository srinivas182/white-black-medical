import { cellHero, flows, flowSays, holds, packNew, packSays, placeName, placeRules, type CountryCellPage, type PlaceFlow, type PlaceLine, type PlaceRule } from '@bwm/domain/country-cell';
import { router } from '@inertiajs/react';
import { ArrowLeft, Check, CircleCheck, CircleDashed, Download, ListChecks, MapPin, Server, UserRoundCheck } from 'lucide-react';
import { useState } from 'react';
import { BarList } from '@/kit/charts';
import { Few } from '@/kit/few';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { day } from '@/kit/money';
import { Chips, small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

type P = CountryCellPage;
const lock = (setBusy: (b: boolean) => void) => ({ preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });

function Waits({ l, path, about, words }: { l: PlaceLine; path: string; about: string; words: string }) {
    const [busy, setBusy] = useState(false);
    return (
        <div className="mt-2 rounded-2xl bg-k-tint p-3.5"><p className="break-words"><b>Waits for a second person: {words}</b>. {l.words}. <span className="text-mute">{l.source}. Written by {l.by}</span></p>
            {l.mine && <p className="mt-1">You have written it. Another person has to read the contract or the letter.</p>}
            <div className="mt-2 flex flex-wrap gap-2">{!l.mine && <Button icon={Check} className={small} disabled={busy} aria-label={`I have read it: ${about}`} onClick={() => router.post(`${path}/places/${l.id}/check`, {}, lock(setBusy))}>I have read it</Button>}<Button quiet className={small} disabled={busy} aria-label={`Take out: ${about}`} onClick={() => router.post(`${path}/places/${l.id}/off`, {}, lock(setBusy))}>Take out</Button></div></div>
    );
}

function Rule({ p, path }: { p: P; path: string }) {
    const [writes, setWrites] = useState(false);
    const [answer, setAnswer] = useState<PlaceRule>('stay');
    const { now, waits } = p.rule;
    return (
        <Card area="control" title="What the law says about the place" note="A health lawyer of the country says it. We never guess a law">
            {now ? <p className="break-words"><b className="block font-head text-xl">{placeRules[now.answer as PlaceRule]}</b>{now.words}<span className="block text-mute">{now.source}. Written by {now.by}, checked by {now.checked}</span></p> : !waits && <p>Nobody has written it yet.</p>}
            {waits && <Waits l={waits} path={path} about="What the law says" words={placeRules[waits.answer as PlaceRule]} />}
            {writes ? <div className="mt-3"><Chips label="What does the law say?" options={Object.entries(placeRules) as [PlaceRule, string][]} value={answer} onPick={setAnswer} /><Few path={`${path}/places`} more={{ flow: 'rule', answer }} button="Write it down" onDone={() => setWrites(false)} boxes={[{ key: 'words', label: 'What the lawyer has said', unit: 'in simple words', most: 300 }, { key: 'source', label: 'Which law, or which letter?', most: 300 }]} /></div>
                : !waits && <Button quiet={!!now} className={`${small} mt-3`} onClick={() => setWrites(true)}>{now ? 'It has changed' : 'Write the answer'}</Button>}
        </Card>
    );
}

function Flow({ f, path, code }: { f: PlaceFlow; path: string; code: string }) {
    const [writes, setWrites] = useState(false);
    const [busy, setBusy] = useState(false);
    const about = flows[f.key]!;
    const [words, area] = flowSays[f.state];
    return (
        <li data-testid="flow" className="border-b border-line pb-4 last:border-0 last:pb-0">
            <div className="flex flex-wrap items-center gap-2"><b className="min-w-40 flex-1 font-head text-lg">{about.title}</b><Pill area={area}>{words}</Pill></div>
            <p className="text-mute">{holds[about.holds]}. {about.what}</p>
            {f.now && f.now.answer !== 'none' && <p className="mt-1 break-words"><b>{placeName(f.now.answer)}</b>: {f.now.words} <span className="text-mute">({f.now.source}. Written by {f.now.by}, checked by {f.now.checked})</span></p>}
            {f.waits ? <Waits l={f.waits} path={path} about={about.title} words={placeName(f.waits.answer)} />
                : writes ? <Few path={`${path}/places`} more={{ flow: f.key }} button="Write it down" onDone={() => setWrites(false)} boxes={[{ key: 'answer', label: 'In which country?', unit: 'two letters, or the word many', first: f.now && f.now.answer !== 'none' ? f.now.answer : code, most: 4 }, { key: 'words', label: 'Company and place', most: 300 }, { key: 'source', label: 'Which contract or page says so?', most: 300 }]} />
                    : <div className="mt-2 flex flex-wrap gap-2"><Button quiet className={small} aria-label={`${f.now ? 'Change' : 'Write where'}: ${about.title}`} onClick={() => setWrites(true)}>{f.now ? 'Change' : 'Write where'}</Button>{about.kind && f.state === 'open' && <Button quiet className={small} disabled={busy} aria-label={`We do not use it: ${about.title}`} onClick={() => router.post(`${path}/places`, { flow: f.key, answer: 'none' }, lock(setBusy))}>We do not use it</Button>}</div>}
        </li>
    );
}

function Pack({ p, path }: { p: P; path: string }) {
    const [pick, setPick] = useState('');
    const [busy, setBusy] = useState(false);
    if (p.pack) {
        const many = packNew(p.pack.kinds);
        return (
            <Card area="day" title={`From cell ${p.pack.cell}`} note={`Brought by ${p.pack.by}. Nothing of it counts yet`}>
                {p.pack.kinds.filter((k) => k.rows.length > 0).map((k) => <section key={k.key} className="mb-4"><h3 className="text-lg">{k.title}</h3><ul className="mt-1.5 grid gap-2">{k.rows.map((r, i) => <li key={i} className="border-b border-line pb-2 last:border-0"><div className="flex flex-wrap items-center gap-2"><b className="min-w-0 flex-1 basis-40 break-words">{r.title}</b><Pill area={packSays[r.state][1]}>{packSays[r.state][0]}</Pill></div><p className="break-words whitespace-pre-line text-mute">{r.more}</p></li>)}</ul></section>)}
                {p.pack.mine && <p>You have brought it. Another person compares it.</p>}
                <div className="mt-2 flex flex-wrap gap-2.5">{!p.pack.mine && <Button icon={Check} disabled={busy} onClick={() => router.post(`${path}/packs/${p.pack!.id}/check`, {}, lock(setBusy))}>It is right, take over {many}</Button>}<Button quiet disabled={busy} onClick={() => router.post(`${path}/packs/${p.pack!.id}/off`, {}, lock(setBusy))}>Throw it away</Button></div>
            </Card>
        );
    }
    return (
        <Card area="day" title="What another cell knows" note="Rules, words and days that two people have checked there. No name, no patient">
            {p.last && <p className="mb-3">Last time {p.last.taken} things from {p.last.cell}, {day(p.last.on)}. Brought by {p.last.by}, compared by {p.last.checked}.</p>}
            {p.others.length ? <form className="grid gap-3" onSubmit={(e) => { e.preventDefault(); if (pick) router.post(`${path}/packs`, { cell: pick }, lock(setBusy)); }}><Field label="Which cell?" htmlFor="p-cell"><select id="p-cell" value={pick} onChange={(e) => setPick(e.target.value)}><option value="">Choose</option>{p.others.map((o) => <option key={o.name} value={o.name}>{o.title}{o.same && ' (knows the same)'}</option>)}</select></Field><Button type="submit" icon={Download} className="justify-self-start" disabled={!pick || busy}>Bring it here</Button></form> : <p>This cell hears no other one.</p>}
        </Card>
    );
}

/** The way of a country to its own cell: what is ready, where each kind of data stands, and what the cells know of each other. */
export default function CountryCell({ page: p, ...frame }: HqFrame & { page: P }) {
    const path = `/hq/countries/${p.code}/cell`;
    const hero = cellHero(p);
    const ready = p.steps.filter((s) => s.done).length;
    const many = (state: PlaceFlow['state']) => (p.flows ?? []).filter((f) => f.state === state).length;
    const written = (p.flows ?? []).length - many('open');
    const bars = (Object.keys(flowSays) as PlaceFlow['state'][]).map((s) => ({ name: flowSays[s][0], value: many(s) })).filter((b) => b.value > 0);
    const [first, rest] = [['against', 'open'], ['leaves', 'stays', 'none']].map((of) => (p.flows ?? []).filter((f) => f.waits ? of[0] === 'against' : of.includes(f.state)));
    return (
        <HqShell at="countries" title={`${p.title}: its own cell`} frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/hq/countries/${p.code}`)}>{p.title}</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{hero.title}</h2><p className="mt-1 max-w-[62ch] text-lg">{hero.text}</p></section>
            <Tiles tiles={[
                { area: 'centres', icon: ListChecks, value: `${ready} of ${p.steps.length}`, label: 'Steps ready' }, { area: 'control', icon: UserRoundCheck, value: `${p.checked} of ${p.points}`, label: 'Points checked' },
                { area: 'store', icon: MapPin, value: p.flows ? `${written} of ${p.flows.length}` : 'Not here', label: 'Places of data known', note: p.flows ? undefined : 'Its cell knows it' }, { area: 'money', icon: Server, value: String(p.cells.length), label: p.cells.length === 1 ? 'Cell there' : 'Cells there', note: `You are in ${p.here}` },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <div className="grid min-w-0 gap-4">
                    <Card area="centres" title="The way" note="This page opens nothing"><ol className="grid gap-2.5">{p.steps.map((s) => <li key={s.key} data-testid="way-step" className="flex items-start gap-2.5 border-b border-line pb-2.5 last:border-0">{s.done ? <CircleCheck aria-hidden className="mt-0.5 shrink-0 text-good" /> : <CircleDashed aria-hidden className="mt-0.5 shrink-0 text-bad" />}<span className="min-w-0 break-words"><b>{s.title}</b><span className="sr-only">{s.done ? ', ready' : ', open'}</span><span className="block">{s.words}</span>{!s.done && <span className="block text-mute">{s.todo}</span>}</span></li>)}</ol></Card>
                    <Rule p={p} path={path} />
                    {p.own && <Pack key={p.pack?.id ?? 'none'} p={p} path={path} />}
                    <Card area="money" title="Cells of this country">{p.cells.length ? <ul className="grid gap-3">{p.cells.map((c) => <li key={c.name} className="border-b border-line pb-3 break-words last:border-0"><b className="font-head text-lg">{c.title}</b>{c.own && ' (you are here)'}<span className="block">{c.place || 'Nobody wrote down where it stands'}</span><span className="text-mute">Version {c.version ?? 'not heard'}{c.places !== null && (c.places ? ', places of data known' : ', places of data not known yet')}{!c.own && c.same !== null && p.own && (c.same ? ', knows the same as this one' : ', knows something else than this one')}</span></li>)}</ul> : <p>There is none. Page Cells, Set up a cell, says how.</p>}</Card>
                </div>
                <div className="grid min-w-0 gap-4">
                    {p.flows === null ? <Card area="store" title="Where data stands"><p>Each cell answers for itself. Open this page in the cell of {p.title}, when it lives.</p></Card> : <>
                        <Card area="store" title="Where data stands" note="As written down here"><BarList rows={bars} max={p.flows.length} /></Card>
                        {first!.length > 0 && <Card area="store" title="To do"><ul className="grid gap-4">{first!.map((f) => <Flow key={f.key} f={f} path={path} code={p.code} />)}</ul></Card>}
                        {rest!.length > 0 && <Card area="store" title="Known"><ul className="grid gap-4">{rest!.map((f) => <Flow key={f.key} f={f} path={path} code={p.code} />)}</ul></Card>}
                    </>}
                </div>
            </div>
        </HqShell>
    );
}
