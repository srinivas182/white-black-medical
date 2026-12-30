import { dotted, heardTexts, said, spoken, t, unclearWhys, type UnclearWhy } from '@bwm/domain/words';
import { router, usePage } from '@inertiajs/react';
import { MessageCircleQuestion, X } from 'lucide-react';
import { useRef, useState } from 'react';
import { Button } from './ui';

/** The words of this window itself, and our name. */
const own = ['Is a text not clear?', 'Which text is not clear?', 'Why is it not clear?', 'Another text', 'Only texts of the app stand here, nothing about you. We do not learn who told us.', 'Black and White Medicals', 'Skip the menu', ...Object.values(unclearWhys)];

/** A patient says which of our texts is not clear. We never learn who it was. */
export function Unclear() {
    const words = usePage().props.words as { tell?: boolean } | null | undefined;
    const box = useRef<HTMLDialogElement>(null);
    const [list, setList] = useState<{ en: string; text: string }[]>([]);
    const [picked, setPicked] = useState('');
    const [find, setFind] = useState('');
    const [busy, setBusy] = useState(false);
    if (!words?.tell) return null;
    const open = () => { setList(heardTexts(own).map((x) => ({ en: x.en, text: dotted(x.text) }))); setPicked(''); setFind(''); box.current?.showModal(); };
    const send = (why: UnclearWhy) => router.post('/me/unclear', { text: picked, why }, { preserveScroll: true, preserveState: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); box.current?.close(); } });
    const shown = list.filter((x) => x.text.toLowerCase().includes(find.trim().toLowerCase()));
    return (
        <div className="mt-6 print:hidden">
            <Button quiet icon={MessageCircleQuestion} className="max-sm:w-full" onClick={open}>{t`Is a text not clear?`}</Button>
            <dialog ref={box} aria-label={t`Is a text not clear?`} className="m-auto max-h-[90dvh] w-[calc(100%-1.5rem)] max-w-xl overflow-y-auto rounded-3xl p-5 backdrop:bg-[#16203a80]">
                <div className="mb-3 flex items-start justify-between gap-3"><h2 className="text-2xl">{picked ? t`Why is it not clear?` : t`Which text is not clear?`}</h2><button type="button" aria-label={t`Close`} onClick={() => box.current?.close()} className="grid size-11 shrink-0 place-items-center rounded-full bg-k-tint"><X size={22} aria-hidden /></button></div>
                {picked ? <>
                    <p lang={spoken()} className="rounded-2xl bg-k-tint p-3.5 text-lg break-words">{list.find((x) => x.en === picked)?.text}</p>
                    <div className="mt-3 grid gap-2.5">{(Object.entries(said(unclearWhys)) as [UnclearWhy, string][]).map(([k, w]) => <Button key={k} disabled={busy} onClick={() => send(k)}>{w}</Button>)}<Button quiet onClick={() => setPicked('')}>{t`Another text`}</Button></div>
                </> : <>
                    <p className="mb-3 text-mute">{t`Only texts of the app stand here, nothing about you. We do not learn who told us.`}</p>
                    {list.length > 8 && <input type="search" aria-label={t`Find a text`} placeholder={t`Find a text`} className="mb-3" value={find} onChange={(e) => setFind(e.target.value)} />}
                    <ul className="grid gap-2">{shown.slice(0, 40).map((x) => <li key={x.en}><button type="button" onClick={() => setPicked(x.en)} className="min-h-12 w-full rounded-2xl border-[1.5px] border-line px-3.5 py-2.5 text-left break-words hover:border-k-light">{x.text}</button></li>)}</ul>
                </>}
            </dialog>
        </div>
    );
}
