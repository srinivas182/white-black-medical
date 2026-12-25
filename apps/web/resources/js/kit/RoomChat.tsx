import { newKey } from '@bwm/domain/bill';
import { mostPictures, type RoomLine } from '@bwm/domain/room';
import { ImagePlus, Send, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { shrink } from './photo';
import { Button } from './ui';

/** Messages and photos of one online visit. They belong to the file. */
export function RoomChat({ base, lines, mayWrite, other, error, onSend }: { base: string; lines: RoomLine[]; mayWrite: boolean; other: string; error?: string; onSend: (body: FormData) => Promise<boolean> }) {
    const [words, setWords] = useState('');
    const [photo, setPhoto] = useState<{ file: File; look: string } | null>(null);
    const [busy, setBusy] = useState(false);
    const [wrong, setWrong] = useState('');
    const end = useRef<HTMLLIElement>(null);
    const pick = useRef<HTMLInputElement>(null);
    const key = useRef(newKey());
    useEffect(() => { end.current?.scrollIntoView({ block: 'nearest' }); }, [lines.length]);
    const send = async () => {
        if (!words.trim() && !photo) { setWrong('Write something or choose a photo.'); return; }
        const body = new FormData();
        body.set('words', words); body.set('key', key.current);
        if (photo) body.set('picture', photo.file);
        setBusy(true);
        // The same key when it is tried again: it can arrive only once.
        if (await onSend(body)) { setWords(''); setPhoto(null); key.current = newKey(); }
        setBusy(false);
    };
    return (
        <div>
            {lines.length === 0 ? <p className="rounded-2xl bg-k-tint p-4">{mayWrite ? `Write to ${other}, or send a photo.` : 'Nothing was written.'}</p> : (
                <div role="log" aria-label="Messages" tabIndex={0} className="max-h-[26rem] overflow-y-auto pr-1"><ol className="grid gap-2.5">
                    {lines.map((l, i) => (
                        <li key={l.id} ref={i === lines.length - 1 ? end : undefined} className={`max-w-[85%] rounded-3xl p-3.5 ${l.mine ? 'justify-self-end bg-k-tint' : 'justify-self-start bg-[#f1f4fa]'}`}>
                            <span className="sr-only">{l.mine ? 'You' : l.by}: </span>
                            {l.picture && <a href={`${base}/lines/${l.id}`} target="_blank" rel="noopener noreferrer"><img src={`${base}/lines/${l.id}`} alt={`Photo from ${l.mine ? 'you' : l.by}, ${l.time}. Opens large`} loading="lazy" className="mb-1.5 max-h-60 rounded-2xl" /></a>}
                            {l.words && <p className="break-words whitespace-pre-line">{l.words}</p>}
                            <p className="mt-0.5 text-[0.95rem] text-mute">{l.mine ? '' : `${l.by}, `}{l.time}</p>
                        </li>
                    ))}
                </ol></div>
            )}
            {mayWrite && (
                <form noValidate className="mt-3 grid gap-2.5" onSubmit={(e) => { e.preventDefault(); void send(); }}>
                    {photo && <div className="flex items-center gap-3 rounded-2xl bg-k-tint p-2.5"><img src={photo.look} alt="The photo you chose" className="h-20 rounded-xl" /><span className="flex-1">Good to see? Then send it.</span><Button quiet icon={X} className="!min-h-11" onClick={() => setPhoto(null)}>Take away</Button></div>}
                    <label htmlFor="say" className="sr-only">Your message</label>
                    <textarea id="say" rows={2} maxLength={2000} value={words} placeholder="Your message" onChange={(e) => { setWords(e.target.value); setWrong(''); }} onKeyDown={(e) => { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); void send(); } }} />
                    {(wrong || error) && <p role="alert" className="font-semibold text-bad">{wrong || error}</p>}
                    <div className="flex flex-wrap gap-2.5 max-sm:*:flex-auto">
                        <Button type="submit" icon={Send} disabled={busy}>{busy ? 'One moment' : 'Send'}</Button>
                        <Button quiet icon={ImagePlus} disabled={lines.filter((l) => l.picture).length >= mostPictures} onClick={() => pick.current?.click()}>Photo</Button>
                        <input ref={pick} type="file" accept="image/*" className="hidden" aria-label="Choose a photo" onChange={(e) => { const f = e.target.files?.[0]; e.target.value = ''; if (f) void shrink(f).then((s) => (s ? setPhoto(s) : setWrong('This file is not a picture we can open.'))); }} />
                    </div>
                </form>
            )}
        </div>
    );
}
