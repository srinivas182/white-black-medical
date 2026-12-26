import { createInertiaApp, router } from '@inertiajs/react';
import type { ComponentType } from 'react';
import { createRoot } from 'react-dom/client';
import { applyTheme } from './kit/theme';

applyTheme();

/** Papers have no menu and no bar, so the sign for practice lies over the whole page. */
const mark = (props: Record<string, unknown>) => document.body.classList.toggle('practising', props.practising === true);
router.on('navigate', (e) => { mark(e.detail.page.props); });

const pages = import.meta.glob<{ default: ComponentType }>('./pages/**/*.tsx');

void createInertiaApp({
    title: (title) => (title ? `${title}, Black and White Medicals` : 'Black and White Medicals'),
    resolve: async (name) => {
        const load = pages[`./pages/${name}.tsx`];
        if (!load) throw new Error(`Page ${name} does not exist.`);
        return (await load()).default;
    },
    setup({ el, App, props }) {
        if (el) createRoot(el).render(<App {...props} />);
    },
    progress: { includeCSS: false },
});
