import { land } from '@bwm/domain/place';
import { Head } from '@inertiajs/react';
import { Volume2, VolumeX } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { OwnLogo, ownStyle, type OwnLook } from '@/kit/look';
import { Logo } from '@/kit/Shell';

interface Data { centre: string; look: OwnLook; called: { number: number; where: string; at: number }[]; waiting: number; code: string; time: string }

/** Says the number, for people who cannot see the screen. The browser needs one tap before it may make a sound. */
function speak(number: number, where: string) {
    if (!('speechSynthesis' in window)) return;
    const words = new SpeechSynthesisUtterance(`Number ${number}. Please go to ${where}.`);
    words.lang = land().speech; words.rate = 0.85;
    window.speechSynthesis.speak(words);
}

/** For a television: read from five metres, no menu, no sign-in, no names of patients. */
export default function Screen({ data: first, code }: { data: Data | null; code: string | null }) {
    const [data, setData] = useState(first);
    const [lost, setLost] = useState(false);
    const [sound, setSound] = useState(false);
    const said = useRef(new Set(first?.called.map((c) => `${c.number}-${c.at}`)));
    const was = useRef(first !== null);

    useEffect(() => {
        const look = async () => {
            try {
                const answer = await fetch('/screen/state', { headers: { Accept: 'application/json' } });
                if (!answer.ok) throw new Error();
                const now = ((await answer.json()) as { data: Data | null }).data;
                setLost(false);
                // Taken off by the centre: the page loads again and shows a new code.
                if (now === null && was.current) window.location.reload();
                was.current = now !== null;
                setData(now);
            } catch { setLost(true); }
        };
        const timer = setInterval(() => void look(), 4000);
        // The code lives for 30 minutes. A television stays on for days.
        const fresh = setInterval(() => { if (!was.current) window.location.reload(); }, 25 * 60_000);
        return () => { clearInterval(timer); clearInterval(fresh); };
    }, []);
    useEffect(() => {
        for (const c of data?.called ?? []) {
            const key = `${c.number}-${c.at}`;
            if (said.current.has(key)) continue;
            said.current.add(key);
            if (sound) speak(c.number, c.where);
        }
    }, [data, sound]);

    if (!data) {
        return (
            <main data-area="centres" className="hero grid min-h-dvh place-items-center p-6 text-center">
                <Head title="Screen" />
                <div>
                    <span className="mx-auto mb-5 block w-fit rounded-3xl bg-ink p-4"><Logo size={72} /></span>
                    <h1 className="text-3xl lg:text-5xl">Connect this screen</h1>
                    <p data-testid="screen-code" className="num my-6 text-6xl tracking-[0.12em] text-k-ink lg:text-9xl">{code?.slice(0, 3)} {code?.slice(3)}</p>
                    <p className="mx-auto max-w-[34ch] text-xl lg:text-2xl">At the desk: open Queue, type these letters and tap Connect the screen.</p>
                </div>
            </main>
        );
    }
    const [now, ...before] = data.called;
    return (
        <main data-area="support" style={ownStyle(data.look.colour)} className="flex min-h-dvh flex-col bg-white p-4 lg:p-8">
            <Head title={data.centre} />
            <header className="mb-4 flex items-center gap-4 lg:mb-6">{data.look.logo ? <OwnLogo logo={data.look.logo} className="h-12 max-w-24 !p-0 lg:h-20 lg:max-w-72" /> : <span className="rounded-2xl bg-ink p-2"><Logo size={44} /></span>}<h1 className="min-w-0 flex-1 text-2xl break-words lg:text-5xl">{data.centre}</h1><button type="button" aria-pressed={sound} onClick={() => { if (!sound) speak(now?.number ?? 1, now?.where ?? 'the desk'); setSound(!sound); }} aria-label={sound ? 'Turn the voice off' : 'Turn the voice on'} className={`grid size-14 shrink-0 place-items-center rounded-full ${sound ? 'bg-k text-white' : 'bg-k-tint text-k-ink'}`}>{sound ? <Volume2 size={28} aria-hidden /> : <VolumeX size={28} aria-hidden />}</button><span className="num text-3xl lg:text-6xl">{data.time}</span></header>
            {lost && <p role="alert" className="mb-4 rounded-2xl bg-[#fff1cf] p-4 text-xl font-semibold">No connection. Please listen for your number.</p>}
            <div className="grid flex-1 gap-4 lg:grid-cols-[1.7fr_1fr] lg:gap-6">
                <section aria-live="assertive" className="hero grid place-items-center rounded-[2.5rem] p-6 text-center">
                    {now ? <div><p className="text-2xl lg:text-4xl">Number</p><p className="num text-[8rem] leading-none text-k-ink lg:text-[17rem]">{now.number}</p><p className="mt-2 font-head text-4xl font-bold lg:text-7xl">{now.where}</p></div> : <p className="font-head text-4xl font-bold lg:text-6xl">Welcome. Please take a seat.</p>}
                </section>
                <div className="flex flex-col gap-4 lg:gap-6">
                    <ul className={`grid content-start gap-3 empty:hidden ${before.length ? 'flex-1' : ''}`}>{before.slice(0, 4).map((c) => <li key={c.number} className="flex items-center justify-between gap-4 rounded-3xl bg-[#f1f4fa] px-6 py-3 lg:py-5"><span className="num text-4xl lg:text-7xl">{c.number}</span><span className="text-right font-head text-2xl font-bold lg:text-4xl">{c.where}</span></li>)}</ul>
                    <p className={`grid content-center rounded-3xl bg-[#fff1cf] p-5 text-xl lg:text-3xl ${before.length ? '' : 'flex-1'}`}><span>{data.waiting === 0 ? 'Nobody is waiting.' : `${data.waiting} ${data.waiting === 1 ? 'person is' : 'people are'} waiting.`} People who cannot wait go first.</span></p>
                    <p data-area={data.look.colour ? undefined : 'centres'} className={`flex flex-wrap items-center justify-between gap-3 rounded-3xl bg-k-tint p-5 text-xl lg:text-2xl ${before.length ? '' : 'flex-1'}`}><span className="flex-1">Booked? Check in on your phone with</span><b className="num text-5xl text-k-ink lg:text-7xl">{data.code}</b></p>
                </div>
            </div>
            <p className="mt-4 text-center text-xl lg:text-2xl"><b>Do you feel worse? Tell the desk at once.</b></p>
        </main>
    );
}
