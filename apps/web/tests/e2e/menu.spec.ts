import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { looksRight, number, setUpSecondStep, signIn } from './people';

// A new browser: nobody has opened a group yet.
test.use({ storageState: { cookies: [], origins: [] } });

test('HQ reads the menu in groups, and a group stays as it was left', async ({ page }) => {
    const phone = number();
    execFileSync('php', ['artisan', 'hq:add', phone, 'Menu Tester']);
    await signIn(page, phone);
    await page.getByRole('button', { name: /^HQ/ }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: /^HQ/ }).click();
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
    await looksRight(page, 'menu-groups');
    const nav = page.getByRole('navigation', { name: 'Main menu' }).filter({ visible: true });

    if (page.viewportSize()!.width < 1000) {
        await nav.getByRole('button', { name: 'More' }).click();
        await expect(page.getByRole('heading', { name: 'Set-up' })).toBeVisible();
        await page.getByRole('navigation', { name: 'More menus' }).getByRole('button', { name: 'Integrations' }).click();
    } else {
        await expect(nav.getByRole('button', { name: 'Integrations' })).toHaveCount(0);
        await nav.getByRole('button', { name: 'Set-up' }).click();
        await nav.getByRole('button', { name: 'Integrations' }).click();
    }
    await expect(page.getByRole('heading', { name: 'Services of HQ' })).toBeVisible();

    if (page.viewportSize()!.width >= 1000) {
        await nav.getByRole('button', { name: /^Privacy, risks/ }).click();
        await page.reload();
        await expect(nav.getByRole('button', { name: 'Safety review' })).toBeVisible();
        await nav.getByRole('button', { name: 'Set-up' }).click();
        await expect(nav.getByRole('button', { name: 'Integrations' })).toHaveCount(0);
    }
});
