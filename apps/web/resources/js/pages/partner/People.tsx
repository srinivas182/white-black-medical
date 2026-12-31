import type { PartnerPerson } from '@bwm/domain/partners';
import { router, useForm } from '@inertiajs/react';
import { Check, UserPlus } from 'lucide-react';
import { useState } from 'react';
import { List } from '@/kit/List';
import { PartnerShell, type PartnerFrame } from '@/kit/partners';
import { Chips, small, taken } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

function Invite({ onDone }: { onDone: () => void }) {
    const form = useForm({ name: '', phone: '', role: '' });
    return (
        <Card area="support" title="Invite somebody" className="mt-4 max-w-3xl"><form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/partner/people', { onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            <Field label="Name" htmlFor="p-name" error={form.errors.name}><input id="p-name" maxLength={120} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></Field>
            <Field label="Phone number" htmlFor="p-phone" error={form.errors.phone}><input id="p-phone" type="tel" maxLength={30} value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} /></Field>
            <Chips label="What may this person see?" options={[['helper', 'Centres and talks'], ['lead', 'Everything, also money and team']]} value={form.data.role} onPick={(v) => { form.setData('role', v); form.clearErrors('role'); }} error={form.errors.role} />
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Send the invitation</Button></div>
        </form></Card>
    );
}

export default function People({ people, ...frame }: PartnerFrame & { people: PartnerPerson[] }) {
    const [open, setOpen] = useState(false);
    const [sure, setSure] = useState('');
    return (
        <PartnerShell at="people" title="Team" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{people.length} {people.length === 1 ? 'person' : 'people'} in your team</h2><p className="mt-1 text-lg">Everybody signs in with the own phone number.</p></div>{!open && !frame.partner.ended && <Button icon={UserPlus} className="min-h-14 max-sm:w-full" onClick={() => setOpen(true)}>Invite</Button>}</section>
            {open && <Invite onDone={() => setOpen(false)} />}
            <Card area="support" title="Team" className="mt-4"><List rows={people} id={(x) => x.id} caption="Team" empty="Nobody yet." columns={[
                { title: 'Name', cell: (x) => <span><b className="font-head text-lg break-words">{x.name}</b><span className="block text-mute">{x.phone}</span></span> }, { title: 'Sees', cell: (x) => (x.role === 'lead' ? 'Everything' : 'Centres and talks') },
                { title: 'State', cell: (x) => <Pill area={x.state === 'active' ? 'money' : 'day'}>{{ active: 'Works', invited: 'Invited', over: 'Invitation is over' }[x.state]}</Pill> },
                { title: '', right: true, cell: (x) => (x.id === frame.me.id || frame.partner.ended ? null : sure === x.id ? <Button area="store" className={small} onClick={() => router.post(`/partner/people/${x.id}/stop`)}>Yes, stop it</Button> : <Button quiet className={small} aria-label={`Stop the access of ${x.name}`} onClick={() => setSure(x.id)}>Stop the access</Button>) },
            ]} /></Card>
        </PartnerShell>
    );
}
