import { expect, test } from '@playwright/test';
import { fits, usable } from '../e2e/checks';

for (const [path, words] of [['/', /./], ['/join', /Join/], ['/sign-in', /Sign in/], ['/privacy', /./], ['/support', /./], ['/get-the-app', /./]] as const) {
    test(`everybody can read ${path}`, async ({ page }) => {
        const wrong: string[] = [];
        page.on('pageerror', (e) => wrong.push(e.message));
        page.on('response', (r) => { if (r.status() >= 400) wrong.push(`${r.status()} ${new URL(r.url()).pathname}`); });
        const answer = await page.goto(path);
        expect(answer?.status()).toBe(200);
        // The header comes from the server in front, so not in a try on the own computer.
        if (page.url().startsWith('https:')) expect(answer?.headers()['x-robots-tag']).toContain('noindex');
        await expect(page.getByRole('heading', { level: 1 }).filter({ hasText: words })).toBeVisible();
        await fits(page);
        await usable(page);
        expect(wrong).toEqual([]);
    });
}

test('no code stands on the screen', async ({ page }) => {
    await page.goto('/sign-in');
    await page.getByLabel('Phone number').fill('0825559099');
    await page.getByRole('button', { name: 'Send me a code' }).click();
    await expect(page.getByRole('heading', { name: 'Type the code' })).toBeVisible();
    await expect(page.getByTestId('code')).toHaveCount(0);
});
