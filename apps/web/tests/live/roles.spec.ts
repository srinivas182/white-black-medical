import { expect, test, type Page } from '@playwright/test';
import book from '../../../../packages/domain/demo-people.json' with { type: 'json' };
import { fits } from '../e2e/checks';

const robot = process.env.ROBOT ?? '';

async function enter(page: Page, phone: string) {
    await page.goto('/sign-in');
    await page.getByLabel('Phone number').fill(phone);
    await page.getByRole('button', { name: 'Use a code' }).click();
    await page.getByLabel('Code', { exact: true }).fill(robot);
    await page.getByRole('button', { name: 'Sign in' }).click();
    await page.waitForURL((u) => u.pathname !== '/sign-in');
}

/** On a test system the code of the team stands for the app too, so nobody is asked again after the sign-in. */
async function secondStep(page: Page) {
    if (!new URL(page.url()).pathname.startsWith('/second-step')) return;
    await page.getByLabel('Code', { exact: true }).fill(robot);
    await page.getByRole('button', { name: 'Continue' }).click();
    await page.waitForURL((u) => !u.pathname.startsWith('/second-step'));
}

for (const p of book.people) {
    test(`${p.end} ${p.role} (${p.name}) signs in and opens each page of the menu`, async ({ page }) => {
        const wrong: string[] = [];
        page.on('pageerror', (e) => wrong.push(`${new URL(page.url()).pathname}: ${e.message}`));
        page.on('response', (r) => { if (r.status() >= 500 || (r.status() === 404 && r.request().resourceType() === 'document')) wrong.push(`${r.status()} ${new URL(r.url()).pathname}`); });
        await enter(page, `${book.robot}${p.end}`);

        if (p.place === 'patients' || p.role === 'driver') {
            await expect(page).toHaveURL(/\/me(\/door)?$/);
            // Who has shared papers types the birth date first.
            if (page.url().endsWith('/door')) {
                await page.getByLabel(/birth date/i).fill((p as { born?: string }).born ?? '');
                await page.getByRole('button', { name: 'Open', exact: true }).click();
                await expect(page).toHaveURL(/\/me$/);
            }
        } else {
            const place = p.place === 'hq' ? /^HQ/ : p.role === 'agent' ? /Agents/ : p.place === 'outside' ? /./ : new RegExp(`^${book.places[p.place as 'centre']} Robot`);
            const door = page.locator('main').getByRole('button', { name: place }).first();
            await door.click();
            // Once in December a first tap changed nothing, on a slow line too. A person taps again. We do so as well, and say it.
            await page.waitForURL((u) => u.pathname !== '/start', { timeout: 15_000 }).catch(async () => { console.log(`  ${p.end}: the first tap changed nothing`); await door.click(); await page.waitForURL((u) => u.pathname !== '/start', { timeout: 30_000 }); });
            await secondStep(page);
            if (new URL(page.url()).pathname === '/start') { await door.click(); await page.waitForURL((u) => u.pathname !== '/start'); }
        }

        // Each page of the menu, one after another. The heads of the groups are no pages.
        const groups = (await page.locator('nav button[aria-expanded]').allInnerTexts()).map((n) => n.trim());
        const menu = page.getByRole('navigation', { name: 'Main menu' }).filter({ visible: true }).getByRole('button');
        await expect(menu.first()).toBeVisible();
        const names = (await menu.allInnerTexts()).map((n) => n.replace(/^\d+\+?\s*|\s*\d+\+?$/g, '').trim()).filter((n) => n !== '' && !groups.includes(n) && !/^(Change place|Sign out|Close menu|Open menu)$/.test(n));
        const seen: string[] = [];
        for (const name of [...new Set(names)]) {
            // The head of a group can begin with the same word, and it would close the group.
            await menu.and(page.locator('button:not([aria-expanded])')).filter({ hasText: new RegExp(`^\\s*(\\d+\\+?\\s*)?${name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}(\\s*\\d+\\+?)?\\s*$`) }).first().click();
            await page.waitForLoadState('networkidle');
            await expect(page.getByRole('heading', { level: 1 }).first()).toBeVisible();
            await fits(page);
            seen.push(name);
        }
        console.log(`  ${p.end} ${p.role}: ${seen.join(', ')}`);
        expect(seen.length).toBeGreaterThan(0);
        expect(wrong).toEqual([]);
    });
}
