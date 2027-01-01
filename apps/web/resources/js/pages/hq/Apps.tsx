import { router, useForm } from '@inertiajs/react';
import { Bell, BellOff, Mail, Save, Smartphone, Trash2, TriangleAlert } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { BarList } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, IconBox, Pill } from '@/kit/ui';

interface One { app: string; title: string; oldest: string; ios: string; android: string; by: string | null; versions: { name: string; value: number; old: boolean }[]; told: number }
interface Props extends HqFrame { apps: One[]; contact: { email: string; phone: string }; push: 'on' | 'off' | 'test'; leaving: number; erased: number }

/** 1.10.0 is newer than 1.9.0. The same as on the server. */
const older = (a: string, b: string) => { const [x, y] = [a, b].map((v) => v.split('.').map(Number)) as [number[], number[]]; for (let i = 0; i < 3; i++) { const d = (x[i] ?? 0) - (y[i] ?? 0); if (d) return d < 0; } return false; };

function Rule({ one, onDone }: { one: One; onDone: () => void }) {
    const form = useForm({ oldest: one.oldest, ios: one.ios, android: one.android, sure: false });
    const save = (e: FormEvent) => { e.preventDefault(); form.post(`/hq/apps/${one.app}`, { preserveScroll: true, onSuccess: onDone }); };
    const stopped = one.versions.filter((v) => older(v.name, form.data.oldest)).reduce((n, v) => n + v.value, 0);
    const id = (x: string) => `${one.app}-${x}`;
    return (
        <form onSubmit={save} noValidate className="mt-4 grid gap-4">
            <Field label="Oldest version that still works" htmlFor={id('oldest')} error={form.errors.oldest}><input id={id('oldest')} className="num" value={form.data.oldest} onChange={(e) => form.setData('oldest', e.target.value)} /></Field>
            <Field label="Page in the App Store" htmlFor={id('ios')} error={form.errors.ios}><input id={id('ios')} type="url" placeholder="https://apps.apple.com/..." value={form.data.ios} onChange={(e) => form.setData('ios', e.target.value)} /></Field>
            <Field label="Page in Google Play" htmlFor={id('android')} error={form.errors.android}><input id={id('android')} type="url" placeholder="https://play.google.com/..." value={form.data.android} onChange={(e) => form.setData('android', e.target.value)} /></Field>
            <p className={`rounded-2xl p-3.5 ${stopped ? 'bg-[#fff1cf]' : 'bg-[#e2f5ec]'}`}>{stopped ? `${stopped} ${stopped === 1 ? 'phone has' : 'phones have'} to update before the app works again.` : 'No phone of the last 30 days is stopped by this.'}</p>
            <label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.sure} onChange={(e) => { form.setData('sure', e.target.checked); form.clearErrors('sure'); }} className="!size-6 !min-h-0 shrink-0" />The new version is in both stores</label>
            {form.errors.sure && <p role="alert" className="font-semibold text-[#a3122a]">{form.errors.sure}</p>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Save} className="flex-1" disabled={form.processing}>Save</Button></div>
        </form>
    );
}

export default function Apps({ apps, contact, push, leaving, erased, ...frame }: Props) {
    const [open, setOpen] = useState<string | null>(null);
    const reach = useForm(contact);
    const sum = (rows: number[]) => rows.reduce((a, b) => a + b, 0);
    const phones = sum(apps.flatMap((a) => a.versions.map((v) => v.value)));
    const old = sum(apps.flatMap((a) => a.versions.filter((v) => v.old).map((v) => v.value)));
    return (
        <HqShell at="settings" title="Phone apps" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <IconBox icon={push === 'off' ? BellOff : Bell} />
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{push === 'off' ? 'Notifications are not connected' : push === 'test' ? 'Notifications run on the test service' : 'Notifications work'}</h2><p className="mt-1 text-lg">{push === 'off' ? 'Until then every message goes by WhatsApp or SMS.' : 'They never say a word about health. What does not arrive goes out by WhatsApp or SMS.'}</p></div>
                <Button quiet className="max-sm:w-full" onClick={() => router.visit('/hq/integrations')}>Open the connections</Button>
            </section>
            <Tiles tiles={[
                { area: 'centres', icon: Smartphone, value: String(phones), label: 'Phones in use', note: 'Last 30 days' },
                { area: 'day', icon: Bell, value: String(sum(apps.map((a) => a.told))), label: 'With notifications' },
                { area: 'control', icon: TriangleAlert, value: String(old), label: 'Too old', note: 'They see: get the new one' },
                { area: 'support', icon: Trash2, value: String(erased), label: 'Accounts erased', note: `30 days. ${leaving} more in their last week` },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-3">
                {apps.map((a) => (
                    <Card key={a.app} title={a.title} note={a.by ? `Changed by ${a.by}` : 'Never changed'}>
                        <div className="mb-4 flex flex-wrap gap-2"><Pill area="money">From version {a.oldest}</Pill><Pill area={a.ios ? 'money' : 'setup'}>{a.ios ? 'App Store' : 'Not in App Store'}</Pill><Pill area={a.android ? 'money' : 'setup'}>{a.android ? 'Google Play' : 'Not in Google Play'}</Pill></div>
                        {a.versions.length ? <BarList rows={a.versions.slice(0, 6).map((v) => ({ name: v.name, value: v.value, note: v.old ? 'Too old' : undefined }))} /> : <p>Nobody has used it in the last 30 days.</p>}
                        {open === a.app ? <Rule one={a} onDone={() => setOpen(null)} /> : <Button quiet className="mt-4 w-full" onClick={() => setOpen(a.app)} aria-label={`Change ${a.title}`}>Change</Button>}
                    </Card>
                ))}
            </div>
            <Card title="How people reach us" note="Both stores ask for it. It stands on the support page, open to everybody" className="mt-4">
                <form onSubmit={(e) => { e.preventDefault(); reach.post('/hq/apps/contact', { preserveScroll: true }); }} noValidate className="grid items-start gap-4 sm:grid-cols-2">
                    <Field label="Email" htmlFor="email" error={reach.errors.email}><input id="email" type="email" value={reach.data.email} onChange={(e) => reach.setData('email', e.target.value)} /></Field>
                    <Field label="Phone" htmlFor="phone" error={reach.errors.phone}><input id="phone" type="tel" value={reach.data.phone} onChange={(e) => reach.setData('phone', e.target.value)} /></Field>
                    <div className="flex flex-wrap gap-2.5 sm:col-span-2"><Button type="submit" icon={Mail} disabled={reach.processing}>Save</Button><Button quiet onClick={() => window.open('/support', '_blank', 'noopener')}>Look at the page</Button></div>
                </form>
            </Card>
        </HqShell>
    );
}
