import { clock, heads, nexts, pickVoice, placeOn, sentences, sideWords, talkLangs, type HeadKey, type NextKey, type PlainLine, type PlainValue, type TalkLang } from '@bwm/domain/plain';
import { rangeWords } from '@bwm/domain/lab-results';
import { say, t } from '@bwm/domain/words';
import { CalendarClock, Check, CircleAlert, CirclePause, CircleStop, Hand, Info, Phone, Play, Volume2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { ChartCard, LineChart } from './charts';
import { when } from './lab';
import { day } from './money';
import { Button, IconBox } from './ui';

export const headIcons = { well: Check, small: Info, talk: Hand } as const;

/** Reads words aloud with a voice that lives in the device. Without one there is no button: health words are never sent to a voice service. */
export function useAloud(lang: string) {
    const [voice, setVoice] = useState<SpeechSynthesisVoice | null>(null);
    const [on, setOn] = useState(false);
    useEffect(() => {
        const engine = window.speechSynthesis as SpeechSynthesis | undefined;
        if (!engine) return;
        // Some browsers know their voices only after a moment.
        const look = () => setVoice(pickVoice(engine.getVoices().map((v) => ({ name: v.name, lang: v.lang, local: v.localService, v })), lang)?.v ?? null);
        look();
        engine.addEventListener('voiceschanged', look);
        return () => { engine.removeEventListener('voiceschanged', look); engine.cancel(); };
    }, [lang]);
    const stop = () => { window.speechSynthesis.cancel(); setOn(false); };
    const read = (text: string) => {
        stop();
        const parts = sentences(text);
        parts.forEach((p, i) => { const u = new SpeechSynthesisUtterance(p); u.voice = voice; u.lang = voice!.lang; u.rate = 0.9; u.onerror = () => setOn(false); if (i === parts.length - 1) u.onend = () => setOn(false); window.speechSynthesis.speak(u); });
        setOn(parts.length > 0);
    };
    return { can: voice !== null, on, read, stop };
}

/** The own voice of the doctor. */
export function DoctorVoice({ src, seconds, by }: { src: string; seconds: number; by: string }) {
    const [state, setState] = useState<'off' | 'on' | 'bad'>('off');
    const sound = useRef<HTMLAudioElement>(null);
    const tap = () => { const s = sound.current!; if (state === 'on') s.pause(); else void s.play().catch(() => setState('bad')); };
    return (
        <div className="min-w-0"><audio ref={sound} src={src} preload="none" onPlay={() => setState('on')} onPause={() => setState('off')} onEnded={() => setState('off')} onError={() => setState('bad')} />
            <Button icon={state === 'on' ? CirclePause : Play} className="min-h-14 max-sm:w-full" onClick={tap}>{state === 'on' ? t`Pause` : t`Hear ${by} (${clock(seconds)})`}</Button>
            {state === 'bad' && <p role="status" className="mt-2 font-semibold">{t`This device cannot play it. The words of your doctor are written here.`}</p>}</div>
    );
}

/** The value on a line, with the usual range in the middle. A line worries people less than a red number when a value is nearly usual. */
export function NumberLine({ v }: { v: Pick<PlainValue, 'name' | 'value' | 'unit' | 'low' | 'high'> }) {
    const p = placeOn(v.value, v.low, v.high);
    if (!p) return null;
    const words = say(sideWords[p.side]);
    return (
        <div className="mt-2" role="img" aria-label={t`${words}. Usual here: ${rangeWords(v)}`}>
            <div className="relative h-9"><span className="absolute inset-x-0 top-4 h-3 rounded-full bg-line" /><span className="absolute top-4 h-3 rounded-full bg-[#2fae7a]" style={{ left: `${p.from}%`, width: `${p.to - p.from}%` }} />
                <span className="absolute top-2 size-7 -translate-x-1/2 rounded-full border-4 border-white bg-ink shadow" style={{ left: `${p.at}%` }} /></div>
            <p className="flex flex-wrap justify-between gap-x-4 font-semibold"><span>{words}{p.beyond && `, ${t`far away`}`}</span><span className="font-normal text-mute">{t`Usual here: ${rangeWords(v)}`}</span></p>
        </div>
    );
}

export function OneValue({ v }: { v: PlainValue }) {
    // Without the year, so they fit on a phone. The years stand above.
    const labels = v.past.map((p) => day(p.day).replace(/ \d{4}$/, ''));
    const years = [...new Set([v.past[0], v.past.at(-1)].map((p) => p?.day.slice(0, 4)))].join(', ');
    const series = [{ name: v.name, values: v.past.map((p) => p.value) }];
    return (
        <li className="rounded-2xl border-[1.5px] border-line p-4">
            <p className="flex flex-wrap items-baseline justify-between gap-x-4"><b className="font-head text-xl break-words">{v.name}</b><span className="font-head text-2xl font-bold break-words">{v.value} <span className="text-base font-normal">{v.unit}</span></span></p>
            {v.about && <p className="break-words text-mute">{say(v.about)}</p>}
            <NumberLine v={v} />
            {v.past.length > 1 && <ChartCard title={t`${v.name} over time`} note={`${t`Results that you have seen`}, ${years}, ${v.unit}`} first={t`Day`} labels={labels} series={series} className="mt-4 !rounded-none !border-0 !p-0"><LineChart label={t`${v.name} over time`} labels={labels} series={series} from={Math.floor(Math.min(...series[0]!.values) * 0.8)} /></ChartCard>}
        </li>
    );
}

interface Letter { head: HeadKey | null; next: NextKey | null; nextOn: string | null; advice: string; by: string; lang: TalkLang }
/** What stands on top: how it looks, what the doctor says, and what comes next. The doctor sees the same before it goes out. */
export function LetterTop({ l, voice }: { l: Letter; voice?: { src: string; seconds: number } | null }) {
    const aloud = useAloud(l.lang);
    const h = l.head && heads[l.head];
    const step = l.next && nexts[l.next];
    // Our own words are read only when they are in the language of that voice.
    const all = [...(l.lang === 'en' && h ? [`${h.title}.`, h.note] : []), l.advice, ...(l.lang === 'en' && step ? [`${step.title}${l.nextOn ? `, ${day(l.nextOn)}` : ''}.`] : [])].join('\n');
    return (
        <>
            {h && l.head && <section data-area={h.area} className="flex items-start gap-4 rounded-3xl bg-k-tint p-5 lg:p-7"><IconBox icon={headIcons[l.head]} area={h.area} /><div className="min-w-0"><h2 className="text-3xl">{say(h.title)}</h2><p className="mt-1 text-lg">{say(h.note)}</p></div></section>}
            <section aria-label={t`From your doctor`} className="mt-4 rounded-3xl border-[1.5px] border-line p-5">
                <p lang={l.lang} className="text-xl break-words whitespace-pre-line">{l.advice}</p><p className="mt-2 text-mute">{l.by}{l.lang !== 'en' && `, ${talkLangs[l.lang]}`}</p>
                {(voice || aloud.can) && <div className="mt-4 flex flex-wrap items-start gap-2.5 max-sm:*:w-full">{voice && <DoctorVoice src={voice.src} seconds={voice.seconds} by={l.by} />}{aloud.can && <Button quiet icon={aloud.on ? CircleStop : Volume2} className="min-h-14" onClick={() => (aloud.on ? aloud.stop() : aloud.read(all))}>{aloud.on ? t`Stop` : t`Read it to me`}</Button>}</div>}
            </section>
            {step && l.next !== 'none' && <section aria-label={t`What comes next`} data-area="day" className="mt-4 flex items-center gap-4 rounded-3xl bg-k-tint p-5"><IconBox icon={l.next === 'call' ? Phone : CalendarClock} area="day" /><p className="min-w-0"><span className="block text-mute">{t`What comes next`}</span><b className="font-head text-xl">{say(step.title)}{l.nextOn && `, ${day(l.nextOn)}`}</b></p></section>}
        </>
    );
}

/** Questions and answers about one result. */
export const PlainLines = ({ lines }: { lines: PlainLine[] }) => (
    <ol className="grid gap-2.5" aria-label={t`Questions and answers`}>{lines.map((l) => <li key={l.id} className={`max-w-[92%] rounded-2xl p-3.5 ${l.mine ? 'justify-self-end bg-k-tint' : 'justify-self-start border-[1.5px] border-line'}`}><p className="break-words whitespace-pre-line">{l.words}</p><p className="mt-1 text-mute">{l.name}{l.phone && t`, on the phone`}, {when(l.at)}</p></li>)}</ol>
);

export const Again = () => <p className="flex items-start gap-3 rounded-3xl bg-[#fff1cf] p-4 text-lg"><CircleAlert aria-hidden className="mt-1 shrink-0" /><span><b>{t`This result is looked at again.`}</b> {t`Your centre calls you if something changes.`}</span></p>;
