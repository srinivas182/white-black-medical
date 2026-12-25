import type { Message } from '@bwm/api';
import { status } from '@bwm/design';
import { draftFlags, firstChoice, helpPoints, leftWords, mostLetters, sourceLines, whoSaid, type Help, type HelpOffer } from '@bwm/domain/ai-note';
import { newKey } from '@bwm/domain/bill';
import { noteParts, type NoteBody } from '@bwm/domain/note';
import type { Entry } from '@bwm/domain/passport';
import { Button, Card, Chips, Field, T, useSession } from '@bwm/mobile';
import { BadgeCheck, NotebookPen, Square, SquareCheckBig, Undo2 } from '@bwm/mobile/icons';
import { useEffect, useState } from 'react';
import { Pressable, View } from 'react-native';
import { day } from './patient-words';
import { useStep } from './step';
import { useWork } from './work';

/** Short words become a draft. Speaking is on the website until the app can record on real phones. */
export function QuickDraft({ patient, offer, onTake }: { patient: string; offer: HelpOffer; onTake: (taken: NoteBody, id: string) => void }) {
    const { place } = useWork();
    const { api } = useSession();
    const { told, working, step } = useStep();
    const [help, setHelp] = useState<Help | null>(offer.mine);
    const [open, setOpen] = useState(offer.mine !== null);
    const [words, setWords] = useState('');
    const [yes, setYes] = useState('');
    const [chosen, setChosen] = useState<number[] | null>(null);
    const waits = help?.state === 'waits' ? help.id : null;
    useEffect(() => {
        if (!waits) return;
        const t = setInterval(() => { api.noteHelp(place.id, patient, waits).then((r) => setHelp(r.help)).catch(() => undefined); }, 1500);
        return () => clearInterval(t);
    }, [api, place.id, patient, waits]);
    if (!open) return <Button quiet icon={NotebookPen} label="Short words, and get a draft" onPress={() => setOpen(true)} />;
    const drop = () => { if (help) void step(() => api.dropNoteHelp(place.id, patient, help.id)); setHelp(null); setOpen(false); setChosen(null); };
    const d = help?.state === 'ready' ? help.draft : null;
    if (d) {
        const on = chosen ?? firstChoice(d);
        return (
            <Card title="Check the draft" note={help!.practice ? 'Practice, nothing here is real.' : 'Tick only what is right.'}>
                <Said m={told} />
                {d.left.length > 0 && <View style={{ backgroundColor: '#fde7ea', borderRadius: 18, padding: 12, gap: 4 }}><T look="strong">Not in the draft. Is it important?</T>{d.left.map((l) => <T key={l.at}>{`${whoSaid[d.said[l.at]!.who]}: ${d.said[l.at]!.text} (${leftWords[l.why].toLowerCase()})`}</T>)}</View>}
                {noteParts.filter((p) => d.lines.some((l) => l.part === p.key)).map((p) => (
                    <View key={p.key} style={{ gap: 8 }}><T look="strong">{p.title}</T>{d.lines.map((l, i) => {
                        if (l.part !== p.key) return null;
                        const ticked = on.includes(i);
                        const Box = ticked ? SquareCheckBig : Square;
                        return (
                            <Pressable key={i} accessibilityRole="checkbox" accessibilityLabel={l.text} accessibilityState={{ checked: ticked }} aria-checked={ticked} onPress={() => setChosen(ticked ? on.filter((x) => x !== i) : [...on, i])} style={{ minHeight: 48, flexDirection: 'row', gap: 10, padding: 10, borderRadius: 16, borderWidth: 1.5, borderColor: '#d5dbe8', backgroundColor: l.flags.length ? '#fff8e6' : '#fff' }}>
                                <Box size={24} color="#14203a" />
                                <View style={{ flex: 1 }}><T style={{ fontSize: 18 }}>{l.text}</T>{l.flags.map((f) => <T key={f} look="strong">{draftFlags[f]}</T>)}{l.flags.length > 0 && sourceLines(d, l).map((n) => <T key={n} look="mute">{`${whoSaid[d.said[n]!.who]}: ${d.said[n]!.text}`}</T>)}</View>
                            </Pressable>
                        );
                    })}</View>
                ))}
                <Button icon={NotebookPen} label={`Put ${on.length} ${on.length === 1 ? 'line' : 'lines'} into my note`} busy={working} onPress={() => void step(() => api.takeNoteHelp(place.id, patient, help!.id, on)).then((r) => { if (r) { onTake(r.body, help!.id); setHelp(null); setOpen(false); setChosen(null); } })} />
                <Button quiet label="Throw it away" onPress={drop} />
            </Card>
        );
    }
    return (
        <Card title="A draft by the computer" note={offer.practice ? 'Practice, nothing here is real.' : undefined}>
            <Said m={told} />
            {waits ? <T look="strong" accessibilityLiveRegion="polite">Writing the draft. You can go on below.</T> : (
                <>
                    {help?.state === 'failed' && <T look="strong" accessibilityRole="alert">{`No draft this time. ${help.problem ?? ''}`}</T>}
                    <Field label="What happened? Short words, no names" multiline maxLength={mostLetters} value={words} onChangeText={setWords} placeholder="Cough 5 days, worse at night. Chest clear. Rest, drink a lot." />
                    <T look="strong">Say this to the patient</T>
                    {helpPoints.map((p) => <T key={p.title}>{`${p.title}. ${p.text}`}</T>)}
                    <Chips name="Who said yes?" options={{ patient: 'The patient', carer: 'The parent or carer' }} value={yes} onChange={setYes} />
                    <Button icon={NotebookPen} label="Write the draft" busy={working} onPress={() => void step(() => api.startNoteHelp(place.id, patient, { way: 'typed', yes, words, key: newKey() })).then((r) => { if (r) setHelp(r.help); })} />
                </>
            )}
            <Button quiet label="I type it myself" onPress={drop} />
        </Card>
    );
}

function Said({ m }: { m: Message | null }) { return m && m.kind !== 'done' ? <T look="strong" accessibilityRole="alert" style={{ color: status.bad }}>{m.text}</T> : null; }

/** The second signature, below a note. */
export function SecondDoctor({ e, patient, onDone }: { e: Entry; patient: string; onDone: (m: Message) => void }) {
    const { place } = useWork();
    const { api } = useSession();
    const { told, working, errors, step } = useStep();
    const [words, setWords] = useState('');
    const c = e.note?.check;
    if (!c) return null;
    const answer = (agree: boolean) => void step(() => api.checkNote(place.id, patient, e.id, agree, words)).then((r) => r && onDone(agree ? { kind: 'done', title: 'Signed by you too', text: 'Your name and the time stand next to the note.' } : { kind: 'done', title: 'Sent back', text: 'Your words stand on the first page of your colleague.' }));
    return (
        <View style={{ gap: 8 }}>
            <T look="strong">{c.state === 'waits' ? 'Waits for a doctor' : c.state === 'agreed' ? `Signed by ${c.doctor} too` : `${c.doctor} asks for a change`}{c.at ? `, ${day(c.at.slice(0, 10))}` : ''}</T>
            {!!c.question && <T>{`Question: ${c.question}`}</T>}
            {!!c.answer && <T>{`Answer: ${c.answer}`}</T>}
            {c.mayAnswer && <>
                <Said m={told} />
                <Field label="Your words, needed when you send it back" value={words} onChangeText={setWords} error={errors.words} maxLength={500} autoComplete="off" />
                <Button icon={BadgeCheck} label="Sign it too" busy={working} onPress={() => answer(true)} />
                <Button quiet icon={Undo2} label="Send it back" busy={working} onPress={() => answer(false)} />
            </>}
        </View>
    );
}
