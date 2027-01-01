import { areas, ink, status, tones, type Area, type Tone } from '@bwm/design';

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

/** One colour mixed into another, as #rrggbb. */
const blend = (a: string, b: string, part: number): string => `#${[1, 3, 5].map((i) => Math.round(parseInt(a.slice(i, i + 2), 16) * part + parseInt(b.slice(i, i + 2), 16) * (1 - part)).toString(16).padStart(2, '0')).join('')}`;
/** The page for the night: the same colours, only as a dark wash, and light words on it. Checked for contrast in tests/e2e/night-shift.spec.ts. */
const card = '#151c31';
const nightBlock = (a: Area) => { const wash = blend(areas[a].base, card, 0.24); return `--k-tint:${wash};--k-ink:${blend(areas[a].light, '#ffffff', 0.45)};--mix-a:${wash};--mix-b:${blend(areas[a].base, card, 0.12)}`; };

/** Writes the shared design tokens once as CSS variables. Safe under a strict content policy. */
export function applyTheme(): void {
    const sheet = new CSSStyleSheet();
    const names = Object.keys(areas) as Area[];
    sheet.replaceSync(
        [
            `:root{--ink:${ink.text};--mute:${ink.mute};--line:${ink.line};--good:${status.good};--warn:${status.warn};--bad:${status.bad};${block('centres')}}`,
            ...names.map((a) => `[data-area="${a}"]{${block(a)}}`),
            ...(Object.keys(tones) as Tone[]).map((t) => `[data-tone="${t}"]{--back:${tones[t].back};--on:${tones[t].on}}`),
            `@media screen{html[data-look="night"]{color-scheme:dark;--ink:#e9edf7;--mute:#aeb8d0;--line:#3b4767;--card:${card};${nightBlock('centres')}}`,
            ...names.map((a) => `html[data-look="night"] [data-area="${a}"]{${nightBlock(a)};--k-text:${blend(areas[a].light, '#ffffff', 0.75)}}`),
            '}',
        ].join('\n'),
    );
    document.adoptedStyleSheets = [...document.adoptedStyleSheets, sheet];
}
