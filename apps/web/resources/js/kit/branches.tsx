import type { Area } from '@bwm/design';
import { shelfWords, type ShelfState } from '@bwm/domain/order';
import { useForm } from '@inertiajs/react';
import { BadgeCheck, Check, Clock, TriangleAlert, X, type LucideIcon } from 'lucide-react';
import { Button, Field, Pill } from './ui';

export interface BranchLine { id: string; name: string; town: string; phone: string; places: string[]; open: boolean }
const looks: Record<ShelfState, [Area, LucideIcon]> = { good: ['money', BadgeCheck], soon: ['day', Clock], ended: ['support', X], back: ['store', TriangleAlert] };
export function ShelfPill({ state }: { state: ShelfState }) { return <Pill area={looks[state][0]} icon={looks[state][1]}>{shelfWords[state]}</Pill>; }

export function BranchForm({ branch, onBack }: { branch?: BranchLine; onBack: () => void }) {
    const form = useForm({ name: branch?.name ?? '', town: branch?.town ?? '', phone: branch?.phone ?? '', places: branch?.places.join(', ') ?? '' });
    const field = (k: keyof typeof form.data) => ({ id: `branch-${k}`, autoComplete: 'off', value: form.data[k], onChange: (e: { target: { value: string } }) => { form.setData(k, e.target.value); form.clearErrors(k); } });
    const done = { onSuccess: (p: { props: object }) => { if ((p.props as { message?: { kind?: string } | null }).message?.kind === 'done') onBack(); } };
    return (
        <form noValidate className="grid gap-4 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); if (branch) form.put(`/vendor/branches/${branch.id}`, done); else form.post('/vendor/branches', done); }}>
            <Field label="Name" htmlFor="branch-name" error={form.errors.name}><input {...field('name')} maxLength={80} placeholder="Durban warehouse" /></Field>
            <Field label="Town" htmlFor="branch-town" error={form.errors.town}><input {...field('town')} maxLength={80} /></Field>
            <Field label="Phone number" htmlFor="branch-phone" error={form.errors.phone}><input {...field('phone')} type="tel" maxLength={30} /></Field>
            <Field label="Delivers also to" unit="towns, with a comma between" htmlFor="branch-places" error={form.errors.places}><input {...field('places')} maxLength={1000} placeholder="Pinetown, Umlazi" /></Field>
            <p className="text-mute sm:col-span-2">We look for these names in the address of an order. There is no map yet.</p>
            <div className="flex flex-wrap gap-2.5 sm:col-span-2 max-sm:*:w-full"><Button type="submit" icon={Check} disabled={form.processing}>Save the branch</Button><Button quiet onClick={onBack}>Back</Button></div>
        </form>
    );
}
