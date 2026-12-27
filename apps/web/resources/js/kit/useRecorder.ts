import { mostMinutes } from '@bwm/domain/ai-note';
import { useEffect, useRef, useState } from 'react';
import { openMedia } from './line/useLine';
import type { Message } from './ui';

const kinds = ['audio/webm;codecs=opus', 'audio/mp4', 'audio/ogg;codecs=opus'];

/** Records speech in the memory of this page, never on the disk of the device. Small enough for a slow line: about 1.5 MB in 10 minutes. */
export function useRecorder(onDone: (sound: Blob, seconds: number) => void, { most = mostMinutes * 60, forPhones = false }: { most?: number; /** Somebody listens to it on another device: MP4 first, because old iPhones play nothing else. */ forPhones?: boolean } = {}) {
    const [on, setOn] = useState(false);
    const [seconds, setSeconds] = useState(0);
    const [loud, setLoud] = useState(0);
    const work = useRef<{ recorder: MediaRecorder; stream: MediaStream; ears: AudioContext; timer: number; keep: boolean; began: number } | null>(null);
    const done = useRef(onDone);
    useEffect(() => { done.current = onDone; });

    const stop = (keep: boolean) => { const w = work.current; if (!w || w.recorder.state === 'inactive') return; w.keep = keep; w.recorder.stop(); };
    const start = async (): Promise<Message | null> => {
        const got = await openMedia(false);
        if ('message' in got) return got.message;
        const kind = (forPhones ? ['audio/mp4;codecs=mp4a.40.2', ...kinds] : kinds).find((k) => MediaRecorder.isTypeSupported(k));
        const recorder = new MediaRecorder(got.stream, { ...(kind && { mimeType: kind }), audioBitsPerSecond: 20_000 });
        const parts: Blob[] = [];
        const ears = new AudioContext();
        const meter = ears.createAnalyser();
        ears.createMediaStreamSource(got.stream).connect(meter);
        const data = new Uint8Array(meter.fftSize);
        const began = Date.now();
        const timer = window.setInterval(() => {
            meter.getByteTimeDomainData(data);
            setLoud(Math.min(100, Math.max(...data.map((x) => Math.abs(x - 128))) * 2));
            const now = Math.floor((Date.now() - began) / 1000);
            setSeconds(now);
            if (now >= most) stop(true);
        }, 200);
        work.current = { recorder, stream: got.stream, ears, timer, keep: true, began };
        recorder.ondataavailable = (e) => { if (e.data.size) parts.push(e.data); };
        recorder.onstop = () => {
            const w = work.current;
            window.clearInterval(timer);
            got.stream.getTracks().forEach((t) => t.stop());
            void ears.close();
            work.current = null;
            setOn(false); setLoud(0);
            if (w?.keep) done.current(new Blob(parts, { type: recorder.mimeType.split(';')[0] }), Math.round((Date.now() - began) / 1000));
        };
        recorder.start(1000);
        setSeconds(0); setOn(true);
        return null;
    };
    // Leaving the page stops the microphone, and nothing is sent.
    useEffect(() => () => stop(false), []);
    return { on, seconds, loud, start, stop };
}
