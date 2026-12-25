import { freshLine, judgeLine, mayShowAgain, type LineMemory, type Ticket } from '@bwm/domain/room';
import { useCallback, useEffect, useRef, useState } from 'react';
import { ask } from '../ask';
import type { Message } from '../ui';
import type { Connect, Line, Note } from './types';

type Phase = 'off' | 'opening' | 'on' | 'again' | 'closed';
const look = { width: { ideal: 640 }, height: { ideal: 480 }, frameRate: { max: 24 }, facingMode: 'user' };

/** Camera and microphone of this device, with words for a person when it does not work. */
export async function openMedia(picture: boolean): Promise<{ stream: MediaStream } | { message: Message }> {
    if (!navigator.mediaDevices?.getUserMedia) return { message: { kind: 'stopped', title: 'This browser cannot call', text: 'Open the page in Chrome, Safari, Edge or Firefox. You can still write here.' } };
    try {
        return { stream: await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true }, video: picture ? look : false }) };
    } catch (e) {
        const blocked = e instanceof DOMException && e.name === 'NotAllowedError';
        // No camera, or somebody else uses it: go on with the voice.
        if (picture && !blocked) return openMedia(false);
        return { message: blocked ? { kind: 'stopped', title: 'The microphone is blocked', text: 'Tap the lock or camera sign next to the address, allow it, and try again. You can also write.' } : { kind: 'stopped', title: 'No microphone found', text: 'Connect one, or close the other app that uses it. You can still write here.' } };
    }
}

/** The call on one page. On a weak line the pictures go off by themselves and the voice stays. */
export function useLine(base: string, wantsPicture: boolean) {
    const [phase, setPhase] = useState<Phase>('off');
    const [other, setOther] = useState(false);
    const [mine, setMine] = useState<MediaStream | null>(null);
    const [theirs, setTheirs] = useState<{ stream: MediaStream; picture: boolean } | null>(null);
    const [third, setThird] = useState<MediaStream | null>(null);
    const [mic, setMic] = useState(true);
    const [memory, setMemory] = useState<LineMemory>(freshLine(wantsPicture));
    const [message, setMessage] = useState<Message | null>(null);
    const [since, setSince] = useState<number | null>(null);
    const [practice, setPractice] = useState(false);
    const line = useRef<Line | null>(null);
    const media = useRef<MediaStream | null>(null);
    const now = useRef(memory);
    const weak = useRef(false);
    const comes = useRef(false);

    const stopPicture = useCallback(() => { media.current?.getVideoTracks().forEach((t) => { t.stop(); media.current?.removeTrack(t); }); setMine(media.current && new MediaStream(media.current.getTracks())); }, []);
    const keep = useCallback((m: LineMemory) => { now.current = m; setMemory(m); }, []);
    const end = useCallback((as: Phase) => {
        line.current?.leave(); line.current = null;
        media.current?.getTracks().forEach((t) => t.stop()); media.current = null;
        setMine(null); setTheirs(null); setThird(null); setOther(false); setSince(null); setPhase(as);
    }, []);

    const sample = useCallback((s: 'good' | 'weak' | 'gone') => {
        const before = now.current;
        let after = judgeLine(before, weak.current ? 'weak' : s);
        // Own camera off, but their picture still fills a weak line.
        const theirsToo = !before.dropped && before.picture === 'off' && after.bad >= 3 && comes.current;
        if (theirsToo) after = { ...after, bad: 0, dropped: true, voiceWeak: false };
        keep(after);
        if (theirsToo || (before.picture === 'on' && after.picture === 'off')) {
            stopPicture();
            void line.current?.send(null);
            line.current?.spare(true);
            void ask('POST', `${base}/dropped`, {});
        }
    }, [base, keep, stopPicture]);

    const start = useCallback(async () => {
        setPhase('opening'); setMessage(null);
        const got = await ask<Ticket>('POST', `${base}/ticket`, {});
        if (!got.ok) { setMessage(got.message); setPhase('off'); return; }
        const ticket = got.data;
        const opened = await openMedia(ticket.video);
        if ('message' in opened) { setMessage(opened.message); setPhase('off'); return; }
        media.current = opened.stream;
        setMine(opened.stream);
        const voice = opened.stream.getAudioTracks()[0]!;
        const picture = opened.stream.getVideoTracks()[0] ?? null;
        keep(freshLine(picture !== null));
        try {
            const way: { connect: Connect } = ticket.kind === 'test' ? await import('./direct') : await import('./livekit');
            line.current = await way.connect(ticket, voice, picture, {
                other: (here) => { setOther(here); if (here) setSince((s) => s ?? Date.now()); },
                theirs: (stream, shows) => { comes.current = shows; setTheirs({ stream, picture: shows }); },
                third: (stream) => setThird(stream && new MediaStream(stream.getTracks())),
                sample, state: (s) => { if (s === 'closed') end('closed'); else setPhase(s); },
            }, async (note: Note | null, after) => { const r = await ask<{ at: number; notes: Note[] }>('POST', `${base}/notes`, { after, ...(note ? { note } : {}) }); // The door is shut, for example because somebody sent us out.
                return r.ok ? r.data : r.gone ? { at: after, notes: [{ kind: 'closed' }] } : null; });
            setPractice(ticket.kind === 'test');
        } catch (e) {
            end('off');
            setMessage(e instanceof Error && e.message === 'old' ? { kind: 'stopped', title: 'This browser is too old', text: 'It cannot lock the call. Update it, or go on by chat or phone.' } : { kind: 'failed', title: 'The call did not start', text: 'Look at your internet and try again. You can go on by chat or phone.' });
        }
    }, [base, end, keep, sample]);

    const setPicture = async (on: boolean) => {
        if (!on) { stopPicture(); await line.current?.send(null); keep({ ...now.current, picture: 'off', dropped: false }); return; }
        const got = await navigator.mediaDevices.getUserMedia({ video: look }).catch(() => null);
        const track = got?.getVideoTracks()[0];
        if (!track || !media.current || !line.current) { setMessage({ kind: 'stopped', title: 'The camera does not open', text: 'Allow it next to the address of the page, or close the other app that uses it.' }); return; }
        media.current.addTrack(track);
        setMine(new MediaStream(media.current.getTracks()));
        line.current.spare(false);
        await line.current.send(track);
        keep(freshLine(true));
    };
    const setVoice = (on: boolean) => { media.current?.getAudioTracks().forEach((t) => { t.enabled = on; }); setMic(on); };

    useEffect(() => {
        const bye = () => line.current?.leave();
        window.addEventListener('pagehide', bye);
        return () => { window.removeEventListener('pagehide', bye); line.current?.leave(); media.current?.getTracks().forEach((t) => t.stop()); };
    }, []);

    return {
        phase, other, mine, theirs, third, mic, memory, message, since, practice, start, setPicture, setVoice, leave: () => end('off'),
        mayShowAgain: mayShowAgain(memory), /** For teaching: plays a weak line. */ playWeak: (on: boolean) => { weak.current = on; },
    };
}
export type LineOnPage = ReturnType<typeof useLine>;
