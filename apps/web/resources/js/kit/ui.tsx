import { sayFilled } from '@bwm/domain/words';
import type { Area } from '@bwm/design';
import { CircleAlert, Hand, type LucideIcon } from 'lucide-react';
import { useEffect, useRef, type ButtonHTMLAttributes, type ReactNode } from 'react';
import { MiniFlower } from './Flower';

type ButtonProps = ButtonHTMLAttributes<HTMLButtonElement> & { icon?: LucideIcon; quiet?: boolean; area?: Area };

export function Button({ icon: Icon, quiet, area, children, className = '', ...rest }: ButtonProps) {
    const look = quiet ? 'border-[1.5px] border-line bg-white text-ink hover:bg-k-tint' : 'bg-k text-white hover:brightness-110';
    return (
        <button type="button" data-area={area} className={`inline-flex min-h-12 items-center justify-center gap-2 rounded-2xl px-5 font-head text-[1.05rem] font-bold disabled:opacity-50 ${look} ${className}`} {...rest}>
            {Icon && <Icon size={20} aria-hidden />}
            {children}
        </button>
    );
}

export function IconBox({ icon: Icon, area, size = 44 }: { icon: LucideIcon; area?: Area; size?: 36 | 44 }) {
    return (
        <span data-area={area} className={`vivid grid shrink-0 place-items-center rounded-2xl text-white ${size === 44 ? 'size-11' : 'size-9'}`}>
            <Icon size={size === 44 ? 23 : 19} aria-hidden />
        </span>
    );
}

export function Card({ title, note, action, children, className = '', area }: { title?: string; note?: string; action?: ReactNode; children: ReactNode; className?: string; area?: Area }) {
    return (
        <section data-area={area} className={`min-w-0 rounded-3xl border-[1.5px] border-line bg-white p-4 sm:p-5 ${className}`}>
            {title && (
                <header className="mb-3 flex items-start justify-between gap-3">
                    <div>
                        <h2 className="text-xl">{title}</h2>
                        {note && <p className="mt-1 text-mute">{note}</p>}
                    </div>
                    {action}
                </header>
            )}
            {children}
        </section>
    );
}

export function Pill({ area, icon: Icon, children }: { area: Area; icon?: LucideIcon; children: ReactNode }) {
    return (
        <span data-area={area} className="inline-flex items-center gap-1.5 whitespace-nowrap max-[359px]:whitespace-normal rounded-full bg-k-tint px-3 py-1 text-[0.95rem] font-semibold text-k-ink">
            {Icon && <Icon size={15} aria-hidden className="shrink-0" />}
            {children}
        </span>
    );
}

export type Message = { kind: 'done' | 'stopped' | 'failed'; title: string; text: string; /** Without the flower: for news that nobody cheers about. */ quiet?: boolean };

/** The three message types. Each has its own picture, so nobody depends on the colour. */
export function Notice({ message, action }: { message: Message | null; action?: ReactNode }) {
    const box = useRef<HTMLDivElement>(null);
    // The button can be far below the message on a phone, so bring the message into view.
    // After a form the browser gets its old place back a moment later, so look once more when that is over.
    useEffect(() => {
        if (!message) return;
        const look = () => box.current?.scrollIntoView({ block: 'nearest' });
        look();
        const again = setTimeout(look, 200);
        return () => clearTimeout(again);
    }, [message]);
    const look = { done: 'bg-[#e2f5ec]', stopped: 'bg-[#fff1cf]', failed: 'bg-[#fde7ea]' };
    return (
        <div ref={box} className="scroll-mt-4" role={message?.kind === 'done' ? 'status' : 'alert'}>
            {message && (
                <div className={`mb-4 flex flex-wrap items-center gap-3 rounded-3xl p-4 ${message.quiet ? 'border-2 border-line bg-white' : look[message.kind]}`}>
                    {message.kind === 'done' && !message.quiet && <MiniFlower />}
                    {message.kind === 'stopped' && <span className="grid size-11 shrink-0 place-items-center rounded-2xl bg-warn text-ink"><Hand size={24} aria-hidden /></span>}
                    {message.kind === 'failed' && <span className="grid size-11 shrink-0 place-items-center rounded-2xl bg-bad text-white"><CircleAlert size={24} aria-hidden /></span>}
                    <div className="min-w-48 flex-1">
                        <p className="font-head text-lg font-bold">{sayFilled(message.title)}</p>
                        <p>{sayFilled(message.text)}</p>
                    </div>
                    {action}
                </div>
            )}
        </div>
    );
}

/** Numbered steps, for jobs that really have an order. */
export function Steps({ names, current }: { names: string[]; current: number }) {
    return (
        <ol className="mb-5 flex gap-2" aria-label="Steps">
            {names.map((name, i) => (
                <li key={name} aria-current={i === current ? 'step' : undefined} className="min-w-0 flex-1">
                    <span className={`block h-2 rounded-full ${i < current ? 'bg-warn' : i === current ? 'bg-k' : 'bg-line'}`} />
                    <span className={`mt-1.5 block truncate text-[0.95rem] ${i === current ? 'font-bold text-ink' : 'text-mute'}`}>{name}</span>
                </li>
            ))}
        </ol>
    );
}

export function Choice({ on, onPick, title, note, icon, area }: { on: boolean; onPick: () => void; title: string; note?: string; icon?: LucideIcon; area?: Area }) {
    return (
        <button type="button" aria-pressed={on} onClick={onPick} className={`flex min-h-14 w-full items-center gap-3 rounded-2xl border-2 p-3 text-left ${on ? 'border-k bg-k-tint' : 'border-line bg-white hover:border-k-light'}`}>
            {icon && <IconBox icon={icon} area={area} />}
            <span className="min-w-0">
                <span className="block font-head text-lg font-bold">{title}</span>
                {note && <span className="block text-mute">{note}</span>}
            </span>
        </button>
    );
}

export function Field({ label, unit, children, htmlFor, error }: { label: string; unit?: string; children: ReactNode; htmlFor: string; error?: string }) {
    return (
        <div>
            <label htmlFor={htmlFor} className="mb-1 block">
                {label} {unit && <span className="font-normal text-mute">({unit})</span>}
            </label>
            {children}
            {error && <p role="alert" className="mt-1.5 flex items-start gap-1.5 font-semibold text-bad"><CircleAlert size={19} aria-hidden className="mt-0.5 shrink-0" />{sayFilled(error)}</p>}
        </div>
    );
}
