import { tones, type Tone } from '@bwm/design/tones';

// Only pages of the public website need these, so they are not in the first load of everybody.
const sheet = new CSSStyleSheet();
sheet.replaceSync((Object.keys(tones) as Tone[]).map((t) => `[data-tone="${t}"]{--back:${tones[t].back};--on:${tones[t].on}}`).join('\n'));
document.adoptedStyleSheets = [...document.adoptedStyleSheets, sheet];
