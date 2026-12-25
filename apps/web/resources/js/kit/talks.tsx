import { personWords, talkStates, type TalkLine, type TalkRow, type TalkShown, type TalkState } from '@bwm/domain/talk';
import { shownValues } from '@bwm/domain/vitals';
import { router } from '@inertiajs/react';
import { BadgeCheck, CircleCheck, Hourglass, Siren, Timer, UserX } from 'lucide-react';
import { day } from './money';
import { Pill } from './ui';

export const when = (at: string) => (at.length > 10 ? `${day(at.slice(0, 10))}, ${at.slice(11)}` : day(at));
const icons = { waits: Hourglass, advised: BadgeCheck, nobody: UserX, over: CircleCheck } as const;
export const TalkPill = ({ state }: { state: TalkState }) => <Pill area={talkStates[state].area} icon={icons[state]}>{talkStates[state].title}</Pill>;

/** One question in a list. The whole card opens it. */
export function TalkCard({ t, side }: { t: TalkRow; side: 'mine' | 'theirs' }) {
    return (
        <li>
            <button type="button" onClick={() => router.visit(`/centre/talks/${t.id}`)} aria-label={`Open the question about ${t.patient}, ${when(t.at)}`} className={`grid w-full gap-2 rounded-2xl border-[1.5px] bg-white p-3.5 text-left hover:border-k-light ${t.late ? 'border-bad' : 'border-line'}`}>
                <span className="flex flex-wrap items-center gap-x-3 gap-y-1.5"><b className="min-w-0 font-head text-lg break-words">{t.patient}</b><TalkPill state={t.state} />{t.urgent && t.state !== 'over' && <Pill area="store" icon={Siren}>Cannot wait</Pill>}{t.late && <Pill area="store" icon={Timer}>Too long</Pill>}</span>
                <span className="break-words">{t.start}</span>
                <span className="break-words text-mute">{side === 'mine' ? `You asked ${t.who.join(', ') || 'nobody now'}` : `${t.by} asks`}, {when(t.at)}{t.kind === 'nameless' && '. Without the name'}</span>
            </button>
        </li>
    );
}

/** What the other doctor can read about the patient. */
export function ShownFacts({ s }: { s: TalkShown }) {
    const values = s.vitals ? shownValues(s.vitals.values) : [];
    return (
        <dl className="grid gap-2.5">
            <div><dt className="text-mute">Patient</dt><dd className="font-semibold break-words">{personWords(s)}</dd></div>
            {s.allergies && <div className="rounded-2xl bg-[#fde7ea] p-3"><dt>Allergies, says the patient</dt><dd className="font-semibold break-words">{s.allergies}</dd></div>}
            {s.medicines && <div><dt className="text-mute">Medicines, says the patient</dt><dd className="font-semibold break-words">{s.medicines}</dd></div>}
            {values.length > 0 && <div><dt className="text-mute">Last measured{s.vitals?.at && `, ${day(s.vitals.at)}`}</dt><dd><ul className="mt-1 grid gap-1">{values.map((v) => <li key={v.key} className="flex justify-between gap-3 border-b border-line pb-1"><span>{v.title}</span><b className="tabular-nums">{v.text}</b></li>)}</ul></dd></div>}
        </dl>
    );
}

/** Words, photos and signed advice in one line of time. Advice looks different, so nobody takes a remark for it. */
export function TalkLines({ lines, photoAt, empty }: { lines: TalkLine[]; photoAt: string; empty: string }) {
    if (lines.length === 0) return <p className="rounded-2xl bg-k-tint p-4">{empty}</p>;
    return (
        <ol className="grid gap-2.5" aria-label="What was written">
            {lines.map((l) => l.kind === 'advice' ? (
                <li key={l.id} data-area="money" className="rounded-3xl border-2 border-k bg-k-tint p-4">
                    <p className="flex items-center gap-2 font-head text-lg font-bold"><BadgeCheck aria-hidden className="shrink-0 text-k-ink" />Signed advice</p>
                    <p className="mt-1.5 text-lg break-words whitespace-pre-line">{l.words}</p>
                    <p className="mt-1.5 break-words text-mute">{l.by}, {when(l.at)}</p>
                </li>
            ) : (
                <li key={l.id} className={`max-w-[85%] rounded-3xl p-3.5 ${l.mine ? 'justify-self-end bg-k-tint' : 'justify-self-start bg-[#f1f4fa]'}`}>
                    <span className="sr-only">{l.mine ? 'You' : l.by}: </span>
                    {l.kind === 'photo' && <a href={`${photoAt}/${l.id}`} target="_blank" rel="noopener noreferrer"><img src={`${photoAt}/${l.id}`} alt={`Photo of ${when(l.at)}. Opens large`} loading="lazy" className="mb-1.5 max-h-72 rounded-2xl" /></a>}
                    {l.words && <p className="break-words whitespace-pre-line">{l.words}</p>}
                    <p className="mt-0.5 text-[0.95rem] break-words text-mute">{l.mine ? '' : `${l.by}, `}{when(l.at)}</p>
                </li>
            ))}
        </ol>
    );
}
