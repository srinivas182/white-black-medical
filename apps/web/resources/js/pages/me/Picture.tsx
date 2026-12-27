import { examWords, type MyPicture } from '@bwm/domain/imaging';
import { nexts } from '@bwm/domain/plain';
import { t } from '@bwm/domain/words';
import { router } from '@inertiajs/react';
import { ArrowLeft, CalendarPlus, Phone } from 'lucide-react';
import { day } from '@/kit/money';
import { MyShell } from '@/kit/MyShell';
import { Again, LetterTop } from '@/kit/plain';
import { Button, Card } from '@/kit/ui';

/** What the doctor says about an X-ray or a scan. The words of the radiologist stand below, when the doctor wants it. */
export default function Picture({ page }: { page: { picture: MyPicture } }) {
    const p = page.picture;
    return (
        <MyShell at="passport" title={examWords({ exam: p.title, side: p.side })} under={`${p.who}, ${day(p.day)}, ${p.centre}`}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/me/results')}>{t`My results`}</Button></div>
            {p.again ? <Again /> : <>
                <LetterTop l={p} />
                {p.next !== null && nexts[p.next].dated && <div className="mt-3"><Button icon={CalendarPlus} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/me/book')}>{t`Book a visit`}</Button></div>}
                {p.report && <Card title={t`The report for your doctor`} note={t`Written for doctors. Ask your doctor about words that you do not know.`} className="mt-4"><p className="text-lg break-words whitespace-pre-line">{p.report.conclusion}</p><p className="mt-2 break-words whitespace-pre-line">{p.report.seen}</p><p className="mt-2 text-mute break-words">{p.report.by}</p></Card>}
            </>}
            {p.phone && <p className="mt-4">{t`You have a question? Please call your centre.`} <a href={`tel:${p.phone.replace(/\s/g, '')}`} className="inline-flex min-h-11 items-center gap-2 font-semibold underline underline-offset-4"><Phone size={18} aria-hidden />{p.phone}</a></p>}
        </MyShell>
    );
}
