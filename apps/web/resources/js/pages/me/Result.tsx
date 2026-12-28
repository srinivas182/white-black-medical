import { newKey } from '@bwm/domain/bill';
import { nexts, type MyResultPage } from '@bwm/domain/plain';
import { stuckWhys, type ReadyHere, type StuckWhy } from '@bwm/domain/test-words';
import { say, t } from '@bwm/domain/words';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, BookOpenCheck, CalendarPlus, Check, CircleHelp, MessageCircleQuestion, Phone, Send } from 'lucide-react';
import { useRef, useState } from 'react';
import { day } from '@/kit/money';
import { Emergency, MyShell } from '@/kit/MyShell';
import { Again, LetterTop, OneValue, PlainLines } from '@/kit/plain';
import { Chips, taken } from '@/kit/special';
import { Button, Card, Field } from '@/kit/ui';

const tel = 'inline-flex min-h-11 items-center gap-1.5 font-semibold underline underline-offset-4';

/** The words about the test are not clear. No own words here: a question about oneself goes to the centre. */
function Unclear({ at, r }: { at: string; r: ReadyHere }) {
    const [open, setOpen] = useState(false);
    const [text, setText] = useState(r.keys.length === 1 ? r.keys[0]!.key : '');
    return (
        <div className="mt-4 border-t border-line pt-4">
            <p className="flex items-start gap-2 text-mute"><BookOpenCheck size={20} aria-hidden className="mt-0.5 shrink-0" />{r.signed ? t`A registered doctor has read these explanations. They are the same for everybody.` : t`This is a test system. These explanations are drafts, not for real patients.`}</p>
            {!open ? <Button quiet icon={CircleHelp} className="mt-2.5" onClick={() => setOpen(true)}>{t`I did not understand this`}</Button> : <div className="mt-3 grid gap-4 rounded-2xl bg-k-tint p-4">
                {r.keys.length > 1 && <Chips label={t`Which one?`} options={r.keys.map((k) => [k.key, k.name])} value={text} onPick={setText} />}
                {text && <Chips<StuckWhy> label={t`What is not clear?`} options={(Object.keys(stuckWhys) as StuckWhy[]).map((k) => [k, say(stuckWhys[k])])} value="" onPick={(why) => router.post(`${at}/stuck`, { text, why }, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) setOpen(false); } })} />}
                <p className="text-mute">{t`We only learn which words were not clear, never who said it. To ask about your own result, tap I have a question.`}</p>
                <Button quiet className="justify-self-start" onClick={() => setOpen(false)}>{t`Back`}</Button>
            </div>}
        </div>
    );
}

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
                        <Card area="money" title={t`The numbers`} className="mt-4">{(r.about || r.why) && <div className="mb-4 grid gap-1 text-lg">{r.about && <p className="break-words">{say(r.about)}</p>}{r.why && <p className="break-words">{say(r.why)}</p>}</div>}<ul className="grid gap-3">{r.values.map((v) => <OneValue key={v.key} v={v} />)}</ul>{r.ready && <Unclear key={r.id} at={at} r={r.ready} />}</Card></div>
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
