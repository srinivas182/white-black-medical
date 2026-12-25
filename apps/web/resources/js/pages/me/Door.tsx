import { router, useForm } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import { Door as Frame } from '@/kit/Door';
import { shortDay } from '@/kit/MyShell';
import { signOut } from '@/kit/Shell';
import { Button, Card, Field } from '@/kit/ui';

/** Phone numbers change hands. The birth date keeps the next owner of a number out. */
export default function Door({ own, newOwner }: { own: boolean; /** From this day the new owner of the number can start. */ newOwner: { day: string; ready: boolean } | null }) {
    const [stuck, setStuck] = useState(newOwner !== null);
    const code = useForm({ code: '' });
    const form = useForm({ birth_date: '' });
    return (
        <Frame icon={ShieldCheck} title="Is it really you?" text={own ? 'Type your birth date. A phone number can change hands, your health story must not.' : 'Type the birth date of one person in your family here.'}>
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/me/door'); }}>
                <Field label={own ? 'Your birth date' : 'Birth date'} htmlFor="birth_date" error={form.errors.birth_date}><input id="birth_date" type="date" autoComplete="bday" className="!text-xl" value={form.data.birth_date} onChange={(e) => form.setData('birth_date', e.target.value)} /></Field>
                <Button type="submit" className="min-h-14" disabled={form.processing}>Open</Button>
            </form>
            {!stuck && <Button quiet className="mt-3 w-full" onClick={() => setStuck(true)}>I cannot get in</Button>}
            {stuck && (
                <div className="mt-6 grid gap-4">
                    <Card title="My date does not work" note="Go to the desk of your centre with your ID. They give you 8 numbers.">
                        <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); code.post('/me/door/code'); }}>
                            <Field label="Code from the desk" htmlFor="desk_code" error={code.errors.code}><input id="desk_code" inputMode="numeric" autoComplete="off" maxLength={11} value={code.data.code} onChange={(e) => code.setData('code', e.target.value)} /></Field>
                            <Button type="submit" quiet disabled={code.processing}>Use this code</Button>
                        </form>
                    </Card>
                    <Card title="This number is new to me" note="The person before you had it. You never see their page.">
                        {newOwner === null ? <><p className="mb-3">We wait 7 days, in case that person still uses it. Then you start with your own empty page.</p><Button quiet className="w-full" onClick={() => router.post('/me/door/new-owner')}>I am the new owner</Button></>
                            : !newOwner.ready ? <p>You can start on <b>{shortDay(newOwner.day)}</b>. Sign in again on that day.</p>
                                : <Button className="w-full" onClick={() => router.post('/me/door/start')}>Start my own page</Button>}
                    </Card>
                </div>
            )}
            <Button quiet className="mt-3 w-full" onClick={signOut}>Sign out</Button>
        </Frame>
    );
}
