import { enoughSigned, isLocked, signaturePaper, type WayMark, type WayStep } from '@bwm/domain/way';
import { Camera, ClockAlert, Lock, MapPin, PenLine, Timer, UsersRound } from 'lucide-react';
import { useRef, useState } from 'react';
import { Button, Pill } from './ui';

type Lines = [number, number][][];
const { width: W, height: H } = signaturePaper;
const path = (line: [number, number][]) => (line.length === 1 ? `M${line[0]!.join(' ')} l1 1` : `M${line.map((p) => p.join(' ')).join(' L')}`);

/** What somebody signed, drawn from its lines. */
export function Signature({ lines, name, className = 'w-full max-w-72' }: { lines: Lines; name: string; className?: string }) {
    return <svg viewBox={`0 0 ${W} ${H}`} role="img" aria-label={`Signature of ${name}`} className={`rounded-xl border-[1.5px] border-line bg-white ${className}`}>{lines.map((l, i) => <path key={i} d={path(l)} fill="none" stroke="currentColor" strokeWidth="4" strokeLinecap="round" strokeLinejoin="round" />)}</svg>;
}

/** Sign with a finger, a pen or the mouse. Who cannot sign: the step is left out with a reason, or somebody else signs. */
export function SignPad({ lines, onChange }: { lines: Lines; onChange: (lines: Lines) => void }) {
    const box = useRef<SVGSVGElement>(null);
    const [now, setNow] = useState<[number, number][]>([]);
    const drawing = useRef<[number, number][] | null>(null);
    const point = (e: React.PointerEvent): [number, number] => {
        const r = box.current!.getBoundingClientRect();
        return [Math.round(Math.max(0, Math.min(W, ((e.clientX - r.left) / r.width) * W))), Math.round(Math.max(0, Math.min(H, ((e.clientY - r.top) / r.height) * H)))];
    };
    const end = () => { if (drawing.current) onChange([...lines, drawing.current]); drawing.current = null; setNow([]); };
    return (
        <div>
            <svg ref={box} viewBox={`0 0 ${W} ${H}`} role="img" aria-label={enoughSigned(lines) ? 'Signed' : 'Sign here'} data-testid="sign-here" className="w-full max-w-2xl touch-none rounded-2xl border-2 border-dashed border-k-light bg-white"
                onPointerDown={(e) => { e.currentTarget.setPointerCapture(e.pointerId); drawing.current = [point(e)]; setNow(drawing.current); }}
                onPointerMove={(e) => { if (!drawing.current || drawing.current.length >= 600) return; const p = point(e); const last = drawing.current.at(-1)!; if (Math.abs(p[0] - last[0]) + Math.abs(p[1] - last[1]) < 4) return; drawing.current = [...drawing.current, p]; setNow(drawing.current); }}
                onPointerUp={end} onPointerCancel={end}>
                <line x1="40" x2={W - 40} y1="160" y2="160" stroke="var(--color-line)" strokeWidth="2" />
                {lines.length === 0 && now.length === 0 && <text x={W / 2} y="110" textAnchor="middle" fontSize="26" fill="var(--color-mute)">Sign here</text>}
                {[...lines, ...(now.length > 0 ? [now] : [])].map((l, i) => <path key={i} d={path(l)} fill="none" stroke="var(--color-ink)" strokeWidth="4" strokeLinecap="round" strokeLinejoin="round" />)}
            </svg>
            {lines.length > 0 && <Button quiet className="mt-2" onClick={() => onChange([])}>Sign again</Button>}
        </div>
    );
}

/** What a step asks for, in small pictures with words. */
export function StepNeeds({ s, late }: { s: WayStep; late?: boolean }) {
    return (
        <span className="flex flex-wrap gap-1.5">
            {isLocked(s.key) && <Pill area="control" icon={Lock}>Locked</Pill>}
            {!s.must && <Pill area="setup">If needed</Pill>}
            {s.minutes !== null && <Pill area={late ? 'store' : 'day'} icon={late ? ClockAlert : Timer}>{s.minutes} min</Pill>}
            {s.sign && <Pill area="centres" icon={PenLine}>Signature</Pill>}
            {s.photo !== 'none' && <Pill area="support" icon={s.photo === 'person' ? UsersRound : Camera}>{s.photo === 'person' ? 'Photo or witness' : 'Photo'}</Pill>}
            {s.place && <Pill area="money" icon={MapPin}>Place</Pill>}
        </span>
    );
}

export function MarkLines({ m, visit }: { m: WayMark; visit: string }) {
    const [open, setOpen] = useState(false);
    return (
        <span className="mt-1 grid gap-1.5">
            <span className="block text-mute">{m.by}, {m.at}</span>
            {(m.answer || m.words) && <span className="block break-words">{m.answer}{m.answer && m.words && ': '}{m.words && <b>{m.words}</b>}</span>}
            {m.signature && <span className="block"><Signature lines={m.signature.lines} name={m.signature.name} /><span className="mt-1 block text-mute">Signed by {m.signature.name}{m.signature.as !== 'patient' && (m.signature.as === 'parent' ? ', parent or guardian' : ', may decide')}. {m.signature.text}</span></span>}
            {m.witness && <span className="block text-mute">Seen by {m.witness}</span>}
            {m.spot && <span className="flex items-center gap-1.5 text-mute"><MapPin size={17} aria-hidden />The place was written down</span>}
            {m.photo && (open ? <img src={`/centre/visits/${visit}/steps/photos/${m.photo}`} alt="Photo of this step" className="max-h-96 rounded-2xl" /> : <span><Button quiet icon={Camera} className="!min-h-11" onClick={() => setOpen(true)}>Show the photo</Button></span>)}
        </span>
    );
}
