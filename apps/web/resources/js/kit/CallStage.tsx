import { t } from '@bwm/domain/words';
import { clock, type Want } from '@bwm/domain/room';
import { Camera, CameraOff, Mic, MicOff, Phone, PhoneCall, PhoneOff, SignalLow, UserRound } from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { useLine } from './line/useLine';
import { Button, Notice } from './ui';

function Picture({ stream, muted, className, label }: { stream: MediaStream; muted?: boolean; className: string; label: string }) {
    const box = useRef<HTMLVideoElement>(null);
    useEffect(() => { const v = box.current; if (v && v.srcObject !== stream) { v.srcObject = stream; void v.play().catch(() => undefined); } });
    return <video ref={box} autoPlay playsInline muted={muted} aria-label={label} className={className} />;
}
/** The sound has its own place, so it goes on when the picture is off. */
function Sound({ stream }: { stream: MediaStream }) {
    const box = useRef<HTMLAudioElement>(null);
    useEffect(() => { const a = box.current; if (a && a.srcObject !== stream) { a.srcObject = stream; void a.play().catch(() => undefined); } });
    return <audio ref={box} autoPlay />;
}
function Time({ since }: { since: number }) {
    const [, again] = useState(0);
    useEffect(() => { const t = window.setInterval(() => again((n) => n + 1), 1000); return () => window.clearInterval(t); }, []);
    return <span className="num">{clock((Date.now() - since) / 1000)}</span>;
}
function Round({ on, icon, label, bad, onClick }: { on?: boolean; icon: ReactNode; label: string; bad?: boolean; onClick: () => void }) {
    return <button type="button" aria-pressed={on} aria-label={label} title={label} onClick={onClick} className={`grid size-14 place-items-center rounded-full ${bad ? 'bg-bad text-white' : on === false ? 'bg-white text-ink' : 'bg-white/20 text-white'}`}>{icon}</button>;
}

/** The call: large picture of the other side, small one of the own side, four buttons. */
export function CallStage({ base, want, other, phone, startLabel, note, third, voiceOnly, children }: { /** Who else is in the call, for example the interpreter. */ third?: string; /** An interpreter shows no picture. */ voiceOnly?: boolean; base: string; want: Want; other: string; /** When nothing else works. */ phone?: string | null; startLabel: string; note: string; children?: ReactNode }) {
    const l = useLine(base, want === 'video');
    const live = l.phase === 'on' || l.phase === 'again';
    const shows = l.theirs?.picture && !l.memory.dropped ? l.theirs.stream : null;
    const said = l.phase === 'again' ? t`The line is gone. We try again by ourselves.` : !l.other ? t`${other} is not in the call yet` : l.memory.dropped ? t`Voice only, because the line is weak` : '';
    return (
        <section aria-label={t`Call`}>
            <Notice message={l.message} />
            <div className="relative overflow-hidden rounded-3xl bg-[#131c3a] text-white">
                {live && l.theirs && <Sound stream={l.theirs.stream} />}
                {live && l.third && <Sound stream={l.third} />}
                <div className="grid aspect-[4/3] max-h-[62vh] w-full place-items-center max-sm:aspect-[3/4]">
                    {live && shows ? <Picture stream={shows} muted className="size-full object-contain" label={t`Picture of ${other}`} /> : (
                        <div className="grid justify-items-center gap-3 p-5 text-center">
                            <span className="grid size-24 place-items-center rounded-full bg-white/15"><UserRound size={48} aria-hidden /></span>
                            <b className="font-head text-2xl break-words">{other}</b>
                            {!live && <p className="max-w-md text-lg">{l.phase === 'closed' ? t`The call has ended.` : note}</p>}
                            {!live && l.phase !== 'closed' && <Button area="money" icon={PhoneCall} className="mt-2 min-h-16 !px-7 !text-xl" disabled={l.phase === 'opening'} onClick={() => void l.start()}>{l.phase === 'opening' ? t`One moment` : startLabel}</Button>}
                        </div>
                    )}
                </div>
                {live && l.mine && l.memory.picture === 'on' && <Picture stream={l.mine} muted className="absolute top-3 right-3 w-24 -scale-x-100 rounded-2xl border-2 border-white/70 bg-black sm:w-36" label={t`Your own picture`} />}
                {live && (
                    <div className="flex flex-wrap items-center justify-center gap-3 bg-black/35 p-3">
                        <p role="log" aria-label={t`State of the call`} className="w-full text-center font-semibold">{said || (l.since && <>{t`Connected,`}{' '}<Time since={l.since} /></>)}{third && l.third && <span className="block" data-testid="third">{t`${third} is in the call`}</span>}</p>
                        <Round on={l.mic} icon={l.mic ? <Mic aria-hidden /> : <MicOff aria-hidden />} label={l.mic ? t`Turn my microphone off` : t`Turn my microphone on`} onClick={() => l.setVoice(!l.mic)} />
                        {!voiceOnly && <Round on={l.memory.picture === 'on'} icon={l.memory.picture === 'on' ? <Camera aria-hidden /> : <CameraOff aria-hidden />} label={l.memory.picture === 'on' ? t`Turn my picture off` : t`Turn my picture on`} onClick={() => void l.setPicture(l.memory.picture !== 'on')} />}
                        <Round bad icon={<PhoneOff aria-hidden />} label={t`Leave the call`} onClick={l.leave} />
                        {children}
                    </div>
                )}
            </div>
            {live && l.memory.dropped && (
                <div className="mt-3 flex flex-wrap items-center gap-3 rounded-3xl bg-[#fff1cf] p-4">
                    <SignalLow size={28} aria-hidden className="shrink-0" />
                    <p className="min-w-52 flex-1">{l.memory.voiceWeak ? <><b>{t`The voice is weak too.`}</b>{' '}{t`Go on in the chat below${phone ? t`, or by phone` : ''}.`}</> : l.mayShowAgain ? <><b>{t`The line is better now.`}</b>{' '}{t`You can turn the picture on again.`}</> : <><b>{t`We turned the pictures off`}</b>{' '}{t`so you can hear each other. That is fine: talk on.`}</>}</p>
                    {l.memory.voiceWeak && phone && <a href={`tel:${phone}`} className="inline-flex min-h-12 items-center gap-2 rounded-2xl bg-white px-5 font-head text-[1.05rem] font-bold"><Phone size={20} aria-hidden />{phone}</a>}
                    {l.mayShowAgain && <Button icon={Camera} onClick={() => void l.setPicture(true)}>{t`Picture on again`}</Button>}
                </div>
            )}
            {live && l.practice && <Weak onPlay={l.playWeak} />}
        </section>
    );
}

/** Only with the test service, to teach what happens on a weak line. */
function Weak({ onPlay }: { onPlay: (on: boolean) => void }) {
    const [on, setOn] = useState(false);
    return <p className="mt-3 flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] border-dashed border-line p-3"><span className="min-w-52 flex-1 text-mute">{t`This is the test service, no real one.`}</span><Button quiet aria-pressed={on} className="!min-h-11" onClick={() => { setOn(!on); onPlay(!on); }}>{on ? t`Make the line good again` : t`Play a weak line`}</Button></p>;
}
