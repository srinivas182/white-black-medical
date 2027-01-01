import { say, t } from '@bwm/domain/words';
import { waitAnswers, type Waits } from '@bwm/domain/ask';
import { emergency, findHelp, helpHere, soundsIll, type HelpAnswer } from '@bwm/domain/help';
import { router, usePage } from '@inertiajs/react';
import { MessageCircleQuestionMark, Search, UserRound, X } from 'lucide-react';
import { Fragment, useEffect, useId, useRef, useState } from 'react';
import { Button } from './ui';

/** Where the person is, without IDs: a part with a number in it is left out. */
const here = (): string => window.location.pathname.split('/').filter((p) => /^[a-z-]*$/.test(p)).join('/') || '/';

/** The mark that our own pages send with each form. */
export const token = (): string => decodeURIComponent(/XSRF-TOKEN=([^;]+)/.exec(document.cookie)?.[1] ?? '');

export function EmergencyNumbers() {
    return <p className="rounded-2xl bg-[#fde7ea] p-3.5">{t`I cannot judge health. Ask your doctor or nurse. Is it an emergency? Call now:`}{' '}{emergency().map((n) => <a key={n.number} href={`tel:${n.number}`} className="mr-4 inline-flex min-h-11 items-center font-bold underline underline-offset-4">{say(n.title)} {n.number}</a>)}</p>;
}

export type AskSide = 'centre' | 'vendor' | 'me' | 'hq' | 'partner' | 'agent';
const from: Record<AskSide, string> = { centre: '/centre/help/ask', vendor: '/vendor/help/ask', me: '/me/help/ask', hq: '/ask/hq', partner: '/ask/partner', agent: '/ask/agent' };
/** What the server said, for a minute. Somebody who opens it three times asks it once. */
let kept: { side: string; at: number; list: HelpAnswer[] } | null = null;
async function ownAnswers(side: AskSide): Promise<HelpAnswer[]> {
    const key = `${side}:${window.location.pathname.split('/')[1]}`;
    if (kept && kept.side === key && Date.now() - kept.at < 60_000) return kept.list;
    try {
        const r = await fetch(from[side], { headers: { Accept: 'application/json' } });
        if (!r.ok) return [];
        const list = ((await r.json()) as { answers: HelpAnswer[] }).answers;
        kept = { side: key, at: Date.now(), list };
        return list;
    } catch { return []; }
}
/** Somebody else may sit here now, or another place is open. */
export const forgetAnswers = () => { kept = null; };

/** Answers in this order: the numbers of this page, the own data of whoever asks, what people wrote, and then a person. No outside service reads a question. */
export function AskMe({ help, askAt, side, menu = [], go }: { help: HelpAnswer[]; askAt?: string; side?: AskSide; /** The lines of the menu, with what waits behind each. */ menu?: Waits[]; go?: (key: string) => void }) {
    const [shown, setShown] = useState(false);
    const unread = askAt ? Number(usePage().props.answers ?? 0) : 0;
    return (
        <>
            <button type="button" aria-haspopup="dialog" onClick={() => setShown(true)} className="fixed right-4 bottom-24 z-20 flex size-14 items-center justify-center gap-2 rounded-full bg-ink font-head text-lg font-bold text-white shadow-xl lg:right-6 lg:bottom-6 lg:w-auto lg:px-5">
                <MessageCircleQuestionMark size={26} aria-hidden /><span className="max-lg:sr-only">{t`Ask me`}</span>
                {unread > 0 && <span className="grid h-6 min-w-6 place-items-center rounded-full bg-bad px-1.5 text-sm max-lg:absolute max-lg:-top-1 max-lg:-right-1">{unread}<span className="sr-only">{' '}{t`new`}</span></span>}
            </button>
            {shown && <Answers help={help} askAt={askAt} side={side} menu={menu} to={go} unread={unread} onClose={() => setShown(false)} />}
        </>
    );
}

type Found = HelpAnswer & { key?: string };
function Answers({ help: fixed, askAt, side, menu, to, unread, onClose }: { help: HelpAnswer[]; askAt?: string; side?: AskSide; menu: Waits[]; to?: (key: string) => void; unread: number; onClose: () => void }) {
    const [own, setOwn] = useState<HelpAnswer[]>([]);
    const [sent, setSent] = useState('');
    useEffect(() => { let here = true; if (side) void ownAnswers(side).then((l) => { if (here) setOwn(l); }); return () => { here = false; }; }, [side]);
    const waits: Found[] = menu.some((m) => m.count != null) ? waitAnswers(menu) : [];
    // Own numbers first: whoever asks "how many" wants the number and not the way to it.
    const help: Found[] = [...waits, ...own, ...fixed];
    const box = useRef<HTMLDialogElement>(null);
    const [open, setOpen] = useState<string | null>(null);
    const [typed, setTyped] = useState('');
    const field = useId();
    // Nothing typed yet: first what belongs to this page.
    const near: Found[] = typed.trim() ? [] : helpHere(fixed, window.location.pathname, 'web');
    const found: Found[] = typed.trim() ? findHelp(help, typed) : [...near, ...waits.slice(0, 1), ...own, ...fixed.filter((h) => !near.includes(h))];
    const miss = () => { setSent(typed); void fetch('/ask/miss', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token() }, body: JSON.stringify({ side, words: typed }) }).catch(() => undefined); };
    const go = (path: string) => { box.current?.close(); router.visit(path); };
    useEffect(() => { box.current?.showModal(); }, []);
    return (
        <dialog ref={box} onClose={onClose} aria-label={t`Ask me`} className="mx-auto mt-auto max-h-[88dvh] w-full max-w-lg rounded-t-3xl p-5 backdrop:bg-[#16203a80] lg:mr-6 lg:mb-6 lg:w-[27rem] lg:rounded-3xl">
            <div className="mb-3 flex items-center justify-between"><h2 className="text-2xl">{t`How can I help?`}</h2><button type="button" aria-label={t`Close`} onClick={() => box.current?.close()} className="grid size-11 place-items-center rounded-full bg-k-tint"><X size={22} /></button></div>
            {unread > 0 && askAt && <Button className="mb-3 w-full" onClick={() => go(askAt)}>{unread === 1 ? t`Read the answer to your question` : t`Read ${unread} answers`}</Button>}
            <div className="relative mb-3"><label htmlFor={field} className="sr-only">{t`Type your question`}</label><Search size={20} aria-hidden className="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-mute" /><input id={field} type="search" maxLength={120} autoComplete="off" placeholder={t`Type your question`} className="!pl-11" value={typed} onChange={(e) => { setTyped(e.target.value); setOpen(null); }} /></div>
            <div aria-live="polite" className="grid gap-2">
                {soundsIll(typed) && <EmergencyNumbers />}
                {found.length === 0 && side && typed.trim().length > 3 && !soundsIll(typed) && (sent === typed ? <p className="px-1 font-semibold">{t`Thank you. We write an answer for it.`}</p> : <Button quiet onClick={miss}>{t`Tell us that this answer is missing`}</Button>)}
                {found.length === 0 && <p className="px-1">{t`I have no answer for this. Try one other word${askAt ? t`, or ask a person` : ''}.`}</p>}
            </div>
            {near.length > 0 && <h3 className="px-1 text-lg">{t`About this page`}</h3>}
            <ul className="mt-2 grid gap-2">
                {found.map((h, i) => (<Fragment key={h.question}>
                    {near.length > 0 && i === near.length && <li><h3 className="mt-2 px-1 text-lg">{t`Other questions`}</h3></li>}
                    <li className="rounded-2xl border-[1.5px] border-line">
                        <button type="button" aria-expanded={open === h.question} onClick={() => setOpen(open === h.question ? null : h.question)} className="min-h-12 w-full px-4 py-2 text-left font-semibold">{say(h.question)}</button>
                        {open === h.question && <div className="grid gap-3 px-4 pb-3.5"><p>{say(h.answer)}</p>{(h.key ?? h.web) && h.web !== window.location.pathname && <Button quiet className="justify-self-start" onClick={() => { if (h.key && to) { box.current?.close(); to(h.key); } else go(h.web!); }}>{t`Take me there`}</Button>}</div>}
                    </li></Fragment>
                ))}
            </ul>
            {askAt && <Button quiet icon={UserRound} className="mt-3 w-full" onClick={() => go(`${askAt}?page=${here()}`)}>{t`Ask a person`}</Button>}
        </dialog>
    );
}
