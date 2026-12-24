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
