import { newKey } from '@bwm/domain/bill';
import { nexts, type MyResultPage } from '@bwm/domain/plain';
import { t } from '@bwm/domain/words';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, CalendarPlus, Check, MessageCircleQuestion, Phone, Send } from 'lucide-react';
import { useRef, useState } from 'react';
import { day } from '@/kit/money';
import { Emergency, MyShell } from '@/kit/MyShell';
import { Again, LetterTop, OneValue, PlainLines } from '@/kit/plain';
import { taken } from '@/kit/special';
import { Button, Card, Field } from '@/kit/ui';

const tel = 'inline-flex min-h-11 items-center gap-1.5 font-semibold underline underline-offset-4';

/** One result: how it looks, what the doctor says, what comes next, and only then the numbers. */
export default function Result({ page }: { page: MyResultPage }) {
    const r = page.result;
    const at = `/me/results/${r.link}/${r.id}`;
    const [open, setOpen] = useState(false);
    const form = useForm({ words: '', key: '' });
    // The same tap sent twice is one question.
    const key = useRef('');
    const send = () => { key.current ||= newKey(); form.transform((d) => ({ ...d, key: key.current })); form.post(`${at}/ask`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) { key.current = ''; form.reset(); setOpen(false); } } }); };
    const book = r.next !== null && nexts[r.next].dated;
    return (
        <MyShell at="passport" title={r.test} under={`${r.who}, ${day(r.day)}, ${r.centre}`}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/me/results')}>{t`My results`}</Button></div>
            {r.again ? <><Again />{r.phone && <p className="mt-3"><a href={`tel:${r.phone.replace(/\s/g, '')}`} className={tel}><Phone size={18} aria-hidden />{r.centre} {r.phone}</a></p>}</> : (
                <div className="grid items-start gap-x-4 lg:grid-cols-[1.35fr_1fr]">
                    <div className="min-w-0"><LetterTop l={r} voice={r.voice === null ? null : { src: `${at}/voice`, seconds: r.voice }} />{book && <div className="mt-3"><Button icon={CalendarPlus} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/me/book')}>{t`Book a visit`}</Button></div>}
                        <Card area="money" title={t`The numbers`} note={r.about || undefined} className="mt-4"><ul className="grid gap-3">{r.values.map((v) => <OneValue key={v.key} v={v} />)}</ul></Card></div>
                    <Card area="store" title={t`Is it clear to you?`} className="max-lg:mt-4">
                        {r.lines.length > 0 && <div className="mb-4"><PlainLines lines={r.lines} /></div>}
                        {!r.mayAsk ? <p>{t`You have a question? Please call your centre.`}</p> : open ? (
                            <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); send(); }}>
                                <Emergency writing numbers={page.emergency} />
                                <Field label={t`Your question`} htmlFor="ask" error={form.errors.words}><textarea id="ask" rows={4} maxLength={500} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field>
                                <p className="text-mute">{t`The centre wants to answer within ${page.answerHours} hours. This is not a promise. If it cannot wait, call.`}</p>
                                <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={Send} disabled={form.processing}>{t`Send my question`}</Button><Button quiet onClick={() => setOpen(false)}>{t`Back`}</Button></div>
                            </form>
                        ) : (
                            <div className="grid gap-2.5">{r.clear ? <p className="flex items-center gap-2 rounded-2xl bg-[#e2f5ec] p-3.5 font-semibold"><Check aria-hidden className="shrink-0" />{t`You said that it is clear.`}</p> : <Button icon={Check} className="min-h-14" onClick={() => router.post(`${at}/clear`, {}, { preserveScroll: true })}>{t`Yes, it is clear`}</Button>}
                                <Button quiet icon={MessageCircleQuestion} className="min-h-14" onClick={() => setOpen(true)}>{t`I have a question`}</Button></div>
                        )}
                        {r.phone && <p className="mt-3">{t`Or call:`} <a href={`tel:${r.phone.replace(/\s/g, '')}`} className={tel}><Phone size={18} aria-hidden />{r.phone}</a></p>}
                    </Card>
                </div>
            )}
        </MyShell>
    );
}
