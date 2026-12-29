import { newKey } from '@bwm/domain/bill';
import { fromWords } from '@bwm/domain/hospital-day';
import { orderWords } from '@bwm/domain/stay-medicines';
import { missingWords, scanSays, type Scan } from '@bwm/domain/ward-scan';
import { CircleAlert, CircleCheck, OctagonX, ScanLine } from 'lucide-react';
import { useEffect, useRef, useState, type KeyboardEvent } from 'react';
import { ask } from './ask';
import { batchWords } from './cupboards';
import { day } from './money';
import { Button, Field } from './ui';

/** A stop is heard too: two low tones, and the phone shakes. Without sound the red page still says it. */
export function loud(): void {
    try {
        navigator.vibrate?.([200, 100, 200]);
        const audio = new AudioContext();
        [0, 0.25].forEach((at) => { const [tone, volume] = [audio.createOscillator(), audio.createGain()]; tone.type = 'square'; tone.frequency.value = 220; volume.gain.value = 0.15; tone.connect(volume).connect(audio.destination); tone.start(audio.currentTime + at); tone.stop(audio.currentTime + at + 0.18); });
        setTimeout(() => void audio.close(), 800);
    } catch { /* A browser may refuse sound. */ }
}

/** A scanner types like a keyboard, and presses enter. The invisible sign between two parts comes as Ctrl and ]. */
export function keepSign(e: KeyboardEvent<HTMLInputElement>, put: (sign: string) => void): void {
    if (e.key === '\u001d' || (e.ctrlKey && (e.key === ']' || e.code === 'BracketRight'))) { e.preventDefault(); put('\u001d'); }
}

/** One field that is always ready for the next scan. */
export function ScanField({ id, label, hint, error, busy, button = 'Look', onCode }: { id: string; label: string; hint?: string; error?: string; busy: boolean; button?: string; onCode: (code: string) => void }) {
    const box = useRef<HTMLInputElement>(null);
    const [code, setCode] = useState('');
    // Somebody is faster than the line: the next code waits, and is never lost.
    const waits = useRef<string[]>([]);
    const send = (c: string) => { if (busy) waits.current.push(c); else onCode(c); };
    useEffect(() => { if (busy) return; box.current?.focus({ preventScroll: true }); const next = waits.current.shift(); if (next) onCode(next); }, [busy]); // eslint-disable-line react-hooks/exhaustive-deps
    return (
        <form noValidate className="grid gap-2.5 sm:grid-cols-[1fr_auto] sm:items-end" onSubmit={(e) => { e.preventDefault(); const c = code.trim(); setCode(''); if (c) send(c); }}>
            <Field label={label} unit={hint} htmlFor={id} error={error}><input id={id} ref={box} autoComplete="off" autoCapitalize="characters" spellCheck={false} maxLength={200} className="font-head !text-xl !font-bold" value={code} onKeyDown={(e) => keepSign(e, (s) => setCode((c) => c + s))} onChange={(e) => setCode(e.target.value)} /></Field>
            <Button type="submit" icon={ScanLine} className="min-h-14">{button}</Button>
        </form>
    );
}

/** How far somebody is. */
export const Way = ({ now, all, className = 'h-3' }: { now: number; all: number; className?: string }) => <svg role="img" aria-label={`${now} of ${all} right in a row`} viewBox="0 0 100 4" preserveAspectRatio="none" className={`w-full overflow-hidden rounded-full ${className}`}><rect width="100" height="4" className="fill-line" /><rect width={Math.min(100, (now / all) * 100)} height="4" className="fill-k" /></svg>;

/** Sends a scan, and keeps the last answer. */
export function useScan(more: { stay?: string | null; cupboard?: string }, onScan?: (s: Scan, /** Of this scan, to name it later. */ key: string) => void) {
    const [last, setLast] = useState<Scan | null>(null);
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const send = async (code: string) => {
        setBusy(true); setError('');
        const key = newKey();
        const a = await ask<{ scan: Scan }>('POST', '/centre/beds/scan', { code, key, stay: more.stay ?? null, cupboard: more.cupboard ?? null });
        setBusy(false);
        if (!a.ok) { setLast(null); setError(a.message.text); loud(); return; }
        setLast(a.data.scan);
        if (scanSays(a.data.scan.result).look === 'stop') loud();
        onScan?.(a.data.scan, key);
    };
    return { last, error, busy, send, clear: () => { setLast(null); setError(''); } };
}

const looks = { go: ['border-good bg-[#e2f5ec]', CircleCheck, 'text-good'], stop: ['border-bad bg-bad text-white', OctagonX, 'text-white'], look: ['border-[#8a5200] bg-[#fff1cf]', CircleAlert, 'text-[#8a5200]'] } as const;

/** What came out. Red means stop, and says what to do. */
export function ScanCard({ s, name }: { s: Scan; /** With whom somebody began. */ name?: string }) {
    const says = scanSays(s.result);
    const [box, Icon, ink] = looks[says.look];
    const missing = s.thing && says.look !== 'stop' ? missingWords(s.thing) : null;
    // On a small phone nobody may miss a stop below the edge.
    const card = useRef<HTMLElement>(null);
    // Newer browsers give a promise back, and an effect must not.
    useEffect(() => { void card.current?.scrollIntoView({ block: 'nearest' }); }, [s]);
    return (
        <section ref={card} role={says.look === 'stop' ? 'alert' : 'status'} aria-label="What the scan says" className={`grid gap-3 rounded-3xl border-4 p-5 ${box}`}>
            <div className="flex items-start gap-3.5"><Icon size={44} aria-hidden className={`mt-0.5 shrink-0 ${ink}`} /><div className="min-w-0"><h3 className="text-2xl leading-tight break-words lg:text-3xl">{says.title}{s.result === 'patient' && ` ${s.patient?.name}`}</h3><p className="mt-1 text-lg">{says.text}</p></div></div>
            {s.result === 'other_patient' && <p className="text-lg break-words">This band: <b>{s.patient?.name}</b>. You began with: <b>{name}</b>.</p>}
            {s.thing && <p className="text-lg break-words"><b>{s.thing.name}</b>{(s.thing.batch !== null || s.thing.ends !== null) && <span className="block">{batchWords({ batch: s.thing.batch ?? '', ends: s.thing.ends })}</span>}</p>}
            {s.lines.length > 0 && <div><p className="font-semibold">{s.result === 'fits' ? 'The signed line:' : 'On the signed list:'}</p><ul className="grid gap-2">{s.lines.map((l) => <li key={l.id} className="text-lg break-words"><b>{l.name} {l.strength}</b><span className="block">{orderWords(l)}</span>{l.signed === 'paper' && <span className="block">Signed on paper: look at it.</span>}{l.signed === 'practice' && <span className="block">Signed for practice only.</span>}{s.result === 'fits' && l.state !== 'fine' && <span className="block font-semibold">No pharmacist has looked at it yet.</span>}</li>)}</ul></div>}
            {missing && <p className="rounded-2xl bg-white p-3 text-ink"><b>{missing}</b></p>}
        </section>
    );
}

export function WhoCard({ s }: { s: NonNullable<Scan['patient']> }) {
    return (
        <div className="min-w-60 flex-1"><p className="text-lg">You are with</p><h2 className="text-3xl break-words">{s.name}</h2><p className="mt-1 text-lg">Born {day(s.born)}, file {s.number}{s.place && `. ${s.place}`}</p>
            <p className="mt-3 rounded-2xl bg-[#fff1cf] p-3.5 break-words"><b>Allergies:</b> {s.allergies.length === 0 ? 'Nobody wrote anything down. Ask the patient.' : s.allergies.map((a) => `${a.words} (${fromWords[a.from]})`).join('. ')}</p></div>
    );
}
