import { closedWords, dueTime, lineOrder, openSlot, type GiveKind, type GiveLine, type GiveSheet } from '@bwm/domain/medicine-round';
import { allergyText } from '@bwm/domain/hospital-day';
import { orderWords } from '@bwm/domain/stay-medicines';
import { scanSays } from '@bwm/domain/ward-scan';
import { router } from '@inertiajs/react';
import { ArrowLeft, CircleCheck, Clock4, Eye, OctagonX, PhoneCall, Printer, Syringe, Users } from 'lucide-react';
import { useState } from 'react';
import { at } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { GiveForm, GivenRow, ReadyCard, SlotPill, type Scanned } from '@/kit/giving';
import { day } from '@/kit/money';
import { NextGive } from '@/kit/nextperson';
import type { CentreFrame } from '@/kit/page';
import { ScanCard, ScanField, useScan } from '@/kit/scan';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

/** At the bed: the band, the box, then what happened. */
export default function GiveMedicines({ sheet: s, ...frame }: CentreFrame & { sheet: GiveSheet }) {
    const [scan, setScan] = useState<Scanned>({ band: null, box: null, thing: null });
    const [does, setDoes] = useState<{ id: string; start: GiveKind } | null>(null);
    const [all, setAll] = useState(false);
    const scans = s.scans && !!frame.can.wardScan && s.can.give && s.open;
    const { last, error, busy, send, clear } = useScan({ stay: s.id }, (x, key) => {
        if (x.result === 'patient') setScan({ band: key, box: null, thing: null });
        else if (x.thing) {
            const line = x.lines.map((l) => s.lines.find((m) => m.id === l.id)).find((l) => l !== undefined);
            const fits = (x.result === 'fits' || x.result === 'allergy') && line !== undefined;
            setScan((o) => ({ ...o, box: fits ? key : null, thing: fits ? { id: x.thing!.id, batch: x.thing!.batch } : null }));
            setDoes(fits ? { id: line.id, start: 'given' } : null);
        }
    });
    const line = s.lines.find((l) => l.id === does?.id);
    const start = (l: GiveLine, how: GiveKind) => { setScan((o) => ({ ...o, box: null, thing: null })); clear(); setDoes({ id: l.id, start: how }); window.scrollTo(0, 0); };
    const done = () => { setDoes(null); setScan((o) => ({ ...o, box: null, thing: null })); clear(); };
    const now = s.lines.flatMap((l) => l.slots.filter(openSlot));
    const lines = lineOrder(s.lines);
    // What somebody can still do at this bed now. What a question holds back does not keep anybody here.
    const here = s.lines.filter((l) => !l.closed && l.slots.some(openSlot)).length + s.ready.filter((g) => !g.mine || g.second).length;
    const shown = all ? s.gives : s.gives.slice(0, 10);
    const card = (l: GiveLine) => {
        const waits = s.ready.some((g) => g.title === `${l.name} ${l.strength}`.trim());
        return (
            <li key={l.id} className={`grid gap-2.5 rounded-2xl border-2 p-3.5 ${l.closed || l.inTheWay.includes('allergy') ? 'border-bad bg-[#fff5f6]' : l.slots.some(openSlot) ? 'border-k' : 'border-line'}`}>
                <div><h3 className="text-xl break-words">{l.name} {l.strength}</h3><p className="break-words">{orderWords(l)}</p>{l.words && <p className="break-words">{l.words}</p>}</div>
                {l.closed && <p className="font-semibold text-bad"><OctagonX size={20} aria-hidden className="mr-1.5 inline align-[-4px]" />{closedWords[l.closed].title}. {closedWords[l.closed].text}</p>}
                {l.inTheWay.length > 0 && <p className="flex flex-wrap gap-1.5">{l.inTheWay.map((w) => <Pill key={w} area="store">{w === 'allergy' ? 'Same word in the allergies' : 'Nothing by mouth'}</Pill>)}</p>}
                {l.slots.length > 0 && <p className="flex flex-wrap gap-1.5">{l.slots.map((x) => <SlotPill key={x.due} s={x} now={s.at} />)}</p>}
                {l.need && <p className="rounded-2xl bg-k-tint p-3"><b>{l.need.next ? `Possible again at ${dueTime(l.need.next.replace(' ', 'T'), s.at)}` : 'Possible now'}</b>, as the doctor signed it. Given {l.need.given} {l.need.most !== null && `of ${l.need.most}`} in 24 hours.</p>}
                <p className="text-mute">{l.last ? `Last given ${at(l.last.at)}, ${l.last.by}` : 'Not given yet, as far as it is written here'}{l.two && '. Needs a second person'}</p>
                {s.can.give && s.open && !waits && (l.need !== null || l.slots.some((x) => openSlot(x) || x.state === 'soon')) && <div className="flex flex-wrap gap-2.5 max-sm:*:w-full">{!l.closed && !l.need?.next && <Button quiet={!l.slots.some(openSlot)} icon={Syringe} className={small} aria-label={`Give ${l.name} ${l.strength}`} onClick={() => start(l, 'given')}>Give</Button>}<Button quiet className={small} aria-label={`Refused or not given: ${l.name} ${l.strength}`} onClick={() => start(l, l.need ? 'refused' : 'not')}>Refused or not given</Button></div>}
            </li>
        );
    };
    return (
        <CentreShell at="beds" title="Give medicines" frame={frame}>
            {s.next && !line && here === 0 && <NextGive n={s.next} main />}
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/beds/medicine-round')}>Medicine round</Button>{frame.can.wardShift && frame.new.includes('ward-round') && s.open && <Button quiet icon={PhoneCall} onClick={() => router.visit(`/centre/stays/${s.id}/chart?call=1`)}>Call a doctor</Button>}{s.open && <Button quiet icon={Printer} onClick={() => router.visit(`/centre/stays/${s.id}/give/paper`)}>Paper without network</Button>}</div>
            <section className="hero rounded-3xl p-5 lg:p-7"><div className="flex flex-wrap items-start justify-between gap-3"><div className="min-w-0"><h2 className="text-3xl break-words">{s.patient.name}</h2><p className="mt-1">Born {day(s.patient.birthDate)}, {s.patient.age} years old, file {s.patient.number}</p><p className="mt-1 font-head text-xl font-bold">{s.place ?? (s.open ? 'No bed' : 'This stay is over')}</p></div>{scan.band && <Pill area="money" icon={CircleCheck}>Band scanned</Pill>}</div>
                <p className="mt-3 rounded-2xl bg-[#fff1cf] p-3.5 break-words"><b>Allergies:</b> {allergyText(s.allergies)}{s.allergies.length === 0 && '. Ask the patient.'}</p>
                {s.nothing && <p className="mt-3 rounded-2xl border-2 border-bad bg-white p-3.5 break-words"><b className="text-bad">Nothing by mouth.</b> {s.nothing.words}</p>}</section>
            {scans && <div className="mt-4 grid gap-4"><div aria-live="polite" className="empty:hidden">{last && (scanSays(last.result).look === 'stop' || !line) && <ScanCard s={last} name={s.patient.name} />}</div>
                <Card area="support" title={scan.band ? 'Now the box' : 'First the band'} note={scan.band ? 'It opens the line that fits' : 'At the wrist, never a copy from a door'}><ScanField id="give-scan" label={scan.band ? 'Code of the box' : 'Code of the band'} hint="or type the numbers" error={error} busy={busy} onCode={(c) => void send(c)} /></Card></div>}
            {line && does && <Card area="centres" title={scan.box ? 'This box fits this line' : 'Write it down'} note="Look at the patient, the amount and the time yourself" className="mt-4"><GiveForm key={`${line.id}${does.start}${scan.box}`} s={s} l={line} scan={scan} start={does.start} onDone={done} /></Card>}
            {s.ready.length > 0 && <Card area="control" title="Prepared" note="Not given yet" className="mt-4"><ul className="grid gap-3 lg:grid-cols-2">{s.ready.map((g) => <ReadyCard key={g.id} g={g} stay={s.id} title={g.title} text={`${g.amount ?? g.how}${g.due ? `, for ${dueTime(g.due.replace(' ', 'T'), s.at)}` : ''}`} />)}</ul></Card>}
            <Tiles tiles={[{ area: 'day', icon: Clock4, value: String(now.length + s.loose.length), label: 'To give now' }, { area: 'control', icon: Users, value: String(s.lines.filter((l) => l.two).length), label: 'Need two people' }, { area: 'money', icon: CircleCheck, value: String(s.gives.filter((g) => g.kind === 'given' && !g.undone && g.at.slice(0, 10) === s.at.slice(0, 10)).length), label: 'Given today' }, { area: 'support', icon: Eye, value: String(s.old), label: 'Nothing written', note: 'Older than a day, last 3 days' }]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="centres" title="Signed medicines" note="What is open comes first">{lines.length === 0 ? <p>No signed medicine stands here.</p> : <ul className="grid gap-3">{lines.map(card)}</ul>}
                    {s.loose.length > 0 && <div className="mt-4 rounded-2xl bg-[#fff1cf] p-3.5"><p className="font-semibold">Stopped or changed since, and nobody wrote if it was given:</p><ul className="mt-1 list-disc pl-5">{s.loose.map((x) => <li key={`${x.medicine}${x.due}`} className="break-words">{x.title}, {dueTime(x.due, s.at)}</li>)}</ul></div>}</Card>
                <Card area="money" title="What stands written" note="A mistake is taken back, never wiped out">{s.gives.length === 0 ? <p>Nothing yet.</p> : <ul className="grid gap-3">{shown.map((g) => <GivenRow key={g.id} g={g} stay={s.id} may={s.can.give} />)}</ul>}{s.gives.length > 10 && !all && <Button quiet className="mt-3" onClick={() => setAll(true)}>Show all {s.gives.length}</Button>}</Card>
            </div>
            {s.next && !line && here > 0 && <NextGive n={s.next} main={false} />}
            <p className="mt-4 text-mute">The page compares with what a doctor signed. It does not know how the patient is. This is not the register for Schedule 5 and 6.</p>
        </CentreShell>
    );
}
