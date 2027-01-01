import AxeBuilder from '@axe-core/playwright';
import { expect, type Page } from '@playwright/test';

/** Finds text or buttons that stick out of the screen, and controls that are too small for a thumb. */
export async function fits(page: Page) {
    const problems = await page.evaluate((width) => {
        const out: string[] = [];
        if (document.documentElement.scrollWidth > width) out.push(`page is ${document.documentElement.scrollWidth}px wide`);
        for (const el of document.querySelectorAll<HTMLElement>('main button, main a, main input, main select, nav button, nav a')) {
            // A tick box is as big as its label: a tap anywhere on the row counts.
            // A small picture of another page. Nobody can tap in it.
            if (el.closest('[inert]')) continue;
            const r = (['checkbox', 'radio'].includes((el as HTMLInputElement).type) ? (el.closest('label') ?? el) : el).getBoundingClientRect();
            if (r.width === 0) continue;
            const name = (el.getAttribute('aria-label') ?? el.innerText).slice(0, 40);
            if (r.height < 43.5 || r.width < 43.5) out.push(`${name}: ${Math.round(r.width)}x${Math.round(r.height)}`);
            if (r.right > width + 1 || r.left < -1) out.push(`${name}: outside the screen`);
        }
        for (const t of document.querySelectorAll<HTMLElement>('main table')) {
            const box = t.parentElement!;
            const inner = box.getBoundingClientRect().right - parseFloat(getComputedStyle(box).paddingRight);
            if (t.getBoundingClientRect().right > inner + 1) out.push(`a table is ${Math.round(t.getBoundingClientRect().right - inner)}px too wide`);
        }
        return out;
    }, page.viewportSize()!.width);
    expect(problems).toEqual([]);
}

export async function usable(page: Page) {
    const result = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(result.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target).join(' | ')}`)).toEqual([]);
}
