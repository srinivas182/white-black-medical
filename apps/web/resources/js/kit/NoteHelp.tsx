import { clock, draftFlags, firstChoice, helpPoints, helpWays, leftWords, mostLetters, sourceLines, whoSaid, type Draft, type Help, type HelpOffer, type HelpWay } from '@bwm/domain/ai-note';
import { newKey } from '@bwm/domain/bill';
import { noteParts, type NoteBody } from '@bwm/domain/note';
import { CircleStop, Keyboard, Mic, MicVocal, Quote, RotateCcw, Sparkles, Trash2, TriangleAlert, type LucideIcon } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { ask } from './ask';
import { Button, Choice, Field, Notice, Pill, type Message } from './ui';
import { useRecorder } from './useRecorder';

const icons: Record<HelpWay, LucideIcon> = { listen: Mic, speak: MicVocal, typed: Keyboard };
/** The browser opens the microphone only on a page that was loaded for it. What was typed is kept on the server before. */
const mayListen = () => new URLSearchParams(window.location.search).has('listen');

/** One line of the draft, with the words it stands on. */
function Line({ d, i, on, turn }: { d: Draft; i: number; on: boolean; turn: () => void }) {
    const l = d.lines[i]!;
    const [open, setOpen] = useState(l.flags.length > 0);
    return (
        <li className={`rounded-2xl border-[1.5px] p-3 ${l.flags.length ? 'border-warn bg-[#fff8e6]' : on ? 'border-k-light bg-white' : 'border-line bg-white'}`}>
            <label className="flex min-h-11 items-start gap-3 font-normal"><input type="checkbox" checked={on} onChange={turn} className="mt-1 !size-6 shrink-0" /><span className="min-w-0 flex-1 text-lg break-words">{l.text}</span></label>
            {l.flags.map((f) => <p key={f} className="mt-1 flex items-start gap-2"><TriangleAlert size={20} aria-hidden className="mt-0.5 shrink-0 text-[#8a5a00]" /><b>{draftFlags[f]}</b></p>)}
            {l.from.length > 0 && (open
                ? <div className="mt-2 grid gap-1.5 border-l-4 border-k-light pl-3">{sourceLines(d, l).map((n) => <p key={n} className="break-words"><b>{whoSaid[d.said[n]!.who]}:</b> {d.said[n]!.text}</p>)}</div>
                : <Button quiet icon={Quote} className="mt-1 !min-h-11 !px-3 !text-base" aria-label={`Where does this come from: ${l.text}`} onClick={() => setOpen(true)}>Where from?</Button>)}
        </li>
    );
}

const pictureParts = [{ key: 'found', title: 'What was seen' }, { key: 'think', title: 'Conclusion' }] as const;

function Check({ d, busy, parts, onTake, onThrow }: { d: Draft; busy: boolean; parts: readonly { key: string; title: string }[]; onTake: (lines: number[]) => void; onThrow: () => void }) {
    const [chosen, setChosen] = useState(() => new Set(firstChoice(d)));
    const flagged = d.lines.filter((l) => l.flags.length).length;
    const turn = (i: number) => setChosen((c) => { const n = new Set(c); if (!n.delete(i)) n.add(i); return n; });
    return (
        <div className="grid gap-4">
            <p className="text-lg"><b>{chosen.size} of {d.lines.length} lines are ticked.</b> {flagged > 0 ? `${flagged} ${flagged === 1 ? 'has' : 'have'} a question mark. Tick them only if they are right.` : 'Read each one.'}</p>
            {d.left.length > 0 && (
                <section aria-label="Not in the draft" className="rounded-2xl bg-[#fde7ea] p-3.5"><h4 className="font-head text-lg font-bold">Not in the draft. Is it important?</h4>
                    <ul className="mt-1 grid gap-1.5">{d.left.map((l) => <li key={l.at} className="break-words"><b>{whoSaid[d.said[l.at]!.who]}:</b> {d.said[l.at]!.text}<span className="block text-mute">{leftWords[l.why]}</span></li>)}</ul>
                </section>
            )}
            {parts.filter((p) => d.lines.some((l) => l.part === p.key)).map((p) => <section key={p.key} aria-label={p.title}><h4 className="mb-1.5 font-semibold">{p.title}</h4><ul className="grid gap-2">{d.lines.map((l, i) => (l.part === p.key ? <Line key={i} d={d} i={i} on={chosen.has(i)} turn={() => turn(i)} /> : null))}</ul></section>)}
            <div className="flex flex-wrap gap-2.5"><Button quiet icon={Trash2} disabled={busy} onClick={onThrow}>Throw it away</Button><Button className="min-h-14 flex-1" disabled={busy || chosen.size === 0} onClick={() => onTake([...chosen].sort((a, b) => a - b))}>Put {chosen.size} {chosen.size === 1 ? 'line' : 'lines'} into {parts === pictureParts ? 'the report' : 'my note'}</Button></div>
        </div>
    );
}

/** Speak, get a draft, look at each line. Nothing is signed here. */
export function NoteHelper({ base, offer, template, picture = false, onTake }: { base: string; offer: HelpOffer; template: string; /** For a report about a picture: only the radiologist speaks, so nobody else has to say yes. */ picture?: boolean; onTake: (taken: NoteBody, id: string) => void }) {
    const [help, setHelp] = useState<Help | null>(offer.mine);
    const [open, setOpen] = useState(offer.mine !== null || mayListen());
    const [way, setWay] = useState<HelpWay | ''>(mayListen() ? (picture ? 'speak' : 'listen') : '');
    const [yes, setYes] = useState<'patient' | 'carer' | ''>('');
    const [words, setWords] = useState('');
    const [message, setMessage] = useState<Message | null>(null);
    const [busy, setBusy] = useState(false);
    const [slow, setSlow] = useState(false);
    /** Until the draft is there, the only copy after a failure is here. */
    const kept = useRef<{ sound: Blob; seconds: number } | null>(null);
    const path = `${base}/note-help`;
    const waits = help?.state === 'waits' ? help.id : null;

    const send = async (sound: Blob | null, seconds: number) => {
        setBusy(true); setMessage(null); setSlow(false);
        const form = new FormData();
        form.set('way', way); if (!picture) form.set('yes', yes); form.set('key', newKey()); form.set('seconds', String(seconds));
        if (template) form.set('template', template);
        if (sound) form.set('sound', sound, `voice.${sound.type.includes('mp4') ? 'mp4' : sound.type.includes('ogg') ? 'ogg' : 'webm'}`); else form.set('words', words);
        const got = await ask<{ help: Help }>('POST', path, form);
        setBusy(false);
        if (got.ok) setHelp(got.data.help); else setMessage(got.message);
    };
    const recorder = useRecorder((sound, seconds) => { kept.current = { sound, seconds }; void send(sound, seconds); });
    useEffect(() => {
        if (!waits) return;
        const began = Date.now();
        const timer = window.setInterval(async () => {
            setSlow(Date.now() - began > 40_000);
            const got = await ask<{ help: Help }>('GET', `${path}/${waits}`);
            if (got.ok && got.data.help.state !== 'waits') { setHelp(got.data.help); if (got.data.help.state === 'ready') kept.current = null; }
        }, 1500);
        return () => window.clearInterval(timer);
    }, [waits, path]);

    const begin = async () => {
        if (!way) { setMessage({ kind: 'stopped', title: 'Check one thing', text: 'Choose how.' }); return; }
        if (!yes && !picture) { setMessage({ kind: 'stopped', title: 'Check one thing', text: 'Ask the patient first, and tap who said yes.' }); return; }
        setMessage(null);
        if (way === 'typed') { await send(null, 0); return; }
        const problem = await recorder.start();
        if (problem) setMessage({ ...problem, text: `${problem.text.replace(/You can (also|still) write.*$/, '')} Or type it.` });
    };
    const pick = (w: HelpWay) => { if (w !== 'typed' && !mayListen()) { window.location.assign(`${base}/${picture ? 'read' : 'story'}?listen=1`); return; } setWay(w); setMessage(null); };
    const throwAway = async () => {
        if (help) { setBusy(true); await fetch(`${path}/${help.id}`, { method: 'DELETE', headers: { Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(/XSRF-TOKEN=([^;]+)/.exec(document.cookie)?.[1] ?? '') } }).catch(() => undefined); setBusy(false); }
        kept.current = null; setHelp(null); setMessage(null); setOpen(false); setYes('');
    };
    const take = async (lines: number[]) => {
        setBusy(true);
        const got = await ask<{ body: NoteBody }>('POST', `${path}/${help!.id}/take`, { lines });
        setBusy(false);
        if (!got.ok) { setMessage(got.message); return; }
        onTake(got.data.body, help!.id); setHelp(null); setOpen(false);
    };

    if (!open) return <Button quiet icon={Sparkles} className="min-h-14 w-full" onClick={() => setOpen(true)}>Speak, and get a draft</Button>;
    return (
        <section aria-label="Draft by the computer" data-area="control" className="mb-5 grid gap-4 rounded-3xl bg-k-tint p-4 sm:p-5">
            <div className="flex flex-wrap items-center justify-between gap-2"><h3 className="flex items-center gap-2 text-xl"><Sparkles aria-hidden className="text-k" />{help?.state === 'ready' ? 'Check the draft' : 'A draft by the computer'}</h3>{offer.practice && <Pill area="day">Practice, not real</Pill>}</div>
            <Notice message={message} />
            {recorder.on ? (
                <div className="grid gap-3 text-center" aria-live="off">
                    <p className="num text-5xl" role="timer" aria-label={`${recorder.seconds} seconds`}>{clock(recorder.seconds)}</p>
                    <div role="meter" aria-label="How loud it is" aria-valuemin={0} aria-valuemax={100} aria-valuenow={recorder.loud} className="h-4 overflow-hidden rounded-full bg-white"><div className="h-full bg-k transition-[width]" style={{ width: `${recorder.loud}%` }} /></div>
                    <p>It listens. Do not say the name or the ID number.</p>
                    <Button icon={CircleStop} className="min-h-14 w-full text-xl" onClick={() => recorder.stop(true)}>Stop, and write the draft</Button>
                    <Button quiet icon={Trash2} onClick={() => { recorder.stop(false); setYes(''); }}>Stop, and keep nothing</Button>
                </div>
            ) : help?.state === 'ready' && help.draft ? <Check key={help.id} parts={picture ? pictureParts : noteParts} d={help.draft} busy={busy} onTake={(l) => void take(l)} onThrow={() => void throwAway()} />
                : waits || busy ? <div role="status" className="grid gap-3"><p className="text-lg"><b>{busy ? 'Sending' : 'Writing the draft'}</b>{slow ? '. This takes long. You can type on below, the draft waits for you.' : '. You can go on below.'}</p><span aria-hidden className="block h-2 animate-pulse rounded-full bg-k-light" />{waits && <Button quiet icon={Trash2} onClick={() => void throwAway()}>Stop, and keep nothing</Button>}</div>
                    : (
                        <>
                            {help?.state === 'failed' && <p role="alert" className="rounded-2xl bg-[#fff1cf] p-3.5"><b>No draft this time.</b> {help.problem} The sound is deleted on our side.</p>}
                            {(help?.state === 'failed' || message?.kind === 'failed') && kept.current && <Button icon={RotateCcw} className="min-h-14" onClick={() => void send(kept.current!.sound, kept.current!.seconds)}>Send it again</Button>}
                            <div className="grid gap-2.5" role="group" aria-label="How?">{(Object.keys(helpWays) as HelpWay[]).filter((w) => !picture || w !== 'listen').map((w) => <Choice key={w} on={way === w} onPick={() => pick(w)} title={picture && w === 'speak' ? 'Speak the report' : helpWays[w].title} note={picture && w === 'speak' ? 'Say what you see, then “in conclusion”' : helpWays[w].note} icon={icons[w]} area="control" />)}</div>
                            {way !== '' && !picture && <div className="rounded-2xl bg-white p-3.5"><b className="font-head text-lg">Say this to the patient</b><ul className="mt-1 grid gap-1.5">{helpPoints.map((p) => <li key={p.title}><b>{p.title}.</b> {p.text}</li>)}</ul>
                                <div className="mt-3 flex flex-wrap gap-2" role="group" aria-label="Who said yes?">{([['patient', 'The patient said yes'], ['carer', 'The parent or carer said yes']] as const).map(([k, t]) => <button key={k} type="button" aria-pressed={yes === k} onClick={() => { setYes(k); setMessage(null); }} className={`min-h-11 rounded-full border-2 px-4 text-left font-semibold ${yes === k ? 'border-k bg-k text-white' : 'border-line bg-white'}`}>{t}</button>)}</div></div>}
                            {way === 'typed' && <Field label={picture ? 'What do you see?' : 'What happened?'} unit="short words, no names" htmlFor="quick"><textarea id="quick" rows={4} maxLength={mostLetters} value={words} onChange={(e) => setWords(e.target.value)} placeholder="Cough 5 days, worse at night. Chest clear. Rest, drink a lot, come back in a week." /></Field>}
                            {!picture && <a href="/centre/note-help" className="inline-flex min-h-11 items-center font-semibold underline underline-offset-4">How good are the drafts?</a>}
                            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => void throwAway()}>I type it myself</Button><Button icon={way === 'typed' ? Sparkles : Mic} className="min-h-14 flex-1" disabled={way === 'typed' && !words.trim()} onClick={() => void begin()}>{way === 'typed' ? 'Write the draft' : 'Start'}</Button></div>
                        </>
                    )}
        </section>
    );
}
