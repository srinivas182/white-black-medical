import { useForm } from '@inertiajs/react';
import { BadgeCheck, Camera, Check, Clock, Plus, ScrollText, X } from 'lucide-react';
import { useRef, useState, type ChangeEvent } from 'react';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import { shrink } from '@/kit/photo';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Choice, Field } from '@/kit/ui';
import { leftWords, LicencePill, VendorShell, type LicenceLine, type VendorFrame } from '@/kit/VendorShell';

function Form({ kinds, onDone }: { kinds: { key: string; title: string; from: string }[]; onDone: () => void }) {
    const pick = useRef<HTMLInputElement>(null);
    const [look, setLook] = useState('');
    const [said, setSaid] = useState('');
    const form = useForm<{ kind: string; number: string; ends: string; picture: File | null }>({ kind: '', number: '', ends: '', picture: null });
    const take = async (e: ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        e.target.value = '';
        if (!file) return;
        form.clearErrors('picture'); setSaid('');
        const small = await shrink(file);
        setLook(small?.look ?? ''); form.setData('picture', small?.file ?? null);
        if (!small) setSaid(file.type === 'application/pdf' ? 'We cannot take PDF files yet. Take a picture of the page.' : 'This browser cannot open the photo. Use JPG or PNG.');
    };
    return (
        <Card title="Add a licence" className="mt-4 max-w-4xl">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/vendor/licences', { forceFormData: true, onSuccess: onDone }); }}>
                <div role="group" aria-label="Which licence?" className="grid gap-2.5 sm:grid-cols-2">{kinds.map((k) => <Choice key={k.key} on={form.data.kind === k.key} onPick={() => { form.setData('kind', k.key); form.clearErrors('kind'); }} title={k.title} note={`From ${k.from}`} />)}</div>
                {form.errors.kind && <p role="alert" className="font-semibold text-bad">{form.errors.kind}</p>}
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Number on the licence" htmlFor="number" error={form.errors.number}><input id="number" autoComplete="off" value={form.data.number} onChange={(e) => { form.setData('number', e.target.value); form.clearErrors('number'); }} /></Field>
                    <Field label="Last day it is good" htmlFor="ends" error={form.errors.ends}><input id="ends" type="date" value={form.data.ends} onChange={(e) => { form.setData('ends', e.target.value); form.clearErrors('ends'); }} /></Field>
                </div>
                <div className="flex flex-wrap items-center gap-4">{look && <img src={look} alt="Your photo" className="max-h-48 rounded-2xl border-[1.5px] border-line" />}<input ref={pick} type="file" accept="image/*" className="hidden" aria-label="Photo of the licence" onChange={(e) => void take(e)} /><Button quiet icon={Camera} className="max-sm:w-full" onClick={() => pick.current?.click()}>{look ? 'Take another one' : 'Take or choose a photo'}</Button></div>
                {(said || form.errors.picture) && <p role="alert" className="font-semibold text-bad">{said || form.errors.picture}</p>}
                <p className="rounded-2xl bg-k-tint p-3.5">Centres see the kind, the number and the last day. Only you and we see the photo.</p>
                <div className="flex flex-wrap gap-2.5"><Button type="submit" icon={Check} className="max-sm:w-full" disabled={form.processing}>Send this licence</Button><Button quiet className="max-sm:w-full" onClick={onDone}>Back</Button></div>
            </form>
        </Card>
    );
}

export default function Licences({ licences, kinds, ...frame }: VendorFrame & { licences: LicenceLine[]; kinds: { key: string; title: string; from: string }[] }) {
    const [adding, setAdding] = useState(false);
    const count = (...s: LicenceLine['state'][]) => String(licences.filter((l) => s.includes(l.state)).length);
    const next = licences.filter((l) => l.state === 'good' || l.state === 'soon').sort((a, b) => a.left - b.left)[0];
    return (
        <VendorShell at="licences" title="Licences" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{next ? leftWords(next.left) : 'No good licence yet'}</h2><p className="mt-1 text-lg">{next ? `${next.title}, until ${day(next.ends)}. We remind you 60, 30 and 7 days before.` : 'Products that need a licence show only while it is good.'}</p></div>
                {frame.me.admin && !adding && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => setAdding(true)}>Add a licence</Button>}
            </section>
            {adding && <Form kinds={kinds} onDone={() => setAdding(false)} />}
            <Tiles tiles={[{ area: 'money', icon: BadgeCheck, value: count('good', 'soon'), label: 'Good' }, { area: 'store', icon: Clock, value: count('soon'), label: 'End soon', note: 'Within 60 days' }, { area: 'day', icon: ScrollText, value: count('waiting'), label: 'Being checked' }, { area: 'support', icon: X, value: count('ended', 'refused'), label: 'Not good' }]} />
            <Card title="All licences" note="A new one takes the place of the old one by itself" className="mt-4">
                <List rows={licences} id={(l) => l.id} caption="Licences" empty="No licences yet." columns={[
                    { title: 'Licence', cell: (l) => <span><b className="font-head text-lg">{l.title}</b><span className="block text-mute">Number {l.number}</span>{l.reason && <span className="block">{l.reason}</span>}</span> },
                    { title: 'Last day', cell: (l) => <span>{day(l.ends)}{(l.state === 'good' || l.state === 'soon') && <span className="block text-mute">{leftWords(l.left)}</span>}</span> },
                    { title: 'State', cell: (l) => <LicencePill state={l.state} /> },
                    { title: '', right: true, cell: (l) => <a href={`/vendor/licences/${l.id}/picture`} target="_blank" rel="noreferrer" aria-label={`Photo of licence ${l.number}`} className="inline-flex min-h-11 items-center justify-center rounded-2xl border-[1.5px] border-line px-4 font-head font-bold">Photo</a> },
                ]} />
            </Card>
        </VendorShell>
    );
}
