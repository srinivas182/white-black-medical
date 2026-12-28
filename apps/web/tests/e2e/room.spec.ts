import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn } from './people';

test('HQ sees how full a cell is, what a centre costs, and types a price', async ({ page }) => {
    test.setTimeout(120_000);
    const [phone, second] = [number(), number()];
    for (const p of [phone, second]) execFileSync('php', ['artisan', 'hq:add', p, 'Lindiwe Maseko', 'hq-super-admin']);
    execFileSync('php', ['artisan', 'demo:watch', phone, second]);
    await signIn(page, phone);
    await page.getByRole('button', { name: /HQ/ }).first().click();
    await setUpSecondStep(page);
    await page.goto('/hq/packages');
    await page.getByRole('button', { name: 'What a centre costs us' }).click();
    await expect(page.getByRole('heading', { name: 'What makes it full' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'What one centre costs' })).toBeVisible();
    await looksRight(page, 'room');
    const files = page.getByRole('listitem').filter({ hasText: '1 GB of files' });
    await files.getByRole('button', { name: 'Change: 1 GB of files' }).click();
    await files.getByLabel('Price without VAT').fill('0.45');
    await files.getByRole('button', { name: 'Write it down' }).click();
    await expect(files.getByText('Say where it comes from', { exact: false })).toBeVisible();
    await files.getByLabel('Where does it come from?').fill('Invented for this test');
    await files.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('Written down');

    await page.goto('/hq');
    await page.getByLabel('Name of the centre').fill('No such place');
    await page.getByRole('button', { name: 'Search', exact: true }).click();
    await expect(page.getByText('No centre has this in its name.').filter({ visible: true }).first()).toBeVisible();
});
