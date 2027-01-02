import { agentRules } from '@bwm/domain/agents';
import { useForm } from '@inertiajs/react';
import { Megaphone, Check } from 'lucide-react';
import type { FormEvent } from 'react';
import { Door } from '@/kit/Door';
import { wrong } from '@/kit/special';
import { Button, Field } from '@/kit/ui';

export default function Begin({ name, from }: { /** Known from the work or the family. */ name: string; /** First name of the agent who sent the invitation. */ from: string | null }) {
    const form = useForm({ name, town: '', rules: false as boolean, alone: false as boolean });
    const text = (k: 'name' | 'town') => ({ id: k, value: form.data[k], onChange: (e: { target: { value: string } }) => { form.setData(k, e.target.value); form.clearErrors(k); } });
    const box = '!size-6 !min-h-0 shrink-0';
    return (
        <Door icon={Megaphone} title="Become an agent" text="It is free. Your link is ready at once.">
            <form onSubmit={(e: FormEvent) => { e.preventDefault(); form.post('/agents/begin'); }} noValidate className="grid gap-5">
                <div className="grid gap-4 sm:grid-cols-2"><Field label="Your name" htmlFor="name" error={form.errors.name}><input {...text('name')} autoComplete="name" maxLength={120} /></Field>
                    <Field label="Town or suburb" unit="if you like" htmlFor="town" error={form.errors.town}><input {...text('town')} autoComplete="address-level2" maxLength={80} /></Field></div>
                <section className="rounded-3xl bg-k-tint p-4"><h2 className="text-xl">The rules</h2><ul className="mt-2 grid gap-2">{agentRules.map((r) => <li key={r.key} className="flex items-start gap-2.5"><Check aria-hidden size={20} strokeWidth={3} className="mt-1 shrink-0 text-k" />{r.text}</li>)}</ul></section>
                <p>Practices that open your link read your name, and that you get a commission.</p>
                {from && <div className="rounded-3xl bg-[#e8ecfe] p-4"><p className="font-head text-lg font-bold break-words">{from} invited you</p><p className="mt-1">{from} will see your first name, your town and how many centres came through you. Your own commission is not smaller because of it.</p>
                    <label className="mt-2 flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.alone} onChange={(e) => form.setData('alone', e.target.checked)} className={box} />Nobody invited me. Leave this out</label></div>}
                <div><label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.rules} onChange={(e) => { form.setData('rules', e.target.checked); form.clearErrors('rules'); }} className={box} />I have read the rules and say yes</label>{wrong(form.errors.rules)}</div>
                <Button type="submit" icon={Check} className="min-h-14" disabled={form.processing}>Get my link</Button>
            </form>
        </Door>
    );
}
