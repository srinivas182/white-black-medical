/**
 * Design tokens shared by the website and the three phone apps.
 * Plain values only: no DOM and no React, so React Native can use them too.
 */

export type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';

export interface AreaColour {
    /** Buttons and the selected menu. White text on it passes 4.5:1. */
    base: string;
    /** Lighter end of a petal or icon. */
    light: string;
    /** Pale background. */
    tint: string;
    /** Dark text on the tint. */
    ink: string;
}

/** One colour per area, the same for every role. */
export const areas: Record<Area, AreaColour> = {
    day: { base: '#8f6000', light: '#f0b429', tint: '#fff2d1', ink: '#6b4800' },
    centres: { base: '#3d55e0', light: '#6f86ff', tint: '#e8ecff', ink: '#26369e' },
    store: { base: '#bd480a', light: '#ff9550', tint: '#ffeddf', ink: '#8c3a08' },
    money: { base: '#0b7450', light: '#38c08d', tint: '#dcf6ea', ink: '#07563a' },
    support: { base: '#c02a72', light: '#f673b0', tint: '#ffe6f1', ink: '#8a1f55' },
    control: { base: '#7a4bd1', light: '#a57ff0', tint: '#efe7ff', ink: '#4f2b97' },
    setup: { base: '#077189', light: '#3dbcd8', tint: '#dcf4fa', ink: '#06566b' },
};

export const ink = { text: '#16203a', mute: '#56607a', line: '#dfe4ee', surface: '#ffffff', menu: '#16203a' } as const;

/** Status colours are never used as a chart series. They always come with an icon and a word. */
export const status = { good: '#0a7550', warn: '#ffbf2f', bad: '#c81c37' } as const;

/**
 * Chart series colours, in fixed order. Checked for colour blindness
 * (worst neighbouring pair 8.4, target 8) and for 3:1 contrast on white.
 * A fifth series becomes "Other" or a second chart.
 */
export const chart = ['#3d55e0', '#e0640f', '#0a8fb0', '#d63a86'] as const;

/**
 * Colours that a hospital can choose for sorting patients. They mean nothing by themselves: name, order and minutes come from the hospital.
 * They never stand alone, a number and a word are always beside them.
 */
export type SortColour = 'red' | 'orange' | 'yellow' | 'green' | 'blue' | 'black';
export const sortColours: Record<SortColour, { back: string; text: string }> = {
    red: { back: '#c81c37', text: '#ffffff' },
    orange: { back: '#ff9a3d', text: ink.text },
    yellow: { back: '#ffd93b', text: ink.text },
    green: { back: '#4fbf7d', text: ink.text },
    blue: { back: '#3d55e0', text: '#ffffff' },
    black: { back: ink.menu, text: '#ffffff' },
};

/** Full-colour parts of the public website. HQ chooses one by name. Text on the back passes 4.5:1, checked in the tests. */
export type Tone = 'sun' | 'indigo' | 'green' | 'pink' | 'purple' | 'orange' | 'teal' | 'night' | 'white' | 'rose';
export const tones: Record<Tone, { title: string; back: string; on: string }> = {
    sun: { title: 'Yellow', back: '#ffc53a', on: ink.text },
    indigo: { title: 'Blue', back: areas.centres.base, on: '#ffffff' },
    green: { title: 'Green', back: areas.money.base, on: '#ffffff' },
    pink: { title: 'Pink', back: areas.support.base, on: '#ffffff' },
    purple: { title: 'Purple', back: areas.control.base, on: '#ffffff' },
    orange: { title: 'Orange', back: areas.store.base, on: '#ffffff' },
    teal: { title: 'Sea green', back: areas.setup.base, on: '#ffffff' },
    night: { title: 'Dark blue', back: ink.menu, on: '#ffffff' },
    white: { title: 'White', back: '#ffffff', on: ink.text },
    rose: { title: 'Light pink', back: areas.support.tint, on: ink.text },
};

export const touchTarget = 44;

function channel(value: number): number {
    const v = value / 255;
    return v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
}

function luminance(hex: string): number {
    const n = Number.parseInt(hex.slice(1), 16);
    return 0.2126 * channel((n >> 16) & 255) + 0.7152 * channel((n >> 8) & 255) + 0.0722 * channel(n & 255);
}

/** WCAG contrast between two hex colours. */
export function contrast(a: string, b: string): number {
    const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x) as [number, number];
    return (hi + 0.05) / (lo + 0.05);
}

/** WCAG AA for normal text. The server checks the same number before it saves a colour. */
export const readable = 4.5;

function mixed(a: string, b: string, part: number): string {
    const [x, y] = [Number.parseInt(a.slice(1), 16), Number.parseInt(b.slice(1), 16)];
    const at = (shift: number) => Math.round(((x >> shift) & 255) * (1 - part) + ((y >> shift) & 255) * part);
    return `#${((at(16) << 16) | (at(8) << 8) | at(0)).toString(16).padStart(6, '0')}`;
}

/** The same colour, only as much darker as needed to reach the contrast. */
function darkened(colour: string, against: string, wanted: number): string {
    let now = colour;
    for (let part = 0.02; contrast(now, against) < wanted && part <= 1; part += 0.02) now = mixed(colour, '#000000', part);
    return now;
}

/** A colour of a centre on which white words can be read. Unchanged when it is dark enough already. */
export const readableColour = (colour: string): string => darkened(colour.toLowerCase(), '#ffffff', readable);

export interface OwnColours extends AreaColour {
    /** Background of the menu, with white text on it. */
    deep: string;
    /** Softer end of the welcome panel. */
    soft: string;
}

/** Everything a page needs, made from the one colour that a centre chose. */
export function ownColours(colour: string): OwnColours {
    const base = readableColour(colour);
    let tint = mixed(base, '#ffffff', 0.88);
    for (let part = 0.89; contrast(ink.mute, tint) < readable && part <= 1; part += 0.01) tint = mixed(base, '#ffffff', part);
    return { base, light: mixed(base, '#ffffff', 0.4), tint, ink: darkened(base, tint, 7), deep: darkened(base, '#ffffff', 9), soft: mixed(tint, '#fff3e0', 0.7) };
}
