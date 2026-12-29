import { leaves, lineWords, listHead, takes, type MyMedicinePage, type MyMedicineRow, type PatientLine } from '@bwm/domain/stay-medicines';
import { t } from '@bwm/domain/words';
import { router } from '@inertiajs/react';
import { CircleOff, Pill as PillIcon, Printer, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { MyShell, shortDay } from '@/kit/MyShell';
import { Button, Card, Pill } from '@/kit/ui';

const areas = { go: 'money', changed: 'day', new: 'day', stopped: 'store', now: 'centres' } as const;

const One = ({ l }: { l: PatientLine }) => (
    <li className={`grid break-inside-avoid gap-1 rounded-2xl border-2 p-4 ${l.state === 'stopped' ? 'border-bad' : 'border-line'}`}>
        <div className="flex flex-wrap items-start justify-between gap-2"><h3 className="min-w-0 text-xl break-words">{l.name}</h3><Pill area={areas[l.state]} icon={l.state === 'stopped' ? CircleOff : undefined}>{lineWords(l.state)}</Pill></div>
        {l.how && <p className="text-lg break-words">{l.how}</p>}<p className="text-mute break-words">{l.state === 'stopped' ? t`Why not:` : t`What it is for:`} {l.for}</p>
    </li>
);

function List({ r }: { r: MyMedicineRow }) {
    const l = r.list;
    const head = listHead(l);
    return (
        <>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{head.title}</h2><p className="mt-1.5 text-lg">{head.text}</p><p className="mt-2 text-mute">{t`Released by ${l.by}, ${shortDay(l.at.slice(0, 10))}, ${l.at.slice(11)}`}</p></section>
            {l.old && <p role="alert" className="mt-4 flex items-start gap-3 rounded-2xl bg-[#fff1cf] p-4 text-lg"><TriangleAlert size={26} aria-hidden className="mt-0.5 shrink-0" /><span><b>{t`The ward has changed something since.`}</b> {t`Ask your nurse which list counts now.`}</span></p>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                {takes(l).length > 0 && <Card area="money" title={l.kind === 'home' ? t`Take these` : t`What you get now`}><ul className="grid gap-3">{takes(l).map((x) => <One key={x.name} l={x} />)}</ul></Card>}
                <div className="grid gap-4">
                    {leaves(l).length > 0 && <Card area="store" title={t`Do not take these any more`} note={t`Also when some are left at home`}><ul className="grid gap-3">{leaves(l).map((x) => <One key={x.name} l={x} />)}</ul></Card>}
                    <Card area="support" title={t`Something does not fit?`}><p>{l.kind === 'home' ? t`Ask before you leave, or call the hospital. Do not stop or change a medicine alone.` : t`Ask your nurse or the pharmacist. Tell them also what you take from a shop or a healer.`}</p><p className="mt-2">{t`This list is not a prescription.`}</p>{l.kind === 'home' && <Button quiet icon={Printer} className="mt-3 max-sm:w-full print:hidden" onClick={() => window.print()}>{t`Print the list`}</Button>}</Card>
                </div>
            </div>
        </>
    );
}

/** The medicines of a stay, as a person of the hospital has written them for me. */
export default function StayMedicines({ page }: { page: MyMedicinePage }) {
    const [at, setAt] = useState(page.rows[0]?.id ?? '');
    const r = page.rows.find((x) => x.id === at) ?? page.rows[0];
    return (
        <MyShell at="visits" title={t`My medicines from the hospital`} under={r?.centre ?? t`Your stay`}>
            {page.rows.length > 1 && <div className="mb-4 flex flex-wrap gap-2 print:hidden" role="group" aria-label={t`Which stay?`}>{page.rows.map((x) => <Button key={x.id} quiet={x.id !== r?.id} aria-pressed={x.id === r?.id} onClick={() => setAt(x.id)}>{x.who}, {shortDay(x.list.at.slice(0, 10))}</Button>)}</div>}
            {r && !r.self && <div className="mb-3"><Pill area="support">{t`For ${r.who}`}</Pill></div>}
            {r ? <List key={r.id} r={r} /> : <Card title={t`No list yet`}><p className="flex items-start gap-2"><PillIcon size={22} aria-hidden className="mt-0.5 shrink-0" />{t`When you are in a hospital that works with us, the ward or the pharmacist can write here what you get, and what you take at home. For that you need a code from the hospital once.`}</p></Card>}
            <Button quiet className="mt-4 max-sm:w-full print:hidden" onClick={() => router.visit('/me/stay')}>{t`Your stay`}</Button>
        </MyShell>
    );
}
