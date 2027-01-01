import { router, useForm } from '@inertiajs/react';
import { LockKeyhole, LockKeyholeOpen } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { Secret } from '@/kit/SignInParts';
import { Button, Field, IconBox } from '@/kit/ui';

/** The page before the notes. The name stands here, so nobody opens the wrong file. */
export default function CounselLock({ room, minutes, byApp, ...frame }: CentreFrame & { room: { id: string; name: string }; minutes: number; /** With the authenticator app. Else with the password. */ byApp: boolean }) {
    const form = useForm({ code: '' });
    return (
        <CentreShell at="counsel" title="Extra lock" frame={frame}>
            <section className="hero mx-auto max-w-xl rounded-3xl p-5 lg:p-7">
                <IconBox icon={LockKeyhole} />
                <h2 className="mt-3 text-3xl break-words">Private file of {room.name}</h2>
                <p className="mt-1 text-lg">{byApp ? 'Type the 6 numbers of your authenticator app.' : 'Type your password again.'} Can somebody see this screen? Then turn it first.</p>
                <form noValidate className="mt-5 grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/counsel/${room.id}/lock`, { onFinish: () => form.reset() }); }}>
                    {!byApp ? <Secret value={form.data.code} set={(v) => form.setData('code', v)} error={form.errors.code} /> : <Field label="Code from the app" htmlFor="code" error={form.errors.code}><input id="code" className="num !text-2xl" autoFocus autoComplete="one-time-code" value={form.data.code} onChange={(e) => form.setData('code', e.target.value)} /></Field>}
                    <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => router.visit('/centre/counsel')}>Back</Button><Button type="submit" icon={LockKeyholeOpen} className="flex-1" disabled={form.processing}>Open the lock</Button></div>
                </form>
                <p className="mt-4 text-mute">It closes by itself after {minutes} quiet minutes.{byApp && ' You signed in a moment ago? Then wait for the next code.'}</p>
            </section>
        </CentreShell>
    );
}
