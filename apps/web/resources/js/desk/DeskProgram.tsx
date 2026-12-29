import { cashWaiting, deskQueue, deskRows, deskRules, type DeskRow, type Tap } from '@bwm/domain/desk';
import { CalendarPlus, ClipboardList, Clock, DoorOpen, ListPlus, Lock, RotateCcw, Send, Wallet, Wifi, WifiOff } from 'lucide-react';
import { useEffect, useMemo, useState, type FormEvent, type ReactNode } from 'react';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { MiniFlower } from '@/kit/Flower';
import { money } from '@/kit/money';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Notice, Pill, type Message } from '@/kit/ui';
import { UrgentPill } from '@/kit/Urgent';
import { owner as ownerOf, owners, packOf, saveOwner, sheetsOf, tidy, usesDesk, waitingOf, type Owner } from './box';
import { openSafe } from './lock';
import { CashForm, CashNote, clock, Receipt, setZone, small, Stuck, Waits, WalkInForm, WishForm } from './parts';
import { useDesk, type Line } from './useDesk';
import { WardDesk } from './WardDesk';

const IDLE = 15 * 60_000;

function Page({ children }: { children: ReactNode }) {
    return <main data-area="support" className="mx-auto grid min-h-dvh w-full max-w-xl content-center gap-4 p-4">{children}</main>;
}

/** Who is it, and the own code. */
function Door({ list, onOpen }: { list: { o: Owner; waits: number; pack: boolean }[]; onOpen: (o: Owner, key: CryptoKey) => void }) {
    const [id, setId] = useState(list.length === 1 ? list[0]!.o.id : '');
    const [code, setCode] = useState('');
    const [state, setState] = useState<'' | 'busy' | string>('');
    const chosen = list.find((l) => l.o.id === id);
    const open = async (e: FormEvent) => {
        e.preventDefault();
        const o = id ? await ownerOf(id) : undefined;
        if (!o) { setState('Choose who you are.'); return; }
        const left = Math.ceil((o.wait - Date.now()) / 1000);
        // A clock that was turned back does not lock anybody out for days.
        if (left > 0 && left <= 900) { setState(`Too many tries. Wait ${left} seconds.`); return; }
        setState('busy');
        const key = await openSafe(o.safe, code);
        if (key) { await saveOwner({ ...(await ownerOf(o.id))!, tries: 0, wait: 0 }); onOpen((await ownerOf(o.id))!, key); return; }
        const tries = o.tries + 1;
        await saveOwner({ ...o, tries, wait: tries >= deskRules.tries ? Date.now() + Math.min(900, 30 * 2 ** (tries - deskRules.tries)) * 1000 : 0 });
        setCode('');
        setState('This is not your code. Capital letters count.');
    };
    return (
        <Page>
            <div className="text-center"><div className="mx-auto w-16"><MiniFlower /></div><h1 className="mt-3 text-4xl">{list.every((l) => !usesDesk(l.o)) ? 'The wards without internet' : 'The desk without internet'}</h1><p className="mt-2 text-lg">{list.every((l) => !usesDesk(l.o)) ? 'The lists of your wards are locked on this computer.' : 'Your work of today is locked on this computer.'}</p></div>
            <Card>
                <form noValidate className="grid gap-4" onSubmit={(e) => void open(e)}>
                    <fieldset><legend className="mb-2 font-semibold">Who are you?</legend><div className="grid gap-2">{list.map(({ o, waits }) => <button key={o.id} type="button" aria-pressed={id === o.id} onClick={() => { setId(o.id); setState(''); }} className={`flex min-h-14 items-center gap-3 rounded-2xl border-2 p-3 text-left ${id === o.id ? 'border-k bg-k-tint' : 'border-line'}`}><span className="min-w-0 flex-1"><b className="block font-head text-lg break-words">{o.name}</b><span className="break-words text-mute">{o.centre}</span></span>{waits > 0 && <Pill area="day" icon={Send}>{waits} to send</Pill>}</button>)}</div></fieldset>
                    <Field label="Your code" htmlFor="code"><input id="code" type="password" autoComplete="off" value={code} onChange={(e) => { setCode(e.target.value); if (state !== 'busy') setState(''); }} /></Field>
                    {state && state !== 'busy' && <p role="alert" className="font-semibold text-bad">{state}</p>}
                    <Button type="submit" icon={DoorOpen} className="min-h-14" disabled={state === 'busy' || !code}>{state === 'busy' ? 'One moment' : 'Open'}</Button>
                </form>
                {chosen && !chosen.pack && <p className="mt-4 rounded-2xl bg-k-tint p-3.5">{usesDesk(chosen.o) ? 'The list of today is not here: the day is over, or you signed out.' : 'No list of a ward is here: it was too old, or you signed out.'} {chosen.waits > 0 ? 'What waits can still be sent.' : 'Sign in with internet once, and it comes by itself.'}</p>}
            </Card>
            <p className="text-center text-mute">Lost your code? With internet, open the page Without internet or Without network, and take it off this computer.</p>
        </Page>
    );
}

const lines: Record<Line, [string, 'money' | 'day' | 'store' | 'control', boolean]> = { looking: ['Looking for internet', 'control', false], ok: ['Internet is there', 'money', true], gone: ['No internet', 'day', false], sign: ['Sign in to send', 'store', false], closed: ['Not allowed any more', 'store', false] };

function Row({ r, onArrive, onIn, onDone, onGone, onCash }: { r: DeskRow; onArrive?: () => void; onIn?: () => void; onDone?: () => void; onGone?: () => void; onCash?: () => void }) {
    return (
        <li className="rounded-2xl border-[1.5px] border-line p-3" aria-label={r.patient}>
            <div className="flex items-start gap-3">
                <span className="num grid min-h-12 min-w-14 shrink-0 place-items-center rounded-2xl bg-k-tint px-2 text-lg text-k-ink">{r.state === 'booked' || !r.label ? r.at || 'Now' : r.label}</span>
                <span className="min-w-0 flex-1"><span className="flex flex-wrap items-center gap-x-2.5 gap-y-1"><b className="font-head text-lg break-words">{r.patient}</b><UrgentPill urgency={r.urgency} />{r.waits && <Pill area="day" icon={Send}>To send</Pill>}</span><span className="block break-words text-mute">{r.note}. {r.person}, {r.service}{r.came && r.state !== 'booked' && `. Here since ${clock(r.came)}`}</span></span>
            </div>
            {(onArrive || onIn || onDone || onCash) && <div className="mt-2.5 flex flex-wrap gap-2 max-sm:*:flex-auto">
                {onArrive && <Button className={small} aria-label={`${r.patient} has arrived`} onClick={onArrive}>Has arrived</Button>}
                {onIn && <Button className={small} aria-label={`${r.patient} goes in`} onClick={onIn}>Goes in</Button>}
                {onDone && <Button className={small} aria-label={`The visit of ${r.patient} is done`} onClick={onDone}>Done</Button>}
                {onCash && <Button quiet className={small} aria-label={`Cash from ${r.patient}`} onClick={onCash}>Cash</Button>}
                {onGone && <Button quiet className={small} aria-label={`${r.patient} did not come`} onClick={onGone}>Did not come</Button>}
            </div>}
        </li>
    );
}

function Desk({ me, code, onLock, onWards }: { me: Owner; code: CryptoKey; onLock: () => void; onWards?: () => void }) {
    const d = useDesk(me, code);
    const [form, setForm] = useState<{ what: 'walkin' | 'wish' | 'cash'; row: DeskRow | null } | null>(null);
    const [paper, setPaper] = useState<Extract<Tap, { kind: 'cash' }> | null>(null);
    const [note, setNote] = useState<Message | null>(null);
    const [find, setFind] = useState('');
    const pack = d.pack;
    if (pack) setZone(pack.zone);
    const rows = useMemo(() => (pack ? deskRows(pack, d.kept) : []), [pack, d.kept]);
    const names = useMemo(() => new Map([...rows.map((r): [string, string] => [r.id, r.patient]), ...d.kept.flatMap((k): [string, string][] => (k.tap.kind === 'walkin' ? [[k.tap.key, `${k.tap.who.first} ${k.tap.who.last}`]] : []))]), [rows, d.kept]);
    const waits = d.kept.filter((k) => !k.answer);
    const stuck = d.kept.filter((k) => k.answer && k.answer.state !== 'done');
    const queue = deskQueue(rows);
    const like = (r: DeskRow) => !find.trim() || `${r.patient} ${r.note}`.toLowerCase().includes(find.trim().toLowerCase());
    const booked = rows.filter((r) => r.state === 'booked' && !r.online);
    const inside = rows.filter((r) => r.state === 'inside');
    const done = rows.filter((r) => r.state === 'done');
    const paid = new Set(d.kept.flatMap((k) => (k.tap.kind === 'cash' && k.tap.on ? [k.tap.on] : [])));
    const cash = (r: DeskRow) => (pack?.cash && !r.billed && !paid.has(r.id) ? () => { setForm({ what: 'cash', row: r }); window.scrollTo(0, 0); } : undefined);
    const say = (title: string, text: string) => { setNote({ kind: 'done', title, text }); window.scrollTo({ top: 0 }); };
    const save = async (t: Parameters<typeof d.tap>[0]) => {
        const made = await d.tap(t);
        if (!made) return;
        setForm(null);
        if (made.kind === 'walkin') say(`Number ${made.label}`, 'Tell the patient this number, or write it on paper.');
        if (made.kind === 'wish') say('Written down', 'You find it on the waiting list of the diary when the internet is back.');
        if (made.kind === 'cash') { say(`Paper ${made.paper}`, 'The cash is written down. The bill follows.'); setPaper(made); }
    };
    if (!d.ready) return <Page><p className="text-center text-xl">One moment</p></Page>;
    if (paper && pack) return <Receipt tap={paper} pack={pack} onBack={() => setPaper(null)} />;
    const [word, area, there] = lines[d.line];
    const hours = pack ? Array.from({ length: 11 }, (_, i) => `${String(7 + i).padStart(2, '0')}`) : [];
    const per = (list: (string | null)[]) => hours.map((h) => list.filter((t) => t?.slice(0, 2) === h).length);
    const series = [{ name: 'Booked', values: per(rows.map((r) => r.at || null)) }];
    const total = waits.length + stuck.length;
    return (
        <main data-area="support" className="mx-auto w-full max-w-[82rem] p-4 pb-16 lg:p-8">
            <header className="mb-4 flex flex-wrap items-center gap-3">
                <h1 className="min-w-48 flex-1 text-[1.65rem] lg:text-[2rem]"><span className="block font-sans text-base font-normal break-words text-mute">{me.centre}, {me.name}</span>The desk</h1>
                <span role="status"><Pill area={area} icon={there ? Wifi : WifiOff}>{word}</Pill></span>
                {onWards && <Button quiet className={small} onClick={onWards}>Lists of the wards</Button>}<Button quiet icon={Lock} className={small} onClick={onLock}>Lock</Button>
            </header>
            <Notice message={note} />
            {d.full && <Notice message={{ kind: 'failed', title: 'This was not kept', text: 'This browser has no more room, or too much waits. Write it on paper.' }} />}
            {(d.line === 'sign' || d.line === 'closed') && <section role="alert" className="mb-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#fff1cf] p-4"><div className="min-w-48 flex-1"><p className="font-head text-lg font-bold">{d.line === 'sign' ? 'The internet is back. Sign in once' : 'The centre does not take this from you any more'}</p><p>{d.told} {total > 0 && 'What waits stays here, locked.'}</p></div>{d.line === 'sign' && <Button onClick={() => window.location.assign('/centre/desk')}>Sign in</Button>}</section>}
            {form && pack ? (form.what === 'walkin' ? <WalkInForm pack={pack} onBack={() => setForm(null)} onSave={(t) => void save(t)} /> : form.what === 'wish' ? <WishForm pack={pack} onBack={() => setForm(null)} onSave={(t) => void save(t)} /> : <CashForm pack={pack} row={form.row} onBack={() => setForm(null)} onSave={(t) => void save(t)} />) : <>
                <section className="hero grid gap-4 rounded-3xl p-5 lg:p-7">
                    <div><h2 className="text-3xl lg:text-4xl">{stuck.length ? (stuck.length === 1 ? 'One thing needs you' : `${stuck.length} things need you`) : queue[0] ? `Next: ${queue[0].patient}` : there ? 'Everything is sent' : 'Go on here'}</h2><p className="mt-1 text-lg">{there ? (total === 0 ? 'You can go back to the program.' : 'Look at what is left below.') : total === 0 ? 'What you tap is kept here and sent by itself later.' : `${total} ${total === 1 ? 'thing waits' : 'things wait'}. Do not clear this browser.`}</p></div>
                    <div className="flex flex-wrap gap-2.5 max-sm:*:w-full">{pack && <><Button icon={ListPlus} className="min-h-14" onClick={() => setForm({ what: 'walkin', row: null })}>Somebody without appointment</Button>{pack.cash && <Button quiet icon={Wallet} className="min-h-14" onClick={() => setForm({ what: 'cash', row: null })}>Cash</Button>}<Button quiet icon={CalendarPlus} className="min-h-14" onClick={() => setForm({ what: 'wish', row: null })}>Wants an appointment</Button></>}{there && total === 0 && <Button quiet className="min-h-14" onClick={() => window.location.assign('/centre/queue')}>Back to the program</Button>}</div>
                </section>
                {!pack && <p className="mt-4 rounded-3xl bg-[#fff1cf] p-4 text-lg"><b>The list of today is not here.</b> The day is over, or you signed out. {there ? '' : 'Write on paper until the internet is back.'}</p>}
                {stuck.length > 0 && <Card title="This needs you" note={there ? 'It does not fit any more. You decide' : 'You can answer when the internet is back'} className="mt-4"><ul className="grid gap-3">{stuck.map((k) => <Stuck key={k.tap.key} k={k} names={names} line={there} onAnswer={(c) => void d.answer(k, c)} onHand={(why) => void d.byHand(k, why)} />)}</ul></Card>}
                {pack && <Tiles tiles={[
                    { area: 'control', icon: Clock, value: String(booked.length), label: 'Still expected', note: `Of ${pack.bookings} booked` },
                    { area: 'support', icon: ClipboardList, value: String(queue.length), label: 'Waiting now', note: inside.length ? `${inside.length} inside` : 'Nobody inside' },
                    { area: 'day', icon: Send, value: String(total), label: 'To send', note: stuck.length ? `${stuck.length} need you` : 'By itself' },
                    { area: 'money', icon: Wallet, value: money(cashWaiting([...waits, ...stuck])), label: 'Cash not sent yet', note: 'In the drawer' },
                ]} />}
                {pack && <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                    <Card title="Waiting" note="Urgent first, then who came first">{queue.length === 0 && <p>Nobody.</p>}<ul className="grid gap-2.5" aria-label="Waiting">{queue.map((r) => <Row key={r.id} r={r} onIn={() => void d.tap({ kind: 'inside', on: r.id })} onCash={cash(r)} />)}</ul>
                        {inside.length > 0 && <><h3 className="mt-5 mb-2.5 text-lg">With the doctor</h3><ul className="grid gap-2.5" aria-label="With the doctor">{inside.map((r) => <Row key={r.id} r={r} onDone={() => void d.tap({ kind: 'done', on: r.id })} onCash={cash(r)} />)}</ul></>}
                        {done.length > 0 && <details className="mt-5"><summary className="flex min-h-11 cursor-pointer items-center text-lg font-semibold">Done today ({done.length})</summary><ul className="mt-2 grid gap-2.5" aria-label="Done today">{done.map((r) => <Row key={r.id} r={r} onCash={cash(r)} />)}</ul></details>}
                    </Card>
                    <Card title="Still expected" note={`As the program knew it at ${clock(pack.now)}`}><div className="mb-3"><Field label="Find a name or file number" htmlFor="find"><input id="find" autoComplete="off" value={find} onChange={(e) => setFind(e.target.value)} /></Field></div>{booked.filter(like).length === 0 && <p>Nobody {find.trim() ? 'with this name. Is the person not booked? Use the button above' : 'any more'}.</p>}<ul className="grid gap-2.5" aria-label="Still expected">{booked.filter(like).map((r) => <Row key={r.id} r={r} onArrive={() => void d.tap({ kind: 'arrive', on: r.id })} onGone={r.at < clock(new Date(d.now()).toISOString()) ? () => void d.tap({ kind: 'gone', on: r.id }) : undefined} />)}</ul></Card>
                </div>}
                <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                    <Card title="To send" note={there ? 'It goes by itself' : 'It goes by itself when the internet is back'} action={<Button quiet icon={RotateCcw} className={small} onClick={() => void d.again()}>Try now</Button>}><Waits list={waits} names={names} onBack={(k) => void d.takeBack(k)} /><CashNote list={[...waits, ...stuck]} /></Card>
                    {pack && <ChartCard title="Appointments today" note="Per hour" first="Hour" labels={hours} series={series}><ColumnChart label="Appointments per hour" labels={hours} series={series} /></ChartCard>}
                </div>
            </>}
        </main>
    );
}

export function DeskProgram() {
    const [list, setList] = useState<{ o: Owner; waits: number; pack: boolean }[] | null>(null);
    const [open, setOpen] = useState<{ o: Owner; key: CryptoKey; wards: boolean } | null>(null);
    useEffect(() => {
        if (open) return;
        void (async () => {
            await tidy();
            setList(await Promise.all((await owners()).map(async (o) => ({ o, waits: await waitingOf(o.id), pack: !!(usesDesk(o) ? await packOf(o.id) : await sheetsOf(o.id)) }))));
        })().catch(() => setList([]));
    }, [open]);
    // Nobody at the desk for a while: it locks itself.
    useEffect(() => {
        if (!open) return;
        let last = Date.now();
        const moved = () => { last = Date.now(); };
        const timer = setInterval(() => { if (Date.now() - last > IDLE) setOpen(null); }, 10_000);
        const kinds = ['pointerdown', 'keydown'] as const;
        kinds.forEach((k) => window.addEventListener(k, moved));
        return () => { clearInterval(timer); kinds.forEach((k) => window.removeEventListener(k, moved)); };
    }, [open]);
    if (open?.wards) return <WardDesk key={open.o.id} me={open.o} code={open.key} onLock={() => setOpen(null)} onBack={usesDesk(open.o) ? () => setOpen({ ...open, wards: false }) : undefined} />;
    if (open) return <Desk key={open.o.id} me={open.o} code={open.key} onLock={() => setOpen(null)} onWards={open.o.ward ? () => setOpen({ ...open, wards: true }) : undefined} />;
    if (!list) return <Page><p className="text-center text-xl">One moment</p></Page>;
    if (!list.length) return <Page><Card title="This computer is not ready"><p>To work without internet, sign in once while the internet is there. Then open the menu Without internet, or on a ward Beds and Without network, and get this computer ready.</p><Button className="mt-4 min-h-14 w-full" onClick={() => window.location.assign('/centre/desk')}>Sign in</Button></Card></Page>;
    return <Door list={list} onOpen={(o, key) => setOpen({ o, key, wards: !usesDesk(o) })} />;
}
