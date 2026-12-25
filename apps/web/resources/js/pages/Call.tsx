import { interpreterPromises, type Want } from '@bwm/domain/room';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Check, HeartHandshake } from 'lucide-react';
import { useEffect } from 'react';
import { CallStage } from '@/kit/CallStage';
import { MiniFlower } from '@/kit/Flower';
import { Button } from '@/kit/ui';

/** Before an interpreter hears anything. */
function PromiseFirst({ centre, other }: { centre: string; other: string }) {
    const form = useForm({ all: false as boolean });
    // This page always loads afresh, so the hint comes with the page.
    const hint = usePage<{ errors: Record<string, string> }>().props.errors.all;
    return (
        <form noValidate onSubmit={(e) => { e.preventDefault(); form.post('/call/promise'); }} className="grid gap-4">
            <section className="hero rounded-3xl p-6"><p>{centre}</p><h1 className="text-3xl">{other} needs you to translate</h1><p className="mt-1 text-lg">Read these four points first. It takes half a minute.</p></section>
            <ul className="grid gap-3 rounded-3xl border-[1.5px] border-line p-5">{interpreterPromises.map((p) => <li key={p.title} className="flex items-start gap-3"><Check aria-hidden className="mt-0.5 shrink-0 text-k" /><span><b>{p.title}.</b> {p.text}</span></li>)}</ul>
            <label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.all} onChange={(e) => { form.setData('all', e.target.checked); }} className="!size-6 !min-h-0 shrink-0" />I promise all four</label>
            {hint && !form.data.all && <p role="alert" className="font-semibold text-bad">{hint}</p>}
            <Button type="submit" icon={HeartHandshake} className="min-h-14 text-xl" disabled={form.processing}>Go on</Button>
        </form>
    );
}

/** The call alone, opened out of a phone app, or by an interpreter. The chat stays in the app. */
export default function Call({ side, open, waits, promised, want, centre, other }: { side: 'patient' | 'staff' | 'interpreter'; open: boolean; waits: boolean; promised: boolean; want: Want | null; centre: string; other: string }) {
    const translates = side === 'interpreter';
    const early = open && translates && promised && waits;
    useEffect(() => { if (!early) return; const t = window.setInterval(() => router.reload(), 4000); return () => window.clearInterval(t); }, [early]);
    return (
        <main data-area="money" className="mx-auto grid min-h-dvh max-w-3xl content-center gap-4 p-4">
            <Head title="Call" />
            {open && !promised ? <PromiseFirst centre={centre} other={other} /> : early ? <section aria-live="polite" className="hero grid justify-items-center gap-3 rounded-3xl p-7 text-center"><MiniFlower /><h1 className="text-3xl">A moment, please</h1><p className="text-lg">{other} opens the room soon. Leave this page open.</p></section>
                : open && want && want !== 'chat' ? <>
                    <div><p className="text-mute">{centre}</p><h1 className="text-3xl">{translates ? 'You translate' : side === 'staff' ? 'Your patient' : 'Your online visit'}</h1></div>
                    <CallStage base="/call" want={want} other={other} third={translates ? 'The patient' : 'The interpreter'} voiceOnly={translates} startLabel={want === 'video' ? 'Start the video' : 'Start talking'} note="Nobody sees or hears you before you tap." />
                    <p className="text-mute">{translates ? 'Let each person finish, then say all of it. When you are done, leave the call and close this page.' : 'When you are done, leave the call and close this page. The app is still open behind it.'}</p>
                </> : <section className="hero grid justify-items-center gap-3 rounded-3xl p-7 text-center"><MiniFlower /><h1 className="text-3xl">This call is not open</h1><p className="text-lg">{translates ? 'The visit is over, or nobody needs you any more. Thank you.' : 'The link works once, for two minutes. Go back to the app and tap the call again.'}</p></section>}
        </main>
    );
}
