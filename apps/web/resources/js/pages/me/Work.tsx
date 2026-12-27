import { kindWords, mineSays, type MyPaper, type MyWork } from '@bwm/domain/employers';
import { say, t } from '@bwm/domain/words';
import { router } from '@inertiajs/react';
import { Check, Eye, FileBadge, ShieldCheck, X } from 'lucide-react';
import { when } from '@/kit/lab';
import { day } from '@/kit/money';
import { MyShell } from '@/kit/MyShell';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

/** One paper, as the employer would read it. */
function One({ p }: { p: MyPaper }) {
    const s = mineSays(p);
    const go = (step: 'yes' | 'stop') => router.post(`/me/work/${p.link}/${p.id}/${step}`, {}, { preserveScroll: true });
    return (
        <section aria-label={t`Paper ${p.number} for ${p.employer}`} className="grid gap-3 rounded-3xl border-[1.5px] border-line bg-white p-4 sm:p-5">
            <div className="flex flex-wrap items-start justify-between gap-2"><div className="min-w-0"><h2 className="text-2xl break-words">{p.employer}</h2><p className="break-words">{t`For ${p.who}. ${p.doctor}, ${p.centre}, ${day(p.at.slice(0, 10))}`}</p></div><Pill area={s.area}>{s.words}</Pill></div>
            <div className="rounded-2xl border-2 border-dashed border-k p-4"><p className="text-mute">{t`This is all that your employer reads`}</p><p className="break-words"><b>{p.worker}</b>, {p.job}</p><p className="font-head text-xl font-bold">{say(kindWords[p.kind].title)}</p><p>{say(kindWords[p.kind].words)}</p>{p.limits && <p className="break-words"><b>{t`Must not do:`}</b> {p.limits}</p>}{p.until && <p>{p.kind === 'fit' ? t`Look again on ${day(p.until)}` : t`Until ${day(p.until)}`}</p>}</div>
            {p.yes && p.open ? <Button icon={X} className="min-h-14 sm:justify-self-start" onClick={() => go('stop')}>{t`Stop it now`}</Button>
                : p.open && <><p>{t`No illness stands on it. You do not have to say yes. Is something wrong? Talk to your doctor first. Your employer is not told that you said no, but may ask you for the paper.`}</p><Button icon={Check} className="min-h-14 sm:justify-self-start" onClick={() => go('yes')}>{t`Yes, my employer may see it`}</Button></>}
            {(p.yes || p.looks.length > 0) && <div><p className="font-semibold">{t`Who looked`}</p>{p.looks.length === 0 ? <p>{t`Nobody yet.`}</p> : <ul className="max-h-60 overflow-y-auto" tabIndex={0} aria-label={t`Who looked`}>{p.looks.map((l) => <li key={l.id} className="flex flex-wrap justify-between gap-x-4 border-b border-line py-1.5 last:border-0"><span className="min-w-0 break-words">{l.person}</span><span className="text-mute">{when(l.at)}</span></li>)}</ul>}</div>}
        </section>
    );
}

/** Papers for the employer: read first, then decide. */
export default function Work({ page: { rows } }: { page: MyWork }) {
    const wait = rows.filter((p) => p.open && !p.yes && !p.before);
    const open = rows.filter((p) => p.open && p.yes);
    return (
        <MyShell at="passport" title={t`Papers for work`} under={t`You decide`}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{wait.length === 1 ? t`1 paper waits for you` : wait.length ? t`${wait.length} papers wait for you` : t`Nothing waits for you`}</h2><p className="mt-1.5 text-lg">{t`A doctor writes if you can do your work. You read it first. Your employer sees it only when you say yes, and never why.`}</p></section>
            <Tiles tiles={[{ area: 'day', icon: FileBadge, value: String(wait.length), label: t`To read` }, { area: 'money', icon: ShieldCheck, value: String(open.length), label: t`Your employer can see` }, { area: 'centres', icon: Eye, value: String(rows.reduce((n, p) => n + p.looks.length, 0)), label: t`Times looked` }, { area: 'control', icon: X, value: String(rows.filter((p) => p.open && !p.yes && p.before).length), label: t`Stopped` }]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">{rows.map((p) => <One key={`${p.link}${p.id}${p.yes?.at}`} p={p} />)}</div>
            {rows.length === 0 && <Card title={t`No paper yet`} className="mt-4"><p>{t`When a doctor signs a paper about your work, it stands here first.`}</p></Card>}
            <Button quiet className="mt-4 max-sm:w-full" onClick={() => router.visit('/me/share')}>{t`Back to sharing`}</Button>
        </MyShell>
    );
}
