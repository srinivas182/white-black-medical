import { examWords, type MyPicture } from '@bwm/domain/imaging';
import { heads, nexts, sortMine, type MyResults, type PlainRow } from '@bwm/domain/plain';
import { say, t } from '@bwm/domain/words';
import { router } from '@inertiajs/react';
import { BookOpen, CalendarClock, FlaskConical, MessageCircleQuestion, ScanLine, Sparkles } from 'lucide-react';
import { useState } from 'react';
import { day } from '@/kit/money';
import { MyShell } from '@/kit/MyShell';
import { chip } from '@/kit/passport';
import { headIcons } from '@/kit/plain';
import { Tiles } from '@/kit/Tiles';
import { Button, IconBox, Pill } from '@/kit/ui';

function Row({ r }: { r: PlainRow }) {
    const h = r.head && heads[r.head];
    return (
        <li data-area={h ? h.area : 'control'}><button type="button" onClick={() => router.visit(`/me/results/${r.link}/${r.id}`)} className="flex w-full items-center gap-4 rounded-3xl bg-k-tint p-4 text-left">
            <IconBox icon={r.head ? headIcons[r.head] : FlaskConical} area={h ? h.area : 'control'} />
            <span className="min-w-0 flex-1"><b className="block font-head text-xl break-words">{r.test}</b><span className="block break-words">{r.again ? t`This result is looked at again.` : h ? say(h.title) : t`Read what your doctor says`}</span><span className="block text-mute break-words">{r.who}, {day(r.day)}, {r.centre}</span>
                {r.next && r.nextOn && <span className="block font-semibold">{say(nexts[r.next].title)}, {day(r.nextOn)}</span>}</span>
            <span className="grid shrink-0 justify-items-end gap-1.5">{r.fresh && !r.again && <Pill area="support">{t`New`}</Pill>}{r.answered && <Pill area="money">{t`Answer`}</Pill>}{r.asked && <Pill area="day">{t`Asked`}</Pill>}</span>
        </button></li>
    );
}

function Seen({ p }: { p: MyPicture }) {
    const h = p.head && heads[p.head];
    return (
        <li data-area={h ? h.area : 'control'}><button type="button" onClick={() => router.visit(`/me/pictures/${p.link}/${p.id}`)} className="flex w-full items-center gap-4 rounded-3xl bg-k-tint p-4 text-left">
            <IconBox icon={ScanLine} area={h ? h.area : 'control'} />
            <span className="min-w-0 flex-1"><b className="block font-head text-xl break-words">{examWords({ exam: p.title, side: p.side })}</b><span className="block break-words">{p.again ? t`This result is looked at again.` : h ? say(h.title) : ''}</span><span className="block text-mute break-words">{p.who}, {day(p.day)}, {p.centre}</span>
                {p.next && p.nextOn && <span className="block font-semibold">{say(nexts[p.next].title)}, {day(p.nextOn)}</span>}</span>
            {p.fresh && !p.again && <Pill area="support">{t`New`}</Pill>}
        </button></li>
    );
}

export default function Results({ mine: m }: { mine: MyResults }) {
    const pictures = m.pictures ?? [];
    const people = [...new Set([...m.rows, ...pictures].map((r) => r.who))];
    const [who, setWho] = useState('');
    const rows = sortMine(m.rows.filter((r) => !who || r.who === who));
    const fresh = m.rows.filter((r) => (r.fresh || r.answered) && !r.again).length + pictures.filter((r) => r.fresh && !r.again).length;
    const dated = [...m.rows, ...pictures].filter((r) => r.nextOn).length;
    const many = m.rows.length + pictures.length;
    const shown = pictures.filter((r) => !who || r.who === who);
    return (
        <MyShell at="passport" title={t`My results`} under={t`What your doctor found, in plain words`}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{fresh === 1 ? t`1 result is new` : fresh ? t`${fresh} results are new` : many ? t`You have seen everything` : t`No results yet`}</h2><p className="mt-1 text-lg">{many ? t`Read it, listen to it, and ask when something is not clear.` : t`When your doctor has looked at a result, it stands here with words that you understand.`}</p></section>
            {many > 0 && <Tiles tiles={[{ area: 'support', icon: Sparkles, value: String(fresh), label: t`New` }, { area: 'centres', icon: BookOpen, value: String(many), label: t`Results` }, { area: 'day', icon: CalendarClock, value: String(dated), label: t`With a next day` }, { area: 'store', icon: MessageCircleQuestion, value: String(m.rows.filter((r) => r.asked).length), label: t`Questions open` }]} />}
            {people.length > 1 && <div role="group" aria-label={t`Whose results`} className="mt-4 flex flex-wrap gap-2">{['', ...people].map((p) => <button key={p} type="button" aria-pressed={who === p} className={chip(who === p)} onClick={() => setWho(p)}>{p || t`Everybody`}</button>)}</div>}
            <ul className="mt-4 grid gap-3 lg:grid-cols-2">{rows.map((r) => <Row key={`${r.link}${r.id}`} r={r} />)}</ul>
            {shown.length > 0 && <section aria-label={t`X-rays and scans`} className="mt-5"><h2 className="mb-2.5 text-2xl">{t`X-rays and scans`}</h2><ul className="grid gap-3 lg:grid-cols-2">{shown.map((p) => <Seen key={`${p.link}${p.id}`} p={p} />)}</ul></section>}
            <div className="mt-4"><Button quiet onClick={() => router.visit('/me/treatment')}>{t`Plans, tests, glasses and exercises`}</Button></div>
        </MyShell>
    );
}
