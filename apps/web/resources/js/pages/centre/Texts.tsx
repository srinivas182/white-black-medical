import { blankWords, fillBlanks, missingBlanks, smsCount } from '@bwm/domain/sms';
import { router, useForm } from '@inertiajs/react';
import { Check, FileText, Info, MessageSquareText, PenLine, Plus, Send, Undo2 } from 'lucide-react';
import { useRef, useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { BarList } from '@/kit/charts';
import type { CentreFrame } from '@/kit/page';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

interface Text { key: string; title: string; standard: string; own: string | null; blanks: string[]; sent: number }
type Props = CentreFrame & { texts: Text[]; samples: Record<string, string>; longest: number };

const Bubble = ({ children }: { children: string }) => <p className="w-fit max-w-full rounded-3xl rounded-bl-md bg-k-tint px-4 py-3 [overflow-wrap:anywhere]">{children}</p>;
const parts = (n: number) => `${n} SMS`;

function Edit({ text: t, samples, longest, close }: { text: Text; samples: Record<string, string>; longest: number; close: () => void }) {
    const box = useRef<HTMLTextAreaElement>(null);
    const form = useForm({ text: t.own ?? t.standard });
    const now = form.data.text;
    const filled = fillBlanks(now.replace(/\s+/g, ' ').trim(), samples);
    const missing = missingBlanks(now, t.blanks);
    const change = (text: string) => { form.setData('text', text); form.clearErrors(); };
    const add = (blank: string) => {
        const [from, to] = [box.current?.selectionStart ?? now.length, box.current?.selectionEnd ?? now.length];
        change(`${now.slice(0, from)}{${blank}}${now.slice(to)}`);
        box.current?.focus();
    };
    const after = { preserveScroll: true, onSuccess: () => { close(); window.scrollTo(0, 0); } };
    return (
        <form noValidate className="mt-3 grid grid-cols-1 gap-4 border-t border-line pt-4" onSubmit={(e) => { e.preventDefault(); form.put(`/centre/settings/texts/${t.key}`, after); }}>
            <Field label="Your words" htmlFor={`text-${t.key}`} error={form.errors.text}><textarea ref={box} id={`text-${t.key}`} rows={4} maxLength={300} value={now} onChange={(e) => change(e.target.value)} /></Field>
            <div><p className="mb-2 font-semibold">{missing.length ? 'Still missing. Tap to put it in' : 'All blanks are in the text'}</p><div className="flex flex-wrap gap-2">{t.blanks.map((b) => <button key={b} type="button" disabled={!missing.includes(b)} onClick={() => add(b)} className={`inline-flex min-h-11 items-center gap-1.5 rounded-full border-2 px-4 font-semibold ${missing.includes(b) ? 'border-k text-k-ink' : 'border-line'}`}>{missing.includes(b) ? <Plus size={18} aria-hidden /> : <Check size={18} aria-hidden />}{blankWords[b]}</button>)}</div></div>
            <div aria-live="polite" className="min-w-0"><p className="mb-2 font-semibold">The patient reads</p><Bubble>{filled}</Bubble><p className={`mt-2 ${filled.length > longest ? 'font-semibold text-bad' : 'text-mute'}`}>{filled.length} of {longest} letters, about {parts(smsCount(filled))} to pay</p></div>
            <div className="flex flex-wrap gap-2.5"><Button type="submit" icon={Check} className="max-sm:w-full" disabled={form.processing}>Save this text</Button>{t.own && <Button quiet icon={Undo2} className="max-sm:w-full" onClick={() => router.delete(`/centre/settings/texts/${t.key}`, after)}>Standard text</Button>}<Button quiet className="max-sm:w-full" onClick={close}>Close</Button></div>
        </form>
    );
}

export default function Texts({ texts, samples, longest, ...frame }: Props) {
    const [open, setOpen] = useState('');
    const own = texts.filter((t) => t.own).length;
    const long = texts.filter((t) => smsCount(fillBlanks(t.own ?? t.standard, samples)) > 1).length;
    return (
        <CentreShell at="settings" title="Own message texts" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{own === 0 ? 'Say it in your own words' : `${own} of ${texts.length} in your own words`}</h2><p className="mt-1 text-lg">Day, time and amount are filled in by the system. We check that no text tells why somebody comes to you.</p></div>
                <Button quiet className="max-sm:w-full" onClick={() => router.visit('/centre/settings')}>Settings</Button>
            </section>
            <p className="mt-4 flex items-start gap-3 rounded-3xl bg-[#fff1cf] p-4"><Info aria-hidden className="mt-0.5 shrink-0" /><span><b>Your words go by SMS only.</b> WhatsApp sends just the texts that Meta approved, so there the standard text stays.</span></p>
            <Tiles tiles={[
                { area: 'support', icon: PenLine, value: `${own}`, label: 'Own texts', note: `Of ${texts.length}` },
                { area: 'centres', icon: FileText, value: `${texts.length - own}`, label: 'Standard texts', note: 'Ready to use' },
                { area: 'money', icon: Send, value: `${texts.reduce((n, t) => n + t.sent, 0)}`, label: 'Messages', note: 'Last 30 days' },
                { area: 'day', icon: MessageSquareText, value: `${long}`, label: 'Longer than 1 SMS', note: 'These cost more' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.6fr_1fr]">
                <ul className="grid min-w-0 gap-4">
                    {texts.map((t) => (
                        <li key={t.key} className="min-w-0">
                            <Card area="support">
                                <div className="mb-3 flex items-center justify-between gap-3"><h2 className="text-xl">{t.title}</h2><Pill area={t.own ? 'support' : 'centres'}>{t.own ? 'Yours' : 'Standard'}</Pill></div>
                                {open === t.key ? <Edit text={t} samples={samples} longest={longest} close={() => setOpen('')} /> : <><Bubble>{fillBlanks(t.own ?? t.standard, samples)}</Bubble><Button quiet icon={PenLine} aria-label={`Change ${t.title}`} className="mt-3 max-sm:w-full" onClick={() => setOpen(t.key)}>Change</Button></>}
                            </Card>
                        </li>
                    ))}
                </ul>
                <div className="grid gap-4">
                    <Card title="Sent in the last 30 days" note="By kind of message, SMS and WhatsApp"><BarList rows={texts.map((t) => ({ name: t.title, value: t.sent }))} /></Card>
                    <Card title="Good to know"><ul className="grid list-disc gap-2 pl-5"><li>No advertising. For that a patient must say yes first.</li><li>Letters like ê make an SMS shorter: 70 letters in place of 160.</li><li>The check knows many words in English, Afrikaans, isiZulu, isiXhosa and Sesotho, but not all. Read your text once more.</li></ul></Card>
                </div>
            </div>
        </CentreShell>
    );
}
