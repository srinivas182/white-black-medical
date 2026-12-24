import { ownColours, type Area } from '@bwm/design';
import { Head, Link, router } from '@inertiajs/react';
import { ALargeSmall, ArrowLeftRight, Ellipsis, LogOut, MessageCircleQuestionMark, PanelLeftClose, PanelLeftOpen, RotateCcw, X, type LucideIcon } from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { startAgain } from '@/visit/store';
import { OwnLogo, type OwnLook } from './look';
import { Button } from './ui';

export interface MenuItem<K extends string> { key: K; label: string; icon: LucideIcon; area: Area; count?: number }
export interface Help { question: string; answer: string }

function remembered(key: string): boolean {
    try { return localStorage.getItem(key) === '1'; } catch { return false; }
}
function remember(key: string, on: boolean): void {
    try { localStorage.setItem(key, on ? '1' : '0'); } catch { /* storage is blocked: the choice lasts for this page */ }
}
function useChoice(key: string): [boolean, () => void] {
    const [on, setOn] = useState(() => remembered(key));
    return [on, () => { setOn(!on); remember(key, !on); }];
}

export function Logo({ size = 40 }: { size?: number }) {
    return <svg width={size} height={size} viewBox="0 0 32 32" aria-hidden className="shrink-0"><rect width="32" height="32" rx="10" fill="#fff" /><path d="M16 0h6a10 10 0 0 1 10 10v12a10 10 0 0 1-10 10h-6z" fill="#3d4866" /><path d="M13 7h3v18h-3v-6H7v-6h6z" fill="#16203a" /><path d="M16 7h3v6h6v6h-6v6h-3z" fill="#fff" /></svg>;
}

export const signOut = (): void => router.post('/sign-out');

/** Fixed answers for now. The real assistant comes later and is chosen in HQ, Integrations. */
function AskMe({ help }: { help: Help[] }) {
    const box = useRef<HTMLDialogElement>(null);
    const [open, setOpen] = useState<number | null>(null);
    return (
        <>
            <button type="button" onClick={() => box.current?.showModal()} className="fixed right-4 bottom-24 z-20 flex size-14 items-center justify-center gap-2 rounded-full bg-ink font-head text-lg font-bold text-white shadow-xl lg:right-6 lg:bottom-6 lg:w-auto lg:px-5">
                <MessageCircleQuestionMark size={26} aria-hidden /><span className="max-lg:sr-only">Ask me</span>
            </button>
            <dialog ref={box} aria-label="Ask me" className="mx-auto mt-auto w-full max-w-lg rounded-t-3xl p-5 backdrop:bg-[#16203a80] lg:mr-6 lg:mb-6 lg:w-[26rem] lg:rounded-3xl">
                <div className="mb-3 flex items-center justify-between"><h2 className="text-2xl">How can I help?</h2><button type="button" aria-label="Close" onClick={() => box.current?.close()} className="grid size-11 place-items-center rounded-full bg-k-tint"><X size={22} /></button></div>
                <ul className="grid gap-2">
                    {help.map((h, i) => (
                        <li key={h.question} className="rounded-2xl border-[1.5px] border-line">
                            <button type="button" aria-expanded={open === i} onClick={() => setOpen(open === i ? null : i)} className="min-h-12 w-full px-4 py-2 text-left font-semibold">{h.question}</button>
                            {open === i && <p className="px-4 pb-3">{h.answer}</p>}
                        </li>
                    ))}
                </ul>
            </dialog>
        </>
    );
}

interface ShellProps<K extends string> { menu: MenuItem<K>[]; at: K; go: (key: K) => void; title: string; under: string; place?: string; person: string; help: Help[]; /** Name of the centre: tenants see their own name, not ours. */ brand?: string; look?: OwnLook; /** The test screens have a made-up day that can start again. */ demo?: boolean; children: ReactNode }

/** One frame for every role: dark menu on a computer, white bar at the thumb on a phone. */
export function Shell<K extends string>({ menu, at, go, title, under, place, person, help, brand = 'Black and White Medicals', look, demo = false, children }: ShellProps<K>) {
    const [closed, toggleMenu] = useChoice('bwm-menu-closed');
    const [large, toggleText] = useChoice('bwm-large-text');
    const area = menu.find((m) => m.key === at)?.area ?? 'day';
    const main = useRef<HTMLElement>(null);
    const [elsewhere, change] = demo ? ['/demo', 'Change role'] : ['/start', 'Change place'];

    useEffect(() => { document.documentElement.dataset.text = large ? 'large' : 'normal'; }, [large]);

    const open = (key: K) => { go(key); window.scrollTo(0, 0); main.current?.focus({ preventScroll: true }); };
    const more = useRef<HTMLDialogElement>(null);
    // A thumb needs room: with more than five menus the last ones go behind More.
    const shown = menu.length > 5 ? menu.slice(0, 4) : menu;
    const hidden = menu.slice(shown.length);
    const inMore = hidden.some((m) => m.key === at);
    const over = look?.colour ? 'hover:bg-white/15' : 'hover:bg-[#26324f]';
    const small = `flex min-h-11 items-center gap-3 rounded-2xl px-3 text-left font-semibold ${look?.colour ? 'text-white' : 'text-[#c9d1e6]'} ${over}`;

    return (
        <div data-area={area} className="min-h-dvh lg:flex">
            <Head title={title} />
            <nav aria-label="Main menu" style={look?.colour ? { backgroundColor: ownColours(look.colour).deep } : undefined} className={`sticky top-0 z-10 hidden h-dvh shrink-0 flex-col gap-1.5 overflow-y-auto bg-ink p-3 text-white lg:flex ${closed ? 'w-[4.75rem]' : 'w-60'}`}>
                <div className={`mb-4 flex gap-3 p-1.5 ${look?.logo && !closed ? 'flex-col' : 'items-center'}`}>{look?.logo ? <OwnLogo logo={look.logo} className={closed ? 'size-10' : 'h-14 max-w-full self-start'} /> : <Logo />}{!closed && <span className="font-head text-lg leading-tight font-bold">{brand}</span>}</div>
                {menu.map((m) => (
                    <button key={m.key} type="button" data-area={m.area} aria-current={m.key === at ? 'page' : undefined} aria-label={m.label} title={closed ? m.label : undefined} onClick={() => open(m.key)} className={`relative flex min-h-12 items-center gap-3 rounded-2xl px-2 font-head text-lg font-semibold ${m.key === at ? 'bg-white text-ink' : `text-white ${over}`}`}>
                        <span className="vivid grid size-9 shrink-0 place-items-center rounded-xl text-white"><m.icon size={20} aria-hidden /></span>
                        {!closed && m.label}
                        {!!m.count && <span className={`grid h-6 min-w-6 place-items-center rounded-full bg-bad px-1.5 text-sm text-white ${closed ? 'absolute -top-0.5 -right-0.5' : 'ml-auto'}`}>{m.count}</span>}
                    </button>
                ))}
                <div className="mt-auto grid gap-1">
                    <Link href={elsewhere} className={small} aria-label={change}><ArrowLeftRight size={20} aria-hidden className="shrink-0" />{!closed && change}</Link>
                    {demo ? <button type="button" className={small} onClick={startAgain} aria-label="Start the test day again"><RotateCcw size={20} aria-hidden className="shrink-0" />{!closed && 'Start day again'}</button>
                        : <button type="button" className={small} onClick={signOut} aria-label="Sign out"><LogOut size={20} aria-hidden className="shrink-0" />{!closed && 'Sign out'}</button>}
                    <button type="button" className={small} onClick={toggleMenu} aria-expanded={!closed} aria-label={closed ? 'Open menu' : 'Close menu'}>{closed ? <PanelLeftOpen size={20} aria-hidden className="shrink-0" /> : <PanelLeftClose size={20} aria-hidden className="shrink-0" />}{!closed && 'Close menu'}</button>
                </div>
            </nav>

            <main ref={main} tabIndex={-1} className="mx-auto w-full max-w-[82rem] min-w-0 flex-1 px-4 pt-4 pb-44 outline-none lg:px-8 lg:pt-6 lg:pb-28">
                {look?.logo && <p className="mb-2.5 flex items-center gap-2.5 font-semibold lg:hidden"><OwnLogo logo={look.logo} className="h-9 max-w-28 !p-0" /><span className="min-w-0 break-words">{brand}</span></p>}
                <header className="mb-4 flex items-center gap-2.5">
                    <h1 className="min-w-0 flex-1 text-[1.65rem] lg:text-[2rem]"><span className="mb-0.5 block font-sans text-base font-normal text-mute">{place && <span className="max-lg:hidden">{place}, </span>}{under}</span>{title}</h1>
                    <Link href={elsewhere} aria-label={change} className="grid size-11 shrink-0 place-items-center rounded-full bg-[#f1f4fa] lg:hidden"><ArrowLeftRight size={21} aria-hidden /></Link>
                    <button type="button" aria-pressed={large} aria-label="Larger text" onClick={toggleText} className={`grid size-11 shrink-0 place-items-center rounded-full ${large ? 'bg-k text-white' : 'bg-[#f1f4fa]'}`}><ALargeSmall size={24} aria-hidden /></button>
                    <span role="img" aria-label={`Signed in as ${person}`} className="grid size-11 shrink-0 place-items-center rounded-full bg-ink font-head font-bold text-white">{person.replace('Dr ', '').split(' ').map((w) => w[0]).slice(0, 2).join('')}</span>
                </header>
                {children}
            </main>

            <dialog ref={more} aria-label="More menus" className="mx-auto mt-auto w-full max-w-lg rounded-t-3xl p-5 backdrop:bg-[#16203a80]">
                <div className="mb-3 flex items-center justify-between"><h2 className="text-2xl">More</h2><button type="button" aria-label="Close" onClick={() => more.current?.close()} className="grid size-11 place-items-center rounded-full bg-k-tint"><X size={22} /></button></div>
                <nav aria-label="More menus" className="grid gap-2">
                    {hidden.map((m) => <button key={m.key} type="button" data-area={m.area} aria-current={m.key === at ? 'page' : undefined} onClick={() => { more.current?.close(); open(m.key); }} className="flex min-h-14 items-center gap-3 rounded-2xl bg-k-tint px-3 text-left font-head text-lg font-bold"><span className="vivid grid size-9 shrink-0 place-items-center rounded-xl text-white"><m.icon size={20} aria-hidden /></span>{m.label}</button>)}
                </nav>
            </dialog>
            <nav aria-label="Main menu" className="fixed inset-x-0 bottom-0 z-20 flex border-t border-line bg-white pb-[env(safe-area-inset-bottom)] lg:hidden">
                {shown.map((m) => (
                    <button key={m.key} type="button" data-area={m.area} aria-current={m.key === at ? 'page' : undefined} onClick={() => open(m.key)} className="flex min-h-[4.25rem] min-w-0 flex-1 flex-col items-center justify-center gap-0.5 text-[0.95rem] font-semibold">
                        <span className={`relative grid h-8 w-12 place-items-center rounded-xl ${m.key === at ? 'bg-k text-white' : 'text-k'}`}><m.icon size={22} aria-hidden />{!!m.count && <span className="absolute -top-1 -right-1 grid h-5 min-w-5 place-items-center rounded-full bg-bad px-1 text-xs text-white">{m.count}</span>}</span>
                        <span className={m.key === at ? 'text-ink' : 'text-mute'}>{m.label}</span>
                    </button>
                ))}
                {hidden.length > 0 && (
                    <button type="button" aria-haspopup="dialog" onClick={() => more.current?.showModal()} className="flex min-h-[4.25rem] min-w-0 flex-1 flex-col items-center justify-center gap-0.5 text-[0.95rem] font-semibold">
                        <span className={`grid h-8 w-12 place-items-center rounded-xl ${inMore ? 'bg-k text-white' : 'text-mute'}`}><Ellipsis size={22} aria-hidden /></span><span className={inMore ? 'text-ink' : 'text-mute'}>More</span>
                    </button>
                )}
            </nav>
            <AskMe help={help} />
        </div>
    );
}

/** The welcome panel: what matters now, one sentence, one button, and the flower. */
export function Welcome({ title, text, action, flower }: { title: string; text: string; action?: { label: string; icon: LucideIcon; run: () => void }; flower: ReactNode }) {
    return (
        <section className="hero grid items-center gap-2 overflow-hidden rounded-[1.75rem] p-5 sm:grid-cols-[1fr_auto] sm:p-7 lg:rounded-[2.25rem] lg:px-10">
            <div>
                <h2 className="max-w-[16ch] text-[1.9rem] sm:text-[2.4rem] lg:text-[2.9rem]">{title}</h2>
                <p className="mt-2.5 max-w-[42ch] text-lg">{text}</p>
                {action && <Button icon={action.icon} onClick={action.run} className="mt-4 max-sm:w-full lg:min-h-14 lg:text-xl">{action.label}</Button>}
            </div>
            <div className="mx-auto w-56 sm:w-60 lg:w-72">{flower}</div>
        </section>
    );
}
