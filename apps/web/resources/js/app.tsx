import { setLand } from '@bwm/domain/place';
import { forgetHeard, hush, speak, spoken } from '@bwm/domain/words';
import { createInertiaApp, router } from '@inertiajs/react';
import type { ComponentType } from 'react';
import { createRoot } from 'react-dom/client';
import { applyTheme } from './kit/theme';

applyTheme();

/** Papers have no menu and no bar, so the sign for practice lies over the whole page. */
const mark = (props: Record<string, unknown>) => document.body.classList.toggle('practising', props.practising === true);
router.on('navigate', (e) => { mark(e.detail.page.props); });

/** A new page has a new heading. Somebody who hears the page hears it too, and goes on from there with the keyboard. */
let path = window.location.pathname;
router.on('navigate', (e) => {
    const next = e.detail.page.url.split(/[?#]/)[0] ?? '';
    if (next === path) return;
    path = next;
    requestAnimationFrame(() => {
        if (document.activeElement && document.activeElement !== document.body && document.activeElement.isConnected) return;
        const heading = document.querySelector<HTMLElement>('main h1');
        if (heading) { heading.tabIndex = -1; heading.focus({ preventScroll: true }); }
    });
});

const pages = import.meta.glob<{ default: ComponentType }>('./pages/**/*.tsx');

let version = '';
/** The texts are here before the page is drawn, so nobody sees it jump from one language to another. */
async function learn(props: Record<string, unknown> | undefined): Promise<void> {
    const all = props?.words as { lang?: string; version: string; page: string } | null | undefined;
    // The page of the website has texts of its own under this name.
    const words = typeof all?.lang === 'string' ? { ...all, lang: all.lang } : null;
    hush(!words);
    if (words) forgetHeard();
    if (words && words.lang !== 'en' && (words.version !== version || spoken() !== words.lang)) {
        try {
            const answer = await fetch(`/words/${words.lang}?v=${words.version}`);
            if (!answer.ok) throw new Error(String(answer.status));
            speak(words.lang, ((await answer.json()) as { texts: Record<string, string> }).texts);
            version = words.version;
        } catch { speak('en', {}); version = ''; /* English is better than an empty page. */ }
    } else if (words?.lang === 'en') { speak('en', {}); version = ''; }
    document.documentElement.lang = words?.page ?? 'en';
}

void createInertiaApp({
    title: (title) => (title ? `${title}, Black and White Medicals` : 'Black and White Medicals'),
    resolve: async (name, page) => {
        // Money, days and numbers in the way of this country, before anything is drawn.
        setLand(page?.props.land as string | undefined);
        const load = pages[`./pages/${name}.tsx`];
        if (!load) throw new Error(`Page ${name} does not exist.`);
        const [found] = await Promise.all([load(), learn(page?.props)]);
        return found.default;
    },
    setup({ el, App, props }) {
        if (el) createRoot(el).render(<App {...props} />);
    },
    progress: { includeCSS: false },
});
