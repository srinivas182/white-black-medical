import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';

/** Finds text or buttons that stick out of the screen, and controls that are too small for a thumb. */
async function fits(page: Page) {
    const problems = await page.evaluate((width) => {
        const out: string[] = [];
        if (document.documentElement.scrollWidth > width) out.push(`page is ${document.documentElement.scrollWidth}px wide`);
        for (const el of document.querySelectorAll<HTMLElement>('main button, main a, main input, main select, nav button, nav a')) {
            const r = el.getBoundingClientRect();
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

async function usable(page: Page) {
    const result = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(result.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target).join(' | ')}`)).toEqual([]);
}

const menu = (page: Page, name: string) => page.getByRole('navigation').getByRole('button', { name }).filter({ visible: true }).click();

/** The message must also be on the screen, not hidden above the button that was tapped. */
const message = (page: Page, role: 'alert' | 'status') => page.getByRole(role).filter({ hasText: /\S/ });

test('one visit from booking to payment, across four roles', async ({ page }) => {
    await page.goto('/demo/patient');
    await page.getByRole('button', { name: 'Book a visit' }).click();
    await page.getByRole('button', { name: 'Next' }).click();
    await page.getByRole('button', { name: 'Next' }).click();
    await expect(message(page, 'alert')).toContainText('Choose a time');
    await page.getByRole('button', { name: '10:40' }).click();
    await page.getByRole('button', { name: 'Next' }).click();
    await page.getByRole('button', { name: 'Book this visit' }).click();
    await expect(message(page, 'alert')).toContainText('Write in a few words');
    await page.getByLabel('Why do you want to see the doctor?').fill('Cough for five days');
    await page.getByRole('button', { name: 'Book this visit' }).click();
    await expect(message(page, 'status')).toContainText('Your visit is booked');

    await page.goto('/demo/reception');
    await page.getByRole('button', { name: 'Check in Lerato Khumalo' }).filter({ visible: true }).click();
    await expect(message(page, 'status')).toContainText('Lerato Khumalo is checked in');

    await page.goto('/demo/nurse');
    await page.getByRole('button', { name: 'Start checks for Lerato Khumalo' }).click();
    await page.getByLabel('Blood pressure, upper').fill('1290');
    await page.getByLabel('Blood pressure, lower').fill('83');
    await page.getByLabel('Pulse').fill('74');
    await page.getByLabel('Temperature').fill('36,8');
    await page.getByLabel('Oxygen').fill('98');
    await page.getByRole('button', { name: 'Save and send to the doctor' }).click();
    await expect(message(page, 'alert')).toContainText('1290');
    await page.getByLabel('Blood pressure, upper').fill('129');
    await page.getByRole('button', { name: 'Save and send to the doctor' }).click();
    await expect(message(page, 'status')).toContainText('Lerato Khumalo is ready');

    await page.goto('/demo/doctor');
    await page.getByRole('button', { name: 'Open the visit of Lerato Khumalo' }).filter({ visible: true }).click();
    await expect(page.getByText('Allergies: Penicillin')).toBeVisible();
    await page.getByRole('button', { name: 'Finish the visit' }).click();
    await expect(message(page, 'alert')).toContainText('Write what you found');
    await expect(message(page, 'alert')).toBeInViewport({ ratio: 0.9 });
    await page.getByLabel('What did you find?').fill('Chest is clear. Common cold.');
    await page.getByRole('button', { name: 'Finish the visit' }).click();
    await expect(message(page, 'status')).toContainText('Visit finished');

    await page.goto('/demo/patient');
    await page.getByRole('button', { name: 'Pay now' }).click();
    await expect(page.getByText('Paid to Sunrise Medical Centre')).toBeVisible();
    await page.getByRole('button', { name: /Bank transfer/ }).click();
    await page.getByRole('button', { name: 'Pay R520' }).click();
    await expect(message(page, 'status')).toContainText('Payment received');
    await menu(page, 'Records');
    await expect(page.getByText('Chest is clear. Common cold.')).toBeVisible();
});

const screens: Record<string, string[]> = {
    patient: ['Home', 'Book', 'Records', 'Pay'],
    reception: ['My day', 'Book', 'Diary', 'Money'],
    nurse: ['My day', 'Checks'],
    doctor: ['My day', 'Visit'],
    owner: ['My day', 'Money', 'People'],
};

for (const [role, menus] of Object.entries(screens)) {
    test(`${role}: every screen fits, is readable, and works with large text`, async ({ page }) => {
        const errors: string[] = [];
        page.on('console', (m) => m.type() === 'error' && errors.push(m.text()));
        page.on('pageerror', (e) => errors.push(e.message));
        await page.goto(`/demo/${role}`);
        for (const name of menus) {
            await menu(page, name);
            await fits(page);
            await usable(page);
        }
        await page.getByRole('button', { name: 'Larger text' }).click();
        for (const name of menus) {
            await menu(page, name);
            await fits(page);
        }
        expect(errors).toEqual([]);
    });
}

test('start and design parts fit and are readable', async ({ page }) => {
    for (const path of ['/demo', '/demo/kit']) {
        await page.goto(path);
        await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
        await fits(page);
        await usable(page);
    }
});

test('a chart can be read with the keyboard and as a table', async ({ page }) => {
    await page.goto('/demo/owner');
    await page.getByRole('img', { name: /Average wait per day/ }).focus();
    await page.keyboard.press('ArrowRight');
    await expect(page.locator('[aria-live=polite]').filter({ hasText: 'Mon' })).toContainText('31 min');
    await page.getByRole('button', { name: 'Average wait: show table' }).click();
    await expect(page.getByRole('cell', { name: '16 min' })).toBeVisible();
});
