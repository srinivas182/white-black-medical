import { daysInWords, visitsOn, type Visits } from '@bwm/domain/family-news';
import { t } from '@bwm/domain/words';
import { shortDay } from './MyShell';

/** When people may visit. What is different today stands first. */
export function VisitCard({ v, today }: { v: Visits; today: string }) {
    const now = visitsOn(v, today);
    return (
        <div className="grid gap-3">
            <div data-area={now.different ? 'day' : 'money'} className="rounded-2xl bg-k-tint p-4"><p>{t`Today`}</p>{now.different ? <p className="font-head text-xl font-bold break-words">{now.different}</p> : now.hours.length ? <p className="num font-head text-2xl font-bold">{now.hours.map((h) => `${h.from}–${h.until}`).join(', ')}</p> : <p className="font-head text-xl font-bold">{v.hours.length ? t`No visits today` : t`Ask the ward`}</p>}</div>
            {v.hours.length > 0 && <ul className="grid gap-1">{v.hours.map((h, i) => <li key={i} className="flex justify-between gap-3 border-b border-line pb-1"><span>{daysInWords(h.days)}</span><b className="num">{h.from}–{h.until}</b></li>)}</ul>}
            {v.people !== null && <p>{v.people === 1 ? t`One visitor at a time.` : t`At most ${v.people} visitors at a time.`}</p>}
            {v.words && <p className="break-words whitespace-pre-line">{v.words}</p>}
            {v.breaks.length > 0 && <ul className="grid gap-2">{v.breaks.map((b, i) => <li key={i} className="rounded-2xl bg-[#fff1cf] p-3 break-words"><b>{b.from === b.until ? shortDay(b.from) : t`${shortDay(b.from)} to ${shortDay(b.until)}`}</b> {b.words}</li>)}</ul>}
        </div>
    );
}
