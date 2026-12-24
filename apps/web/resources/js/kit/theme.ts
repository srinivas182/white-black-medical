import { areas, ink, status, type Area } from '@bwm/design';

/** The two softer colours that finish each welcome panel, so no page is one flat colour. */
const mix: Record<Area, [string, string]> = {
    day: ['#ffe6d8', '#eae6ff'],
    centres: ['#f3eaff', '#ffe9da'],
    store: ['#ffe3ee', '#ece6ff'],
    money: ['#def0ff', '#fff0cf'],
    support: ['#efe6ff', '#dff1ff'],
    control: ['#ffe3f0', '#ffeeda'],
    setup: ['#e4e9ff', '#ffe6f0'],
};

const block = (a: Area) =>
    `--k:${areas[a].base};--k-light:${areas[a].light};--k-tint:${areas[a].tint};--k-ink:${areas[a].ink};--mix-a:${mix[a][0]};--mix-b:${mix[a][1]}`;

/** Writes the shared design tokens once as CSS variables. Safe under a strict content policy. */
export function applyTheme(): void {
    const sheet = new CSSStyleSheet();
    const names = Object.keys(areas) as Area[];
    sheet.replaceSync(
        [
            `:root{--ink:${ink.text};--mute:${ink.mute};--line:${ink.line};--good:${status.good};--warn:${status.warn};--bad:${status.bad};${block('centres')}}`,
            ...names.map((a) => `[data-area="${a}"]{${block(a)}}`),
        ].join('\n'),
    );
    document.adoptedStyleSheets = [...document.adoptedStyleSheets, sheet];
}
