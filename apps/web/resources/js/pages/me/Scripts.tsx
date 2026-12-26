import { t } from '@bwm/domain/words';
import { shownCode, type MyScript } from '@bwm/domain/script';
import { router } from '@inertiajs/react';
import { ArrowLeft, Info, Pill as PillIcon } from 'lucide-react';
import { useState } from 'react';
import { day } from '@/kit/money';
import { MyShell } from '@/kit/MyShell';
import { StatePill } from '@/kit/scripts';
import { Button, Card, Pill } from '@/kit/ui';

function One({ s }: { s: MyScript }) {
    const [open, setOpen] = useState(false);
    return (
        <Card title={s.items.map((i) => i.name).join(', ')} note={t`For ${s.who}, ${day(s.day)}, ${s.by}, ${s.centre}`} action={<span className="max-sm:hidden"><StatePill state={s.state} /></span>}>
            <span className="mb-3 inline-block sm:hidden"><StatePill state={s.state} /></span>
            <ul className="grid gap-3">{s.items.map((i) => <li key={i.name} className="flex gap-3"><PillIcon aria-hidden className="mt-0.5 shrink-0 text-k" /><span className="min-w-0"><b className="break-words">{i.name}</b><span className="block break-words">{i.how}</span>{s.code && <span className="block text-mute">{i.left === 0 ? t`All collected` : t`${i.left} ${i.unit} left, until ${day(i.until)}`}{i.last && t`. Last time ${day(i.last)}`}</span>}</span></li>)}</ul>
            {s.signed === 'practice' && <p className="mt-3 rounded-2xl bg-[#fff1cf] p-3">{t`Practice only. No pharmacy may use it.`}</p>}
            {s.code && (open ? (
                <div className="mt-4 rounded-3xl bg-k-tint p-5 text-center" data-area="money">
                    <span role="img" aria-label={t`Code for the pharmacy`} className="mx-auto block size-56 max-w-full rounded-2xl bg-white p-2 [&_svg]:size-full" dangerouslySetInnerHTML={{ __html: s.picture }} />
                    <p className="mt-3 font-head text-3xl font-bold tabular-nums">{shownCode(s.code)}</p>
                    <p className="mt-1">{t`Show this and tell the birth date. ${s.signed === 'paper' ? t`Bring the paper with the signature too.` : t`You need no paper.`}`}</p>
                    {s.state === 'open' && <p className="mt-1">{t`Go before ${day(s.present)}. After that you need a new one.`}</p>}
                    <Button quiet className="mt-3" onClick={() => setOpen(false)}>{t`Hide the code`}</Button>
                </div>
            ) : <Button className="mt-4 max-sm:w-full" onClick={() => setOpen(true)} aria-label={t`Show the code for ${s.items[0]?.name}`}>{t`Show the code`}</Button>)}
        </Card>
    );
}

/** The codes for the pharmacy. */
export default function Scripts({ scripts }: { scripts: MyScript[] }) {
    const now = scripts.filter((s) => s.code);
    const old = scripts.filter((s) => !s.code);
    return (
        <MyShell at="passport" title={t`My prescriptions`} under={t`For any pharmacy you like`}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/me/passport')}>{t`Health passport`}</Button></div>
            <section className="hero mb-4 rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{now.length === 0 ? t`Nothing to collect` : now.length === 1 ? t`One prescription is open` : t`${now.length} prescriptions are open`}</h2><p className="mt-1 text-lg">{now.length === 0 ? t`A new prescription of your doctor stands here at once.` : t`You choose the pharmacy, also another one for the next time.`}</p></section>
            <div className="grid items-start gap-4 lg:grid-cols-2">{now.map((s) => <One key={s.id} s={s} />)}</div>
            {old.length > 0 && <><h2 className="mt-6 mb-3 flex flex-wrap items-center gap-2 text-2xl">{t`Before`}{' '}<Pill area="setup">{old.length}</Pill></h2><div className="grid items-start gap-4 lg:grid-cols-2">{old.map((s) => <One key={s.id} s={s} />)}</div></>}
            <p className="mt-4 flex items-start gap-3 rounded-3xl bg-[#e8ecff] p-4"><Info aria-hidden className="mt-0.5 shrink-0" /><span>{t`Whoever has the code and the birth date can collect the medicine. Do not send it to people you do not know. We tell you each time a pharmacy uses it.`}</span></p>
        </MyShell>
    );
}
