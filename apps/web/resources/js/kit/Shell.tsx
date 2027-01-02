import { say, t } from '@bwm/domain/words';
import { ownColours, type Area } from '@bwm/design';
import type { HelpAnswer } from '@bwm/domain/help';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ALargeSmall, ArrowLeftRight, ChevronDown, Ellipsis, LogOut, Megaphone, PanelLeftClose, PanelLeftOpen, RotateCcw, X, type LucideIcon } from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { startAgain } from '@/visit/store';
import { AskMe, type AskSide } from './AskMe';
import { cleanDesk } from './offline';
import { OwnLogo, type OwnLook } from './look';
import { Button } from './ui';

export interface MenuGroup<K extends string> { title: string; keys: K[] }
export interface MenuItem<K extends string> { key: K; label: string; icon: LucideIcon; area: Area; count?: number }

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

/** The list of the day leaves this computer too. What still waits to be sent stays, locked. */
export const signOut = (): void => { void cleanDesk().finally(() => router.post('/sign-out')); };

/** A short menu needs no groups. */
const LONG = 9;
const OPEN = 'bwm-menu-groups';
function openGroups(): string[] { try { return (localStorage.getItem(OPEN) ?? '').split('|').filter(Boolean); } catch { return []; } }

interface ShellProps<K extends string> { menu: MenuItem<K>[]; groups?: MenuGroup<K>[]; at: K; go: (key: K) => void; title: string; under: string; place?: string; person: string; help: HelpAnswer[]; /** Page where a person of HQ answers. */ askAt?: string; /** Whose own data the help may read. */ ask?: AskSide; /** Name of the centre: tenants see their own name, not ours. */ brand?: string; look?: OwnLook; /** The test screens have a made-up day that can start again. */ demo?: boolean; children: ReactNode }

/** One frame for every role: dark menu on a computer, white bar at the thumb on a phone. */
export function Shell<K extends string>({ menu, groups, at, go, title, under, place, person, help, askAt, ask, brand = t`Black and White Medicals`, look, demo = false, children }: ShellProps<K>) {
    const [closed, toggleMenu] = useChoice('bwm-menu-closed');
    const [large, toggleText] = useChoice('bwm-large-text');
    const area = menu.find((m) => m.key === at)?.area ?? 'day';
    const main = useRef<HTMLElement>(null);
    const [elsewhere, change] = demo ? ['/demo', t`Change role`] : ['/start', t`Change place`];

    useEffect(() => { document.documentElement.dataset.text = large ? 'large' : 'normal'; }, [large]);

    const open = (key: K) => { go(key); window.scrollTo(0, 0); main.current?.focus({ preventScroll: true }); };
    const more = useRef<HTMLDialogElement>(null);
    const sharing = !demo && usePage<{ sharing?: boolean }>().props.sharing === true && !window.location.pathname.startsWith('/agent');
    /** So the page of the posts knows the way back to the work. */
    const share = () => { try { sessionStorage.setItem('bwm-back', JSON.stringify({ path: window.location.pathname, name: place ?? brand })); } catch { /* storage is blocked: Change place leads back too */ } };
    // A thumb needs room: with more than five menus the last ones go behind More.
    const shown = menu.length > 5 ? menu.slice(0, 4) : menu;
    const hidden = menu.slice(shown.length);
    // The phone keeps the order of the day. A computer and the page More show the groups.
    const loose = menu.filter((m) => !groups?.some((g) => g.keys.includes(m.key))).map((m) => m.key);
    const parts = (of: MenuItem<K>[]) => (groups && menu.length > LONG ? [...groups, { title: '', keys: loose }].map((g) => ({ title: g.title, items: g.keys.flatMap((k) => of.filter((m) => m.key === k)) })).filter((g) => g.items.length > 0) : [{ title: '', items: of }]);
    const wide = parts(menu);
    const here = wide.find((g) => g.items.some((m) => m.key === at))?.title ?? '';
    const [opened, setOpened] = useState<string[]>(() => [...new Set([...openGroups(), here, wide[0]?.title ?? ''])]);
    const turn = (title: string) => { const next = opened.includes(title) ? opened.filter((o) => o !== title) : [...opened, title]; setOpened(next); try { localStorage.setItem(OPEN, next.join('|')); } catch { /* storage is blocked: the choice lasts for this page */ } };
    const inMore = hidden.some((m) => m.key === at);
    const over = look?.colour ? 'hover:bg-white/15' : 'hover:bg-[#26324f]';
    const small = `flex min-h-11 items-center gap-3 rounded-2xl px-3 text-left font-semibold ${look?.colour ? 'text-white' : 'text-[#c9d1e6]'} ${over}`;

    return (
        <div data-area={area} className="min-h-dvh lg:flex">
            <Head title={title} />
            <a href="#page" onClick={(e) => { e.preventDefault(); main.current?.focus(); }} className="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:!rounded-2xl focus:bg-white focus:px-5 focus:py-3 focus:font-head focus:text-lg focus:font-bold focus:shadow-xl">{t`Skip the menu`}</a>
            <nav aria-label={t`Main menu`} style={look?.colour ? { backgroundColor: ownColours(look.colour).deep } : undefined} className={`sticky top-0 z-10 hidden print:!hidden h-dvh shrink-0 flex-col gap-1 overflow-y-auto slim-scroll bg-ink p-3 text-white lg:flex ${closed ? 'w-[4.75rem]' : 'w-60'}`}>
                <div className={`mb-2 flex gap-3 p-1.5 ${look?.logo && !closed ? 'flex-col' : 'items-center'}`}>{look?.logo ? <OwnLogo logo={look.logo} className={closed ? 'size-10' : 'h-14 max-w-full self-start'} /> : <Logo />}{!closed && <span className="font-head text-lg leading-tight font-bold">{brand}</span>}</div>
                {wide.map((g) => {
                    const count = g.items.reduce((n, m) => n + (m.count ?? 0), 0);
                    const on = closed || g.title === '' || opened.includes(g.title);
                    return (
                        <div key={g.title} className="grid shrink-0 gap-0.5">
                            {g.title !== '' && !closed && <button type="button" aria-expanded={on} onClick={() => turn(g.title)} className={`flex min-h-11 items-center gap-2 rounded-2xl px-2.5 text-left font-semibold ${look?.colour ? 'text-white' : 'text-[#c9d1e6]'} ${over}`}>{g.title}{!on && count > 0 && <span className="grid h-6 min-w-6 place-items-center rounded-full bg-bad px-1.5 text-sm text-white">{count}</span>}<ChevronDown size={18} aria-hidden className={`ml-auto shrink-0 ${on ? '' : '-rotate-90'}`} /></button>}
                            {on && g.items.map((m) => (
                                <button key={m.key} type="button" data-area={m.area} aria-current={m.key === at ? 'page' : undefined} aria-label={say(m.label)} title={closed ? say(m.label) : undefined} onClick={() => open(m.key)} className={`relative flex min-h-11 w-full items-center text-left gap-3 rounded-2xl px-2 font-head text-lg font-semibold ${m.key === at ? 'bg-white text-ink' : `text-white ${over}`}`}>
                                    <span className="vivid grid size-9 shrink-0 place-items-center rounded-xl text-white"><m.icon size={20} aria-hidden /></span>
                                    {!closed && <span className="min-w-0 leading-tight">{say(m.label)}</span>}
                                    {!!m.count && <span className={`grid h-6 min-w-6 place-items-center rounded-full bg-bad px-1.5 text-sm text-white ${closed ? 'absolute -top-0.5 -right-0.5' : 'ml-auto'}`}>{m.count}</span>}
                                </button>
                            ))}
                        </div>
                    );
                })}
                <div className="mt-auto grid shrink-0 gap-0.5 pt-2">
                    {sharing && <Link href="/agent/library" onClick={share} style={{ background: '#ffc53a', color: '#16203a' }} className="flex min-h-11 items-center gap-3 rounded-2xl px-3 text-left font-semibold" aria-label={t`Share and earn`}><Megaphone size={20} aria-hidden className="shrink-0" />{!closed && t`Share and earn`}</Link>}
                    <Link href={elsewhere} className={small} aria-label={change}><ArrowLeftRight size={20} aria-hidden className="shrink-0" />{!closed && change}</Link>
                    {demo ? <button type="button" className={small} onClick={startAgain} aria-label={t`Start the test day again`}><RotateCcw size={20} aria-hidden className="shrink-0" />{!closed && t`Start day again`}</button>
                        : <button type="button" className={small} onClick={signOut} aria-label={t`Sign out`}><LogOut size={20} aria-hidden className="shrink-0" />{!closed && t`Sign out`}</button>}
                    <button type="button" className={small} onClick={toggleMenu} aria-expanded={!closed} aria-label={closed ? t`Open menu` : t`Close menu`}>{closed ? <PanelLeftOpen size={20} aria-hidden className="shrink-0" /> : <PanelLeftClose size={20} aria-hidden className="shrink-0" />}{!closed && t`Close menu`}</button>
                </div>
            </nav>

            <main ref={main} id="page" tabIndex={-1} className="mx-auto w-full max-w-[82rem] min-w-0 flex-1 px-4 pt-4 pb-44 print:p-0 outline-none lg:px-8 lg:pt-6 lg:pb-28">
                {look?.logo && <p className="mb-2.5 flex items-center gap-2.5 font-semibold lg:hidden"><OwnLogo logo={look.logo} className="h-9 max-w-28 !p-0" /><span className="min-w-0 break-words">{brand}</span></p>}
                <header className="mb-4 flex items-center gap-2.5 print:hidden">
                    <h1 className="min-w-0 flex-1 text-[1.65rem] lg:text-[2rem]"><span className="mb-0.5 block font-sans text-base font-normal text-mute">{place && <span className="max-lg:hidden">{place}, </span>}{under}</span>{title}</h1>
                    <Link href={elsewhere} aria-label={change} className="grid size-11 shrink-0 place-items-center rounded-full bg-[#f1f4fa] lg:hidden"><ArrowLeftRight size={21} aria-hidden /></Link>
                    <button type="button" aria-pressed={large} aria-label={t`Larger text`} onClick={toggleText} className={`grid size-11 shrink-0 place-items-center rounded-full ${large ? 'bg-k text-white' : 'bg-[#f1f4fa]'}`}><ALargeSmall size={24} aria-hidden /></button>
                    <span role="img" aria-label={t`Signed in as ${person}`} className="grid size-11 shrink-0 place-items-center rounded-full bg-ink font-head font-bold text-white">{person.replace('Dr ', '').split(' ').map((w) => w[0]).slice(0, 2).join('')}</span>
                </header>
                {children}
            </main>

            <dialog ref={more} aria-label={t`More menus`} className="mx-auto mt-auto w-full max-w-lg rounded-t-3xl p-5 backdrop:bg-[#16203a80]">
                <div className="mb-3 flex items-center justify-between"><h2 className="text-2xl">{t`More`}</h2><button type="button" aria-label={t`Close`} onClick={() => more.current?.close()} className="grid size-11 place-items-center rounded-full bg-k-tint"><X size={22} /></button></div>
                <nav aria-label={t`More menus`} className="grid gap-2">
                    {parts(hidden).map((g) => <div key={g.title} className="grid gap-2">{g.title !== '' && <h3 className="mt-2 text-lg">{g.title}</h3>}{g.items.map((m) => <button key={m.key} type="button" data-area={m.area} aria-current={m.key === at ? 'page' : undefined} onClick={() => { more.current?.close(); open(m.key); }} className="flex min-h-14 items-center gap-3 rounded-2xl bg-k-tint px-3 text-left font-head text-lg font-bold"><span className="vivid grid size-9 shrink-0 place-items-center rounded-xl text-white"><m.icon size={20} aria-hidden /></span>{say(m.label)}</button>)}</div>)}
                    {sharing && <Link href="/agent/library" onClick={() => { more.current?.close(); share(); }} style={{ background: '#ffc53a', color: '#16203a' }} className="flex min-h-14 items-center gap-3 rounded-2xl  px-4 font-head text-lg font-bold\"><Megaphone size={22} aria-hidden />{t`Share and earn`}</Link>}
                </nav>
            </dialog>
            <nav aria-label={t`Main menu`} className="fixed inset-x-0 bottom-0 z-20 flex print:hidden border-t border-line bg-white pb-[env(safe-area-inset-bottom)] lg:hidden">
                {shown.map((m) => (
                    <button key={m.key} type="button" data-area={m.area} aria-current={m.key === at ? 'page' : undefined} onClick={() => open(m.key)} className="flex min-h-[4.25rem] min-w-0 flex-1 flex-col items-center justify-center gap-0.5 text-[0.95rem] font-semibold">
                        <span className={`relative grid h-8 w-12 place-items-center rounded-xl ${m.key === at ? 'bg-k text-white' : 'text-k'}`}><m.icon size={22} aria-hidden />{!!m.count && <span className="absolute -top-1 -right-1 grid h-5 min-w-5 place-items-center rounded-full bg-bad px-1 text-xs text-white">{m.count}</span>}</span>
                        <span className={m.key === at ? 'text-ink' : 'text-mute'}>{say(m.label)}</span>
                    </button>
                ))}
                {sharing && menu.length < 5 && <Link href="/agent/library" onClick={share} className="flex min-h-[4.25rem] min-w-0 flex-1 flex-col items-center justify-center gap-0.5 text-[0.95rem] font-semibold"><span style={{ background: '#ffc53a', color: '#16203a' }} className="grid h-8 w-12 place-items-center rounded-xl \"><Megaphone size={22} aria-hidden /></span><span className="text-mute">{t`Share`}</span></Link>}
                {hidden.length > 0 && (
                    <button type="button" aria-haspopup="dialog" onClick={() => more.current?.showModal()} className="flex min-h-[4.25rem] min-w-0 flex-1 flex-col items-center justify-center gap-0.5 text-[0.95rem] font-semibold">
                        <span className={`grid h-8 w-12 place-items-center rounded-xl ${inMore ? 'bg-k text-white' : 'text-mute'}`}><Ellipsis size={22} aria-hidden /></span><span className={inMore ? 'text-ink' : 'text-mute'}>{t`More`}</span>
                    </button>
                )}
            </nav>
            <div className="print:hidden"><AskMe help={help} askAt={askAt} side={ask} menu={menu} go={(k) => go(k as K)} /></div>
        </div>
    );
}

/** The welcome panel: what matters now, one sentence, one button, and the flower. */
export function Welcome({ title, text, action, flower }: { title: string; text: string; action?: { label: string; icon: LucideIcon; run: () => void }; flower: ReactNode }) {
    return (
        <section className="hero grid grid-cols-[minmax(0,1fr)] items-center gap-2 overflow-hidden rounded-[1.75rem] p-5 sm:grid-cols-[1fr_auto] sm:p-7 lg:rounded-[2.25rem] lg:px-10">
            <div className="min-w-0">
                <h2 className="max-w-[16ch] break-words text-[1.9rem] sm:text-[2.4rem] lg:text-[2.9rem]">{title}</h2>
                <p className="mt-2.5 max-w-[42ch] text-lg">{text}</p>
                {action && <Button icon={action.icon} onClick={action.run} className="mt-4 max-sm:w-full lg:min-h-14 lg:text-xl">{action.label}</Button>}
            </div>
            <div className="mx-auto w-56 max-w-full sm:w-60 lg:w-72">{flower}</div>
        </section>
    );
}
