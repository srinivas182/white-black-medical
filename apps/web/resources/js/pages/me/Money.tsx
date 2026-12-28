import { moneyHead, moneyStates, planDayWords, planWords, type MyBillRow, type MyBills, type MyPlan } from '@bwm/domain/patient-money';
import { say, t } from '@bwm/domain/words';
import { router } from '@inertiajs/react';
import { CircleCheck, HandCoins, Hourglass, MessageCircleQuestion, ReceiptText } from 'lucide-react';
import { useState } from 'react';
import { day, money } from '@/kit/money';
import { MyShell } from '@/kit/MyShell';
import { MoneyPill } from '@/kit/ownMoney';
import { chip } from '@/kit/passport';
import { Tiles } from '@/kit/Tiles';
import { Button, IconBox, Pill } from '@/kit/ui';

function Row({ r }: { r: MyBillRow }) {
    const s = moneyStates[r.state];
    return (
        <li data-area={s.area}><button type="button" onClick={() => router.visit(`/me/money/${r.link}/${r.id}`)} className="flex w-full flex-wrap items-start gap-4 rounded-3xl bg-k-tint p-4 text-left">
            <IconBox icon={r.due > 0 ? HandCoins : s.step === 3 ? CircleCheck : Hourglass} area={s.area} />
            <span className="min-w-40 flex-1"><b className="block font-head text-xl break-words">{r.centre}</b><span className="block text-mute">{r.who}, {day(r.day)}, {t`bill ${r.number}`}</span><span className="mt-2 flex flex-wrap gap-2"><MoneyPill state={r.state} />{r.decide && <Pill area="control">{t`Read and decide`}</Pill>}{r.answered && <Pill area="support">{t`Answer`}</Pill>}{r.asked && <Pill area="day">{t`Asked`}</Pill>}</span></span>
            <span className="text-right"><b className="num block text-2xl">{money(r.due > 0 ? r.due : r.total)}</b><span className="text-mute">{r.due > 0 ? (r.due < r.total ? t`of ${money(r.total)}` : t`to pay`) : t`whole bill`}</span></span>
        </button></li>
    );
}

/** Paying in parts: say yes, and see what is next. */
function Plan({ p }: { p: MyPlan }) {
    const w = planWords(p, money, day);
    const say_ = (yes: boolean) => router.post(`/me/money/${p.link}/plans/${p.id}`, { yes }, { preserveScroll: true });
    return (
        <section aria-label={t`Pay in parts`} data-area="centres" className="mt-4 rounded-3xl bg-k-tint p-5"><h3 className="text-2xl break-words">{w.title}</h3><p className="mt-1 text-lg break-words">{w.note}</p><p className="mt-1 text-mute">{p.centre}, {p.who}</p>
            <ol className="mt-3 grid gap-2">{p.days.map((d) => <li key={d.due} className="flex flex-wrap items-center justify-between gap-2 rounded-2xl bg-white p-3.5"><span><b className="block">{day(d.due)}</b><span className="text-mute">{planDayWords(d)}</span></span><b className="num text-xl">{money(d.cents)}</b></li>)}</ol>
            {p.state === 'offered' && <div className="mt-4 flex flex-wrap gap-2.5 max-sm:*:flex-auto"><Button className="min-h-14" icon={CircleCheck} onClick={() => say_(true)}>{t`Yes, I pay in parts`}</Button><Button quiet className="min-h-14" onClick={() => say_(false)}>{t`No, thank you`}</Button></div>}
            {p.state === 'broken' && p.phone && <a href={`tel:${p.phone}`} className="mt-4 inline-flex min-h-14 items-center rounded-2xl bg-k px-6 font-head text-lg font-bold text-white">{t`Call ${p.phone}`}</a>}
        </section>
    );
}

/** All bills of the family: what to pay now, and where each claim is. */
export default function Money({ mine: { rows, plans = [] } }: { mine: MyBills }) {
    const [who, setWho] = useState('');
    const people = [...new Set(rows.map((r) => r.who))];
    const head = moneyHead(rows, money);
    const shown = rows.filter((r) => !who || r.who === who);
    const at = (states: string[]) => rows.filter((r) => states.includes(r.state)).length;
    return (
        <MyShell at="home" title={t`My bills`} under={t`What you pay, and what the medical aid does`}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{rows.length ? head.title : t`No bills yet`}</h2><p className="mt-1 text-lg">{rows.length ? head.note : t`After a visit you see here what it cost and who pays.`}</p></section>
            {rows.length > 0 && <Tiles tiles={[{ area: 'store', icon: HandCoins, value: String(rows.filter((r) => r.due > 0).length), label: t`To pay` }, { area: 'centres', icon: Hourglass, value: String(at(['prepare', 'back', 'way', 'with', 'rest', 'yes', 'no'])), label: t`At the medical aid` }, { area: 'money', icon: CircleCheck, value: String(at(['paid', 'done'])), label: t`Settled` }, { area: 'support', icon: MessageCircleQuestion, value: String(rows.filter((r) => r.asked).length), label: t`Questions open` }]} />}
            {plans.map((p) => <Plan key={p.id} p={p} />)}
            {people.length > 1 && <div role="group" aria-label={t`Whose bills`} className="mt-4 flex flex-wrap gap-2">{['', ...people].map((p) => <button key={p} type="button" aria-pressed={who === p} className={chip(who === p)} onClick={() => setWho(p)}>{p || t`Everybody`}</button>)}</div>}
            <ul className="mt-4 grid gap-3 lg:grid-cols-2">{shown.map((r) => <Row key={`${r.link}${r.id}`} r={r} />)}</ul>
            <p className="mt-4 flex items-start gap-3 rounded-3xl bg-[#e8ecff] p-4"><ReceiptText aria-hidden className="mt-0.5 shrink-0" /><span>{say('Bills of a child from 12 years on do not stand here. A bill says where somebody has been, and that is private.')}</span></p>
        </MyShell>
    );
}
