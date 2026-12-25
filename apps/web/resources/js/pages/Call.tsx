import type { Want } from '@bwm/domain/room';
import { Head } from '@inertiajs/react';
import { CallStage } from '@/kit/CallStage';
import { MiniFlower } from '@/kit/Flower';

/** The call alone, opened out of a phone app. The chat stays in the app. */
export default function Call({ side, open, want, centre, other }: { side: 'patient' | 'staff'; open: boolean; want: Want | null; centre: string; other: string }) {
    return (
        <main data-area="money" className="mx-auto grid min-h-dvh max-w-3xl content-center gap-4 p-4">
            <Head title="Call" />
            {open && want && want !== 'chat' ? <>
                <div><p className="text-mute">{centre}</p><h1 className="text-3xl">{side === 'staff' ? 'Your patient' : 'Your online visit'}</h1></div>
                <CallStage base="/call" want={want} other={other} startLabel={want === 'video' ? 'Start the video' : 'Start talking'} note="Nobody sees or hears you before you tap." />
                <p className="text-mute">When you are done, leave the call and close this page. The app is still open behind it.</p>
            </> : <section className="hero grid justify-items-center gap-3 rounded-3xl p-7 text-center"><MiniFlower /><h1 className="text-3xl">This call is not open</h1><p className="text-lg">The link works once, for two minutes. Go back to the app and tap the call again.</p></section>}
        </main>
    );
}
