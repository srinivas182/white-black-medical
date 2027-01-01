import { newsMinutes, sitePages } from '@bwm/domain/website';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, Eye, ImagePlus, Save, Send, Trash2, Undo2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { Button, Card, Field } from '@/kit/ui';
import { longDay } from '@/site/day';
import { NewsBody, newsTone } from '@/site/News';
import '@/site/tones';
import '../../../css/site.css';

interface Piece { id: string; title: string; text: string; body: string; topic: string; page: string; picture: string | null; day: string; state: 'draft' | 'asked' | 'agreed'; by: string; agreed: string | null; mine: boolean; note: string | null; slug: string; outside: boolean }
interface Props extends HqFrame { piece: Piece; topics: string[]; most: { title: number; text: number; body: number }; added: string | null }

export default function NewsPiece({ piece, topics, most, added, ...frame }: Props) {
    const at = `/hq/news/${piece.id}`;
    const form = useForm({ title: piece.title, text: piece.text, body: piece.body, topic: piece.topic, page: piece.page, day: piece.day, picture: piece.picture });
    const { data, setData, errors } = form;
    const [no, setNo] = useState('');
    const pick = useRef<HTMLInputElement>(null);
    useEffect(() => { if (added) setData('picture', added); }, [added, setData]);
    const open = piece.state === 'draft';
    const first = piece.body === '';
    const stay = { preserveScroll: true };
    const save = () => form.put(at, { ...stay, onSuccess: () => form.setDefaults() });
    const send = (file: File | undefined) => file && router.post(`${at}/picture`, { picture: file }, { ...stay, preserveState: true, forceFormData: true, only: ['added', 'message', 'errors'] });
    const count = (key: 'title' | 'text' | 'body') => `${data[key].length} of ${most[key]}`;
    return (
        <HqShell at="website" title="One piece" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-6">
                <div className="min-w-64 flex-1">
                    <h2 className="text-3xl">{piece.state === 'asked' ? (piece.mine ? 'A second person has to look' : `${piece.by} asks for your yes`) : piece.outside ? 'It is on the website' : piece.state === 'agreed' ? `It comes on ${longDay(piece.day)}` : form.isDirty || first ? 'Not saved yet' : 'Your draft is saved'}</h2>
                    <p className="mt-1 text-lg">{piece.state === 'asked' ? (piece.mine ? 'Another person of HQ opens this page and decides.' : 'Is each word true, and would you say it to a doctor? Then agree.') : piece.state === 'agreed' ? `Agreed by ${piece.agreed}. To change it, take it off first.` : piece.note ? `Sent back: ${piece.note}` : 'Save it, and then ask for a second look.'}</p>
                </div>
                <div className="flex flex-wrap gap-2.5 max-sm:w-full max-sm:*:flex-auto">
                    <Button quiet icon={ArrowLeft} onClick={() => router.visit('/hq/news')}>All news</Button>
                    {piece.outside && <a href={`/news/${piece.slug}`} target="_blank" rel="noreferrer" className="inline-flex min-h-12 items-center justify-center gap-2 rounded-2xl border-[1.5px] border-line bg-white px-5 font-head font-bold"><Eye size={20} aria-hidden />See it outside</a>}
                    {open && (form.isDirty || first) && <Button icon={Save} disabled={form.processing} onClick={save}>Save the draft</Button>}
                    {open && !form.isDirty && !first && <Button icon={Send} onClick={() => router.post(`${at}/ask`, {}, stay)}>Ask for a second look</Button>}
                    {piece.state === 'asked' && piece.mine && <Button quiet icon={Undo2} onClick={() => router.post(`${at}/take-back`, {}, stay)}>Take it back</Button>}
                    {piece.state === 'asked' && !piece.mine && <Button icon={Check} onClick={() => router.post(`${at}/decide`, { yes: true }, stay)}>Yes, I agree</Button>}
                    {piece.state === 'agreed' && <Button quiet icon={Undo2} onClick={() => router.post(`${at}/take-back`, {}, stay)}>Take it off the website</Button>}
                </div>
                {piece.state === 'asked' && !piece.mine && <form className="flex w-full flex-wrap items-end gap-2.5" onSubmit={(e) => { e.preventDefault(); router.post(`${at}/decide`, { yes: false, note: no }, stay); }}><div className="min-w-60 flex-1"><Field label="Or say what should change" htmlFor="no"><input id="no" maxLength={300} value={no} onChange={(e) => setNo(e.target.value)} /></Field></div><Button quiet type="submit" disabled={no.trim() === ''}>Send it back</Button></form>}
            </section>
            <div className="mt-4 grid items-start gap-4 xl:grid-cols-2">
                <Card title="Write">
                    <fieldset disabled={!open} className="grid gap-3.5"><legend className="sr-only">The piece</legend>
                        <Field label="Headline" unit={count('title')} htmlFor="n-title" error={errors.title}><input id="n-title" maxLength={most.title} value={data.title} onChange={(e) => setData('title', e.target.value)} /></Field>
                        <Field label="Short text for the list" unit={count('text')} htmlFor="n-text" error={errors.text}><textarea id="n-text" rows={2} maxLength={most.text} value={data.text} onChange={(e) => setData('text', e.target.value)} /></Field>
                        <Field label="The piece" unit={count('body')} htmlFor="n-body" error={errors.body}><textarea id="n-body" rows={16} maxLength={most.body} value={data.body} onChange={(e) => setData('body', e.target.value)} /></Field>
                        <p className="text-mute">An empty line begins a new part. Begin a line with ## for a headline, and with - for a list. No medical advice, no promises, no real patients.</p>
                        <div className="grid gap-3.5 sm:grid-cols-2">
                            <Field label="Topic" htmlFor="n-topic" error={errors.topic}><select id="n-topic" value={data.topic} onChange={(e) => setData('topic', e.target.value)}>{topics.map((t) => <option key={t}>{t}</option>)}</select></Field>
                            <Field label="Online from" htmlFor="n-day" error={errors.day}><input id="n-day" type="date" value={data.day} onChange={(e) => setData('day', e.target.value)} /></Field>
                            <Field label="The button at the end leads to" htmlFor="n-page" error={errors.page}><select id="n-page" value={data.page} onChange={(e) => setData('page', e.target.value)}>{sitePages.filter((p) => p.key !== 'news').map((p) => <option key={p.key} value={p.key}>{p.name}</option>)}</select></Field>
                        </div>
                        <div><p className="font-semibold">Picture</p><p className="mb-2 text-mute">It can stay empty. No real patients, and only a picture that you may use.</p><div className="flex flex-wrap gap-2.5"><input ref={pick} type="file" accept="image/png,image/jpeg,image/webp" className="hidden" aria-label="Picture for this piece" onChange={(e) => { send(e.target.files?.[0]); e.target.value = ''; }} /><Button quiet icon={ImagePlus} onClick={() => pick.current?.click()}>Choose a picture</Button>{data.picture && <Button quiet onClick={() => setData('picture', null)}>Without a picture</Button>}</div></div>
                        {open && <Button quiet icon={Trash2} onClick={() => router.delete(at)}>Throw the draft away</Button>}
                    </fieldset>
                </Card>
                <Card title="How it looks" note={`${newsMinutes(data.body)} min to read`}>
                    <div className="site-box overflow-hidden rounded-3xl border-[1.5px] border-line" role="region" aria-label="How it looks"><div className="site">
                        <section data-tone={newsTone(data.topic)} style={{ padding: 28 }}><p className="was">{data.topic}, {data.day && longDay(data.day)}</p><h2 style={{ fontSize: 36 }}>{data.title}</h2><p style={{ marginTop: 12 }}>{data.text}</p></section>
                        <div style={{ padding: 28 }}>{data.picture && <img src={`/website/picture/${data.picture}`} alt="" style={{ borderRadius: 24, marginBottom: 24 }} />}<NewsBody body={data.body} /></div>
                    </div></div>
                </Card>
            </div>
        </HqShell>
    );
}
