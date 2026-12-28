import type { Mark } from '@bwm/domain/checks';
import { Camera, EyeOff, Trash2, X } from 'lucide-react';
import { useRef, useState } from 'react';
import { shrink } from './photo';
import { small, WordsForm, wrong } from './special';
import { Button } from './ui';

/** One photo of a place or a thing. It is made small and drawn again before it leaves the phone. */
export function PhotoPick({ id, about, onPick, error }: { id: string; about: string; onPick: (file: File | null) => void; error?: string }) {
    const input = useRef<HTMLInputElement>(null);
    const [look, setLook] = useState('');
    const [bad, setBad] = useState(false);
    const pick = async (file?: File) => {
        if (!file) return;
        const made = await shrink(file);
        setBad(made === null);
        setLook(made?.look ?? '');
        onPick(made?.file ?? null);
    };
    return (
        <div>
            {look ? <div className="relative w-fit"><img src={look} alt={`Your photo: ${about}`} className="max-h-48 rounded-2xl border-[1.5px] border-line" /><button type="button" aria-label={`Take the photo out: ${about}`} onClick={() => { setLook(''); onPick(null); }} className="absolute top-2 right-2 grid size-11 place-items-center rounded-full bg-white shadow"><X size={20} aria-hidden /></button></div>
                : <Button quiet icon={Camera} className={small} aria-label={`Photo: ${about}`} onClick={() => input.current?.click()}>Photo</Button>}
            <input ref={input} id={id} type="file" accept="image/*" capture="environment" className="hidden" aria-label={`Photo file: ${about}`} onChange={(e) => { void pick(e.target.files?.[0]); e.target.value = ''; }} />
            {wrong(bad ? 'This file cannot be opened. Take the photo again.' : error)}
        </div>
    );
}

/** Asked every time there is a photo. */
export function ClearTick({ on, onPick, error }: { on: boolean; onPick: (on: boolean) => void; error?: string }) {
    return <div><label className="flex min-h-11 cursor-pointer items-start gap-3 rounded-2xl bg-[#fff1cf] p-3.5"><input type="checkbox" className="mt-0.5 !size-6 !min-h-0 shrink-0" checked={on} onChange={(e) => onPick(e.target.checked)} /><span><b>I looked at the photos.</b> No person, no name and no paper of a patient is on them.</span></label>{wrong(error)}</div>;
}

export const photoPath = (id: string) => `/centre/checks/photos/${id}`;

export function Marks({ marks, about, lead }: { marks: Mark[]; about: string; lead: boolean }) {
    const [away, setAway] = useState('');
    if (!marks.length) return null;
    return (
        <ul className="mt-2 flex flex-wrap gap-3">{marks.map((m) => (
            <li key={m.id} className="max-w-full">
                {m.words && <p className="break-words">{m.words}</p>}
                {m.photo && <a href={photoPath(m.id)} target="_blank" rel="noreferrer" className="block w-fit"><img src={photoPath(m.id)} loading="lazy" alt={`Photo: ${about}`} className="mt-1 h-28 w-42 rounded-xl border-[1.5px] border-line bg-line object-cover" /></a>}
                {m.gone && <p className="flex items-center gap-1.5 text-mute"><EyeOff size={18} aria-hidden />A photo was taken away: {m.gone}</p>}
                {lead && m.photo && (away === m.id ? <WordsForm path={`${photoPath(m.id)}/away`} label="Why does it have to go?" button="Erase the photo" onDone={() => setAway('')} /> : <Button quiet icon={Trash2} className={`${small} mt-1.5`} aria-label={`Erase the photo: ${about}`} onClick={() => setAway(m.id)}>Erase</Button>)}
            </li>
        ))}</ul>
    );
}
