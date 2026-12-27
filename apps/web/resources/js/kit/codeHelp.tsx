import type { Code } from '@bwm/domain/claims';
import { hintSays, leftSays, refusalWords, whichOne, type Hints, type RefusalKey } from '@bwm/domain/code-hints';
import { Check, CircleHelp, GraduationCap, History, Quote, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { ask } from './ask';
import { chip } from './passport';
import { small } from './special';
import { Button } from './ui';

/** Lines of the own list that have the same words as the note. The doctor takes or refuses each one. */
export function CodeHelp({ claim, codes, refused, onTake, onRefuse }: { claim: string; codes: Code[]; refused: Record<string, RefusalKey>; onTake: (c: Code[]) => void; onRefuse: (code: string, why: RefusalKey) => void }) {
    const [h, setH] = useState<Hints | null | 'failed'>(null);
    const [no, setNo] = useState('');
    useEffect(() => { let here = true; void ask<Hints>('GET', `/centre/claims/${claim}/hints`).then((r) => { if (here) setH(r.ok ? r.data : 'failed'); }); return () => { here = false; }; }, [claim]);
    if (h === null) return <p className="rounded-2xl bg-k-tint p-3.5">Comparing your note with your list…</p>;
    if (h === 'failed') return <p className="rounded-2xl bg-k-tint p-3.5">The help does not answer now. Find the code below, as always.</p>;
    if (!h.note) return <p className="rounded-2xl bg-k-tint p-3.5">You have no signed note with what you think it is, for this day. With a note, we can show codes with the same words.</p>;
    if (!h.list) return null;
    const has = (c: string) => codes.some((x) => x.code === c);
    const left = leftSays(h.left);
    const groups = h.groups.map((g) => ({ ...g, options: g.options.filter((o) => !has(o.code) && !refused[o.code]) })).filter((g) => g.options.length);
    // What an example or an earlier choice says about one code stands beside that code, not in a card of its own.
    const shown = groups.flatMap((g) => g.options.map((o) => o.code));
    const once = <T extends { codes: Code[] }>(all: T[], code: string) => all.filter((x) => x.codes.length === 1 && x.codes[0]!.code === code);
    const own = <T extends { codes: Code[] }>(all: T[]) => all.filter((x) => !(x.codes.length === 1 && shown.includes(x.codes[0]!.code)) && !x.codes.every((c) => has(c.code) || refused[c.code]));
    const [examples, mine] = [own(h.examples), own(h.mine)];
    const sets = (key: string, list: Code[], label: string) => <Button key={key} quiet icon={Check} className={`${small} mt-2`} aria-label={label} disabled={list.every((x) => has(x.code))} onClick={() => onTake(list)}>{list.every((x) => has(x.code)) ? 'Taken' : `Take ${list.map((x) => x.code).join(', ')}`}</Button>;
    return (
        <section aria-label="Help with codes" className="grid gap-3">
            {h.unsure && <p className="flex items-start gap-2.5 rounded-2xl bg-[#fff1cf] p-3.5"><CircleHelp size={22} aria-hidden className="mt-0.5 shrink-0" /><span><b>Your note is not sure.</b> Take only a code for what you know. What you suspect is not yet an illness.</span></p>}
            {groups.map((g) => { const which = g.open && g.options.length > 1 ? whichOne(g) : []; return (
                <div key={g.options[0]!.code} className="rounded-2xl border-2 border-dashed border-k p-3.5"><p className="flex items-start gap-2.5"><Quote size={20} aria-hidden className="mt-1 shrink-0" /><span className="min-w-0 break-words">Your note says <b>{g.because.join(', ')}</b></span></p>
                    {which.length > 0 && <p className="mt-2 rounded-xl bg-[#fff1cf] p-2.5"><b>Which one?</b> Your note does not say: {which.join(', ')}.</p>}
                    <ul className="mt-2.5 grid gap-2">{g.options.map((o) => <li key={o.code} aria-label={o.code} className="rounded-2xl bg-white p-3 ring-[1.5px] ring-line"><div className="flex flex-wrap items-center gap-2.5"><span className="min-w-40 flex-1 break-words"><b className="font-head text-lg">{o.code}</b> {o.words}{hintSays(o) && <span className="block text-mute">{hintSays(o)}</span>}{once(h.mine, o.code).map((m, i) => <span key={i} className="mt-1 flex items-start gap-1.5"><History size={18} aria-hidden className="mt-0.5 shrink-0" />You chose it {m.times === 1 ? 'once' : `${m.times} times`} for nearly the same words.</span>)}{once(h.examples, o.code).map((e) => <span key={e.id} className="mt-1 flex items-start gap-1.5"><GraduationCap size={18} aria-hidden className="mt-0.5 shrink-0" /><span>Example of {e.by}: {e.why}</span></span>)}{!o.first && <span className="block text-mute">Cannot stand first.</span>}</span><span className="flex gap-2"><Button icon={Check} className={small} aria-label={`Take ${o.code}`} onClick={() => onTake([{ code: o.code, words: o.words }])}>Take</Button><Button quiet icon={X} className={small} aria-label={`Not ${o.code}`} aria-expanded={no === o.code} onClick={() => setNo(no === o.code ? '' : o.code)}>No</Button></span></div>
                        {no === o.code && <div role="group" aria-label={`Why not ${o.code}?`} className="mt-2.5 flex flex-wrap gap-2">{(Object.keys(refusalWords) as RefusalKey[]).map((k) => <button key={k} type="button" className={chip(false)} onClick={() => { onRefuse(o.code, k); setNo(''); }}>{refusalWords[k]}</button>)}</div>}</li>)}</ul></div>); })}
            {examples.map((e) => <div key={e.id} className="rounded-2xl border-[1.5px] border-line p-3.5"><p className="flex items-start gap-2.5"><GraduationCap size={22} aria-hidden className="mt-0.5 shrink-0" /><span className="min-w-0 break-words"><b>Example of {e.by}:</b> {e.words}<span className="mt-1 block">{e.codes.map((x) => <span key={x.code} className="block"><b>{x.code}</b> {x.words}</span>)}</span><span className="mt-1 block text-mute">Why: {e.why}</span></span></p>{sets(e.id, e.codes, `Take the example of ${e.by}`)}</div>)}
            {mine.map((m, i) => <div key={i} className="rounded-2xl border-[1.5px] border-line p-3.5"><p className="flex items-start gap-2.5"><History size={22} aria-hidden className="mt-0.5 shrink-0" /><span className="min-w-0 break-words"><b>For nearly the same words you chose, {m.times === 1 ? 'once' : `${m.times} times`}:</b>{m.codes.map((x) => <span key={x.code} className="block"><b>{x.code}</b> {x.words}</span>)}</span></p>{sets(`m${i}`, m.codes, 'Take what I chose before')}</div>)}
            {!groups.length && !h.mine.length && !h.examples.length && !codes.length && Object.keys(refused).length === 0 && <p className="rounded-2xl bg-k-tint p-3.5">No line of your list has the words of your note. Find the code below. Next time we show what you chose.</p>}
            <p className="text-mute">Only compared by words, in this program. Sorted by how well they fit. We never look at what a code pays.{left && ` ${left}`}</p>
        </section>
    );
}
