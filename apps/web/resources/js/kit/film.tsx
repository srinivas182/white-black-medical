import { filmLength, films, filmSize, stepSeconds, type Film, type FilmKey } from '@bwm/domain/films';
import { router } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, CirclePlay, Pause, Play, RotateCcw } from 'lucide-react';
import { useEffect, useState } from 'react';
import { small } from './special';
import { Button } from './ui';

export const FilmList = ({ keys }: { keys: FilmKey[] }) => (
    <ul className="grid gap-2.5 sm:grid-cols-2">{films.filter((f) => keys.includes(f.key)).map((f) => (
        <li key={f.key}><button type="button" onClick={() => router.visit(`/centre/help/films?film=${f.key}`)} className="flex min-h-16 w-full items-center gap-3 rounded-2xl border-[1.5px] border-line p-3.5 text-left hover:border-k-light"><CirclePlay size={30} aria-hidden className="shrink-0 text-k" /><span className="min-w-0"><b className="block break-words">{f.title}</b><span className="text-mute">{filmLength(f.seconds)}, {f.kilobytes} KB</span></span></button></li>))}</ul>
);

/** Plays by itself, waits when somebody taps Pause, and never moves for people who asked their device for less movement. */
export function FilmPlayer({ film: f }: { film: Film }) {
    const [at, setAt] = useState(0);
    const [plays, setPlays] = useState(false);
    const last = at === f.steps.length - 1;
    const step = f.steps[at]!;
    const calm = typeof window !== 'undefined' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    useEffect(() => {
        if (!plays) return;
        const t = setTimeout(() => { if (last) setPlays(false); else setAt(at + 1); }, stepSeconds(step.words) * 1000);
        return () => clearTimeout(t);
    }, [plays, at, last, step.words]);
    // The next picture is on its way before it is needed, also with slow internet. Not all at once: data cost money.
    useEffect(() => { const next = f.steps[at + 1]; if (next) new Image().src = next.picture; }, [at, f]);
    const go = (n: number) => { setPlays(false); setAt(n); };
    return (
        <section aria-label={f.title} className="grid items-start gap-5 lg:grid-cols-[minmax(0,340px)_1fr]">
            <div className="relative mx-auto w-full max-w-[340px] overflow-hidden rounded-[28px] border-[6px] border-ink bg-white" style={{ aspectRatio: `${filmSize.width} / ${filmSize.height}` }}>
                <img key={step.picture} src={step.picture} width={filmSize.width} height={filmSize.height} alt="" className="block size-full" />
                {step.tap && <span aria-hidden data-testid="tap" className="pointer-events-none absolute grid size-14 -translate-x-1/2 -translate-y-1/2 place-items-center" style={{ left: `${step.tap.x}%`, top: `${step.tap.y}%` }}>{!calm && <span className="absolute size-14 animate-ping rounded-full bg-[#ffb300]/60" />}<span className="size-12 rounded-full border-4 border-[#ffb300] bg-[#ffb300]/15 shadow-lg" /></span>}
            </div>
            <div className="grid gap-4">
                <p aria-live="polite" className="min-h-32 text-2xl leading-snug font-semibold break-words"><span className="num mb-1 block text-base font-normal text-mute">{at + 1} of {f.steps.length}</span>{step.words}</p>
                <div aria-hidden className="flex gap-1.5">{f.steps.map((_, i) => <span key={i} className={`h-2 flex-1 rounded-full ${i <= at ? 'bg-k' : 'bg-line'}`} />)}</div>
                <div className="flex flex-wrap gap-2.5">
                    <Button icon={plays ? Pause : last ? RotateCcw : Play} className="min-h-14 max-sm:w-full" onClick={() => { if (last && !plays) setAt(0); setPlays(!plays); }}>{plays ? 'Pause' : last ? 'Once more' : 'Play'}</Button>
                    <Button quiet icon={ArrowLeft} className="min-h-14 max-sm:flex-1" disabled={at === 0} onClick={() => go(at - 1)}>Back</Button><Button quiet icon={ArrowRight} className="min-h-14 max-sm:flex-1" disabled={last} onClick={() => go(at + 1)}>Next</Button></div>
                <details><summary className="min-h-11 cursor-pointer py-2 font-semibold">All steps to read</summary><ol className="grid list-decimal gap-1.5 pl-6">{f.steps.map((s) => <li key={s.words}>{s.words}</li>)}</ol></details>
                <div className="flex flex-wrap items-center justify-between gap-3"><p className="text-mute">Pictures of our own pages. Every patient in them is made up.</p><Button quiet className={small} onClick={() => router.visit(f.where)}>Take me there</Button></div>
            </div>
        </section>
    );
}
