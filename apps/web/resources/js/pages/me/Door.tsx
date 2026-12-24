import { useForm } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { Door as Frame } from '@/kit/Door';
import { signOut } from '@/kit/Shell';
import { Button, Field } from '@/kit/ui';

/** Phone numbers change hands. The birth date keeps the next owner of a number out. */
export default function Door({ own }: { own: boolean }) {
    const form = useForm({ birth_date: '' });
    return (
        <Frame icon={ShieldCheck} title="Is it really you?" text={own ? 'Type your birth date. A phone number can change hands, your health story must not.' : 'Type the birth date of one person in your family here.'}>
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/me/door'); }}>
                <Field label={own ? 'Your birth date' : 'Birth date'} htmlFor="birth_date" error={form.errors.birth_date}><input id="birth_date" type="date" autoComplete="bday" className="!text-xl" value={form.data.birth_date} onChange={(e) => form.setData('birth_date', e.target.value)} /></Field>
                <Button type="submit" className="min-h-14" disabled={form.processing}>Open</Button>
            </form>
            <Button quiet className="mt-3 w-full" onClick={signOut}>Sign out</Button>
        </Frame>
    );
}
