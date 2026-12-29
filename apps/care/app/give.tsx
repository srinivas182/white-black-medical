import { newKey } from '@bwm/domain/bill';
import { allergyText } from '@bwm/domain/hospital-day';
import { closedWords, dueTime, giveSays, givingNeeds, isLateSlot, lineOrder, needWords, nextSlot, openSlot, sinceWords, slotLook, whyNot, whyWords, type GiveKind, type GiveLine, type GiveSheet, type RoundReady, type WhyNot } from '@bwm/domain/medicine-round';
import { orderWords } from '@bwm/domain/stay-medicines';
import { scanSays } from '@bwm/domain/ward-scan';
import { Button, Card, Chips, Field, Panel, Screen, T, useLoad, useSession } from '@bwm/mobile';
import { Check, Eye } from '@bwm/mobile/icons';
import { Scan } from '@bwm/mobile/scan';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';
import { box } from '../follow';
import { day } from '../patient-words';
import { useStep } from '../step';
import { at } from '../ward-call';
import { ScanSays, useWardScan } from '../ward-scan';
import { useRefused, useWork } from '../work';

/** Prepared, and not given yet. Never the same person twice. */
export function Prepared({ g, stay, title, text, onDone }: { g: Pick<RoundReady, 'id' | 'by' | 'mine' | 'at' | 'second'>; stay: string; title: string; text: string; onDone: () => void }) {
    const { place } = useWork();
    const { api } = useSession();
    const { step, told, working, errors, fixed } = useStep();
    const [does, setDoes] = useState<'' | 'done' | 'undo'>('');
    const [words, setWords] = useState('');
    const go = (what: 'second' | 'done' | 'undo', said?: { alone?: string; words?: string }) => void step(() => api.giveStep(place.id, stay, g.id, what, said)).then((r) => { if (r) onDone(); });
    const field = does === 'done' ? 'alone' : 'words';
    return (
        <View style={{ ...box, borderColor: '#2b4acb' }}><T look="head">{title}</T><T>{text}</T><T look="mute">{`Prepared by ${g.by}, ${at(g.at)}`}</T>
            <T look={g.mine || g.second ? 'strong' : undefined}>{g.second ? `${g.second} has looked at it. ${g.mine ? 'You can give it.' : `${g.by} gives it.`}` : g.mine ? 'Wait. A second person has to look first.' : 'Look yourself at the patient, the medicine, the amount and the time. Then tap.'}</T>
            {told && !errors[field] && <T look="strong">{told.text}</T>}
            {!g.mine && !g.second && <Button icon={Eye} label="I have looked at it" about={title} busy={working} onPress={() => go('second')} />}
            {g.mine && g.second && does === '' && <Button icon={Check} label="It was given" about={title} busy={working} onPress={() => go('done')} />}
            {does !== '' ? <><Field label={does === 'done' ? 'Why could nobody look?' : 'Why is it not given?'} maxLength={200} value={words} error={errors[field]} onChangeText={(v) => { setWords(v); fixed(field); }} /><Button label={does === 'done' ? 'It was given' : 'Take it back'} busy={working} onPress={() => go(does, { [field]: words })} /><Button quiet label="Back" onPress={() => setDoes('')} /></>
                : g.mine && <>{!g.second && <Button quiet label="Nobody can come" about={title} onPress={() => setDoes('done')} />}<Button quiet label="Not given after all" about={title} onPress={() => setDoes('undo')} /></>}</View>
    );
}

const kinds: Record<GiveKind, string> = { given: 'Given', refused: 'Refused', not: 'Not given', later: 'Comes later' };
interface Hand { band: string | null; box: string | null; thing: { id: string; batch: string | null } | null }

function Form({ s, l, hand, start, onDone }: { s: GiveSheet; l: GiveLine; hand: Hand; start: GiveKind; onDone: () => void }) {
    const { place } = useWork();
    const { api } = useSession();
    const { step, told, working, errors, fixed } = useStep();
    const [key] = useState(newKey);
    const times = l.slots.filter((x) => openSlot(x) || x.state === 'soon');
    const [due, setDue] = useState(nextSlot(l.slots)?.due ?? '');
    const [kind, setKind] = useState<GiveKind>(l.closed ? 'not' : start);
    const [why, setWhy] = useState<WhyNot | ''>('');
    const [words, setWords] = useState('');
    const [amount, setAmount] = useState('');
    const [other, setOther] = useState(false);
    const [reasons, setReasons] = useState<Record<string, string>>({});
    const [stock, setStock] = useState('');
    const [pieces, setPieces] = useState('');
    const given = kind === 'given';
    const slot = times.find((t) => t.due === due) ?? null;
    const needs = given ? givingNeeds(l, slot, { scans: s.scans, scanned: hand.band !== null && hand.box !== null, after: false }, s.rule) : [];
    const from = given && hand.thing ? s.cupboards.flatMap((c) => c.stock.filter((x) => x.item === hand.thing?.id && x.count > 0 && (hand.thing.batch === null || x.batch === hand.thing.batch)).map((x) => ({ c, x }))) : [];
    const out = from.find((f) => `${f.c.id}/${f.x.id}` === stock);
    const send = () => void step(() => api.give(place.id, s.id, { medicine: l.id, due: l.need ? null : due, kind, why: kind === 'not' ? why || null : null, words: words || undefined, amount: given && other ? amount : undefined, reasons: Object.fromEntries(needs.map((n) => [n, reasons[n] ?? ''])), band: hand.band, box: hand.box, cupboard: out?.c.id ?? null, stock: out?.x.id ?? null, pieces: out ? pieces : null, key })).then((r) => { if (r) onDone(); });
    return (
        <Card title={`${l.name} ${l.strength}`} note="Look at the patient, the amount and the time yourself">
            <T look="title">{l.amount}</T><T>{orderWords(l)}</T>{l.words !== '' && <T look="strong">{l.words}</T>}
            {!l.need && times.length > 1 && <Chips name="Which time?" options={Object.fromEntries(times.map((t) => [t.due, `${dueTime(t.due, s.at)}${openSlot(t) ? '' : ', to come'}`]))} value={due} onChange={setDue} />}
            <Chips name="What happened?" options={Object.fromEntries((Object.keys(kinds) as GiveKind[]).filter((k) => !(l.closed && k === 'given') && !(l.need && k === 'later')).map((k) => [k, kinds[k]]))} value={kind} onChange={(v) => setKind(v as GiveKind)} />
            {kind === 'not' && <Chips name="Why?" options={whyNot} value={why} onChange={(v) => { setWhy(v as WhyNot); fixed('why'); }} error={errors.why} />}
            {!given && <Field label={kind === 'later' ? 'Why later?' : kind === 'not' && why !== '' && whyWords(why) ? 'More words' : 'More words, can stay empty'} maxLength={300} value={words} error={errors.words} onChangeText={(v) => { setWords(v); fixed('words'); }} />}
            {needs.map((n) => <View key={n} style={{ ...box, borderColor: n === 'scan' || n === 'early' ? '#8a5200' : '#c81c37', backgroundColor: n === 'scan' || n === 'early' ? '#fff1cf' : '#fff5f6' }}><T look="strong">{needWords[n].title}</T><Field label={needWords[n].ask} maxLength={300} value={reasons[n] ?? ''} error={errors[`reasons.${n}`]} onChangeText={(v) => { setReasons({ ...reasons, [n]: v }); fixed(`reasons.${n}`); }} /></View>)}
            {from.length > 0 && <Chips name="Count it out of a cupboard too?" options={{ no: 'No', ...Object.fromEntries(from.map(({ c, x }) => [`${c.id}/${x.id}`, `${c.name}${x.batch ? `, batch ${x.batch}` : ''}`])) }} value={stock || 'no'} onChange={(v) => setStock(v === 'no' ? '' : v)} />}
            {out && <Field label={`How many do you take out, in ${out.x.unit}`} keyboardType="number-pad" maxLength={4} value={pieces} error={errors.pieces ?? errors.stock} onChangeText={(v) => { setPieces(v.replace(/\D/g, '')); fixed('pieces'); }} />}
            {given && other && <Field label="What was given?" maxLength={100} value={amount} error={errors.amount} onChangeText={(v) => { setAmount(v); fixed('amount'); }} />}
            {given && !other && <Button quiet label="The amount was not as signed" onPress={() => setOther(true)} />}
            {given && l.two && <T look="strong">Your hospital wants a second person here. Prepare it, and do not give it yet.</T>}
            {told && <T look="strong">{told.text}</T>}
            <Button icon={Check} label={given && l.two ? 'It is prepared' : given ? 'It was given' : 'Write it down'} busy={working} onPress={send} /><Button quiet label="Back" onPress={onDone} />
        </Card>
    );
}

function One({ stay }: { stay: string }) {
    const { place, home } = useWork();
    const router = useRouter();
    const { data, message, busy, again } = useLoad((a) => a.giving(place.id, stay), useRefused());
    const s = data?.page;
    const [hand, setHand] = useState<Hand>({ band: null, box: null, thing: null });
    const [does, setDoes] = useState<{ id: string; start: GiveKind } | null>(null);
    const { last, typed, setTyped, words, busy: working, send, clear } = useWardScan({ stay, cupboard: null }, (x, key) => {
        if (x.result === 'patient') setHand({ band: key, box: null, thing: null });
        else if (x.thing) {
            const thing = x.thing;
            const line = x.lines.map((l) => s?.lines.find((m) => m.id === l.id)).find((l) => l !== undefined);
            const fits = (x.result === 'fits' || x.result === 'allergy') && line !== undefined;
            setHand((o) => ({ ...o, box: fits ? key : null, thing: fits ? { id: thing.id, batch: thing.batch } : null }));
            setDoes(fits ? { id: line.id, start: 'given' } : null);
        }
    });
    const line = s?.lines.find((l) => l.id === does?.id);
    const start = (l: GiveLine, how: GiveKind) => { setHand((o) => ({ ...o, box: null, thing: null })); clear(); setDoes({ id: l.id, start: how }); };
    const done = () => { setDoes(null); setHand((o) => ({ ...o, box: null, thing: null })); clear(); void again(); };
    const scans = s?.scans && s.can.give && s.open && !!home.can.wardScan;
    const ready = (l: GiveLine) => s?.ready.some((g) => g.title === `${l.name} ${l.strength}`.trim());
    return (
        <Screen under={place.name} title="Give medicines" message={message} busy={(busy && !s) || working} again={again}>
            {s && <>
                <Panel area="support"><T look="title">{s.patient.name}</T><T>{`Born ${day(s.patient.birthDate)}, file ${s.patient.number}${s.place ? `. ${s.place}` : ''}`}</T><T look="strong">{`Allergies: ${allergyText(s.allergies)}`}</T>{s.nothing && <T look="strong">{`Nothing by mouth. ${s.nothing.words ?? ''}`}</T>}{hand.band && <T look="strong">Band scanned</T>}</Panel>
                {last && (scanSays(last.result).look === 'stop' || !line) && <ScanSays s={last} name={s.patient.name} />}
                {line && does ? <Form key={`${line.id}${does.start}${hand.box}`} s={s} l={line} hand={hand} start={does.start} onDone={done} /> : <>
                    {scans && <Card title={hand.band ? 'Now the box' : 'First the band'} note={hand.band ? 'It opens the line that fits' : 'At the wrist, never a copy from a door'}><Scan key={hand.band ?? 'band'} label={hand.band ? 'Code of the box' : 'Code of the band'} value={typed} error={words} onChange={setTyped} onCode={send} />{typed !== '' && <Button label="Look" onPress={() => send(typed)} />}</Card>}
                    {s.ready.length > 0 && <Card title="Prepared" note="Not given yet">{s.ready.map((g) => <Prepared key={g.id} g={g} stay={stay} title={g.title} text={`${g.amount ?? g.how}${g.due ? `, for ${dueTime(g.due.replace(' ', 'T'), s.at)}` : ''}`} onDone={() => void again()} />)}</Card>}
                    <Card title="Signed medicines" note="What is open comes first">{s.lines.length === 0 && <T>No signed medicine stands here.</T>}
                        {lineOrder(s.lines).map((l) => <View key={l.id} style={{ ...box, ...((l.closed || l.inTheWay.includes('allergy')) && { borderColor: '#c81c37', backgroundColor: '#fff5f6' }) }}><T look="head">{`${l.name} ${l.strength}`}</T><T>{orderWords(l)}</T>
                            {l.closed && <T look="strong">{`${closedWords[l.closed].title}. ${closedWords[l.closed].text}`}</T>}{l.inTheWay.map((w) => <T key={w} look="strong">{w === 'allergy' ? 'Same word in the allergies' : 'Nothing by mouth'}</T>)}
                            {l.slots.length > 0 && <T look="strong">{l.slots.map((x) => `${dueTime(x.due, s.at)}${openSlot(x) ? ` ${sinceWords(x.minutes)}${isLateSlot(x) ? `, ${slotLook[x.state].words.toLowerCase()}` : ''}` : x.state === 'soon' ? '' : ` ${slotLook[x.state].words.toLowerCase()}`}`).join('. ')}</T>}
                            {l.need && <T look="strong">{`${l.need.next ? `Possible again at ${dueTime(l.need.next.replace(' ', 'T'), s.at)}` : 'Possible now'}, as the doctor signed it. Given ${l.need.given}${l.need.most === null ? '' : ` of ${l.need.most}`} in 24 hours`}</T>}
                            <T look="mute">{`${l.last ? `Last given ${at(l.last.at)}, ${l.last.by}` : 'Not given yet, as far as it is written here'}${l.two ? '. Needs a second person' : ''}`}</T>
                            {s.can.give && s.open && !ready(l) && (l.need !== null || l.slots.some((x) => openSlot(x) || x.state === 'soon')) && <>{!l.closed && !l.need?.next && <Button quiet={!l.slots.some(openSlot)} label="Give" about={`${l.name} ${l.strength}`} onPress={() => start(l, 'given')} />}<Button quiet label="Refused or not given" about={`${l.name} ${l.strength}`} onPress={() => start(l, l.need ? 'refused' : 'not')} /></>}</View>)}</Card>
                    <Card title="What stands written" note="To take back a mistake, or to write something down later, use the website">{s.gives.length === 0 && <T>Nothing yet.</T>}{s.gives.slice(0, 8).map((g) => <View key={g.id} style={box}><T look="head">{`${g.at.slice(11)}, ${g.title}`}</T><T>{`${giveSays(g)}${g.undone ? '. Taken back' : ''}`}</T><T look="mute">{`${g.by}${g.second ? ` and ${g.second}` : ''}`}</T></View>)}</Card>
                </>}
                <T look="mute">The page compares with what a doctor signed. It does not know how the patient is.</T>
            </>}
            {!s && message && <Button label="Try again" onPress={() => void again()} />}
            <Button quiet label="Medicine round" onPress={() => router.navigate('/medicine-round')} />
        </Screen>
    );
}

export default function Give() {
    const { stay } = useLocalSearchParams<{ stay: string }>();
    return stay ? <One key={stay} stay={stay} /> : null;
}
