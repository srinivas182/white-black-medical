import { say as sayIt, t as tr } from '@bwm/domain/words';
import { consentPoints, consentVersion, wants, type MyRoom, type Want } from '@bwm/domain/room';
import { router } from '@inertiajs/react';
import { Camera, Check, Clock, HeartHandshake, MapPin, MessageCircle, Mic, Phone, Video } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { CallStage } from '@/kit/CallStage';
import { MeetInterpreter } from '@/kit/interpreter';
import { openMedia } from '@/kit/line/useLine';
import { money } from '@/kit/money';
import { Emergency, MyShell, shortDay, type MyVisit } from '@/kit/MyShell';
import { RoomChat } from '@/kit/RoomChat';
import { Button, Card, Choice, Field, Notice, type Message } from '@/kit/ui';
import { useRoom } from '@/kit/useRoom';

const icons = { video: Video, voice: Mic, chat: MessageCircle } as const;

/** See and hear yourself before anybody else does. Nothing is sent. */
function Mirror({ picture }: { picture: boolean }) {
    const [stream, setStream] = useState<MediaStream | null>(null);
    const [loud, setLoud] = useState(0);
    const [message, setMessage] = useState<Message | null>(null);
    const box = useRef<HTMLVideoElement>(null);
    useEffect(() => {
        if (!stream) return;
        if (box.current) { box.current.srcObject = stream; void box.current.play().catch(() => undefined); }
        const ears = new AudioContext();
        const meter = ears.createAnalyser();
        ears.createMediaStreamSource(stream).connect(meter);
        const data = new Uint8Array(meter.fftSize);
        const timer = window.setInterval(() => { meter.getByteTimeDomainData(data); setLoud(Math.min(100, Math.max(...data.map((x) => Math.abs(x - 128))) * 2)); }, 150);
        return () => { window.clearInterval(timer); void ears.close(); stream.getTracks().forEach((t) => t.stop()); };
    }, [stream]);
    const start = async () => { const got = await openMedia(picture); if ('message' in got) setMessage(got.message); else { setMessage(null); setStream(got.stream); } };
    return (
        <div>
            <Notice message={message} />
            {!stream ? <Button quiet icon={picture ? Camera : Mic} className="max-sm:w-full" onClick={() => void start()}>{picture ? tr`Try camera and microphone` : tr`Try the microphone`}</Button> : (
                <div className="flex flex-wrap items-center gap-4 rounded-2xl bg-k-tint p-3">
                    {stream.getVideoTracks().length > 0 && <video ref={box} autoPlay playsInline muted aria-label={tr`Your own picture`} className="w-40 -scale-x-100 rounded-2xl bg-black" />}
                    <div className="min-w-48 flex-1"><p id="loud"><b>{tr`Say something.`}</b>{' '}{tr`The bar has to move.`}</p><div role="meter" aria-labelledby="loud" aria-valuemin={0} aria-valuemax={100} aria-valuenow={loud} className="mt-2 h-4 overflow-hidden rounded-full bg-white"><div className="h-full bg-k transition-[width]" style={{ width: `${loud}%` }} /></div></div>
                    <Button quiet className="!min-h-11" onClick={() => setStream(null)}>{tr`It works`}</Button>
                </div>
            )}
        </div>
    );
}

function Agree({ room, who, step, errors, busy, fixed }: { room: MyRoom; who: string } & Pick<ReturnType<typeof useRoom<MyRoom>>, 'step' | 'errors' | 'busy' | 'fixed'>) {
    const [t, setT] = useState<{ want: Want | ''; place: string; reach: string; agree: boolean }>({ want: room.want ?? (room.ways.length === 1 ? room.ways[0]! : ''), place: room.place, reach: '', agree: false });
    return (
        <form noValidate className="mt-4 grid items-start gap-4 lg:grid-cols-2" onSubmit={(e) => { e.preventDefault(); void step('agree', { ...t, version: consentVersion }).then((ok) => ok && window.scrollTo(0, 0)); }}>
            <Card area="control" title={tr`Before you begin`} note={tr`For ${who}, with ${room.doctor}${room.registered ? ` (${room.registered})` : ''}`}>
                <ul className="grid gap-3">{consentPoints.map((p) => <li key={p.title} className="flex items-start gap-3"><Check aria-hidden className="mt-0.5 shrink-0 text-k" /><span><b>{sayIt(p.title)}.</b> {sayIt(p.text)}</span></li>)}</ul>
                {room.paidAhead ? <p className="mt-3 rounded-2xl bg-k-tint p-3.5"><b>{tr`You have paid ahead.`}</b>{' '}{tr`This visit comes off ${room.paidAhead}.`}</p> : room.price !== null && <p className="mt-3 rounded-2xl bg-k-tint p-3.5">{tr`Price today:`}{' '}<b>{money(room.price)}</b>{tr`. You pay the centre, not us.`}</p>}
                <label className="mt-3 flex min-h-11 items-start gap-3 font-normal"><input type="checkbox" checked={t.agree} onChange={(e) => { setT({ ...t, agree: e.target.checked }); fixed('agree'); }} className="mt-1 !size-5 shrink-0" /><b>{tr`I have read this and I agree to an online visit`}</b></label>
                {errors.agree && <p role="alert" className="mt-1 font-semibold text-bad">{errors.agree}</p>}
            </Card>
            <Card area="money" title={tr`How do you want to talk?`} note={tr`You can always write and send photos too.`}>
                <div className="grid gap-2.5">{room.ways.map((w) => <Choice key={w} icon={icons[w]} on={t.want === w} title={sayIt(wants[w].title)} note={sayIt(wants[w].note)} onPick={() => { setT({ ...t, want: w }); fixed('want'); }} />)}</div>
                {errors.want && <p role="alert" className="mt-1 font-semibold text-bad">{errors.want}</p>}
                {t.want !== '' && t.want !== 'chat' && room.calls && <div className="mt-3"><Mirror key={t.want} picture={t.want === 'video'} /></div>}
                <div className="mt-4 grid gap-4">
                    <Field label={tr`Where are you now?`} unit={tr`street and town`} htmlFor="place" error={errors.place}><input id="place" autoComplete="street-address" maxLength={200} value={t.place} onChange={(e) => { setT({ ...t, place: e.target.value }); fixed('place'); }} placeholder={tr`So we can send help, if you need it`} /></Field>
                    <Field label={tr`Another phone near you`} unit={tr`if you want`} htmlFor="reach" error={errors.reach}><input id="reach" type="tel" autoComplete="off" maxLength={30} value={t.reach} onChange={(e) => { setT({ ...t, reach: e.target.value }); fixed('reach'); }} /></Field>
                </div>
                <Button type="submit" icon={HeartHandshake} className="mt-4 min-h-14 w-full" disabled={busy}>{tr`Go to the waiting room`}</Button>
            </Card>
        </form>
    );
}

const after = { enough: 'Read below what the doctor wrote to you. The advice stands in your health passport when the note is signed.', come: 'Please book a visit at the centre. The doctor needs to see you there.', help: 'Go to the emergency now, or wait for the ambulance as the doctor said.', broken: 'The line did not work. The centre calls you, or book a new time.' } as const;

export default function Online({ visit: v, room: first }: { visit: MyVisit; room: MyRoom }) {
    const base = `/me/visits/${v.link}/${v.id}/online`;
    const { room, step, message, errors, busy, away, fixed } = useRoom<MyRoom>(base, first);
    const [changing, setChanging] = useState(false);
    const heads: Record<MyRoom['state'], [string, string]> = {
        early: [tr`The waiting room opens at ${room.opens}`, tr`Your visit is ${shortDay(v.day)} at ${v.time}. Come back then, this page opens it by itself.`],
        ask: [tr`Read this first`, tr`It takes one minute. Then you wait here, not in a queue.`],
        waits: [room.there ? tr`${room.doctor} sees that you are here` : tr`You are in the waiting room`, tr`Your time is ${v.time}. Leave this page open. You can write already.`],
        open: [room.want === 'chat' ? tr`${room.doctor} is in the chat` : tr`${room.doctor} is ready for you`, room.want === 'chat' ? tr`Write below. The answer comes here.` : room.calls ? tr`Tap the green button to talk.` : tr`The doctor calls your phone. You can write here too.`],
        over: [tr`The visit is finished`, room.ended ? sayIt(after[room.ended]) : tr`Thank you.`],
        closed: [tr`This visit is closed`, tr`The time is over, or it was cancelled. Book a new time, or call the centre.`],
    };
    const talks = room.state === 'open' && room.calls && room.want !== null && room.want !== 'chat';
    return (
        <MyShell at="visits" title={tr`Online visit`} under={v.centre}>
            {room.state !== 'over' && <Emergency numbers={room.emergency} />}
            <section aria-live="polite" data-area={room.state === 'open' ? 'money' : undefined} className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{heads[room.state][0]}</h2><p className="mt-1.5 text-lg">{heads[room.state][1]}</p></div>
                {room.state === 'early' && <Clock size={44} aria-hidden />}
                {(room.state === 'closed' || room.ended === 'come' || room.ended === 'broken') && <Button className="max-sm:w-full" onClick={() => router.visit(`/me/book/${v.centreId}`)}>{tr`Book a visit`}</Button>}
            </section>
            {away && <p role="alert" className="mt-4 rounded-3xl bg-[#fff1cf] p-4"><b>{tr`No internet at the moment.`}</b>{' '}{tr`We try again by ourselves.`}</p>}
            <div className="mt-4"><Notice message={message} /></div>
            {['waits', 'open'].includes(room.state) && room.interpreter && <div className="mb-4"><MeetInterpreter now={room.interpreter} doctor={room.doctor} step={step} busy={busy} /></div>}
            {(room.state === 'ask' || changing) && <Agree room={room} who={v.who} step={async (p, b) => { const ok = await step(p, b); if (ok) setChanging(false); return ok; }} errors={errors} busy={busy} fixed={fixed} />}
            {!changing && ['waits', 'open', 'over'].includes(room.state) && (
                <div className={`grid items-start gap-4 ${talks ? 'lg:grid-cols-[1.4fr_1fr]' : 'lg:max-w-4xl'}`}>
                    {talks && room.want && <CallStage key={room.want} base={base} want={room.want} other={room.doctor} third={room.interpreter ? tr`${room.interpreter.name}, interpreter,` : undefined} phone={room.phone} startLabel={room.want === 'video' ? tr`Start the video` : tr`Start talking`} note={tr`Nobody sees or hears you before you tap.`} />}
                    <Card area="store" title={tr`Write and send photos`} note={room.state === 'over' ? tr`Kept in your file at the centre` : tr`Only your care team reads this`}>
                        <RoomChat base={base} lines={room.lines} mayWrite={room.mayWrite} other={room.doctor} error={errors.words ?? errors.picture} onSend={(b) => step('lines', b)} />
                    </Card>
                    {room.mayWrite && (
                        <Card title={tr`Good to know`} className={talks ? 'lg:col-span-2' : ''}>
                            <ul className="grid gap-2.5">
                                <li className="flex items-start gap-3"><MapPin aria-hidden className="mt-0.5 shrink-0" /><span>{tr`You said you are here:`}{' '}<b className="break-words">{room.place}</b></span></li>
                                <li className="flex items-start gap-3"><HeartHandshake aria-hidden className="mt-0.5 shrink-0" /><span>{tr`Keep your ID and your medicines next to you. A quiet, light place is best.`}</span></li>
                                {room.phone && <li className="flex items-start gap-3"><Phone aria-hidden className="mt-0.5 shrink-0" /><span>{tr`If nothing works:`}{' '}<a href={`tel:${room.phone}`} className="inline-flex min-h-11 items-center font-bold underline underline-offset-4">{room.phone}</a></span></li>}
                                {room.agreed && <li className="flex items-start gap-3"><Check aria-hidden className="mt-0.5 shrink-0" /><span>{tr`You agreed on ${room.agreed.at}. You can stop at any time and come in instead.`}</span></li>}
                            </ul>
                            <Button quiet className="mt-3 max-sm:w-full" onClick={() => setChanging(true)}>{tr`Change how we talk, or the place`}</Button>
                        </Card>
                    )}
                </div>
            )}
            <Button quiet className="mt-4 max-sm:w-full" onClick={() => router.visit(`/me/visits/${v.link}/${v.id}`)}>{tr`Back to the visit`}</Button>
        </MyShell>
    );
}
