import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn } from './people';

test('HQ sees how results do in all centres, decides what is too much, and goes to the words that fail', async ({ page }) => {
    test.setTimeout(150_000);
    const [phone, second] = [number(), number()];
    for (const p of [phone, second]) execFileSync('php', ['artisan', 'hq:add', p, 'Lindiwe Maseko', 'hq-super-admin']);
    execFileSync('php', ['artisan', 'demo:watch', phone, second], { timeout: 120_000 });
    await signIn(page, phone);
    await page.getByRole('button', { name: /HQ/ }).first().click();
    await setUpSecondStep(page);
    await page.goto('/hq');
    await menu(page, 'Results');
    await expect(page.getByRole('heading', { name: 'Questions of patients answered too late', level: 2 })).toBeVisible();
    await expect(page.getByTestId('function')).toHaveCount(6);
    await looksRight(page, 'watch-page');

    // What is too much is decided by a person, with a source.
    const look = page.getByTestId('look').filter({ hasText: 'Words that patients did not understand' });
    await look.getByRole('button', { name: /^Decide/ }).click();
    await look.getByLabel(/^More than this is too much/).fill('8');
    await look.getByRole('button', { name: 'Write it down' }).click();
    await expect(look.getByText('Say who decided it, and when.')).toBeVisible();
    await look.getByLabel('Who decided it, and when?').fill('Invented for this test');
    await look.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('Written down');
    await expect(look).toContainText('more than 8');

    // New words stand beside the signed ones, and an older change is compared.
    await page.goto('/hq/test-words?find=haemoglobin');
    await expect(page.getByTestId('next').filter({ hasText: 'whole body' }).first()).toBeVisible();
    await looksRight(page, 'watch-words');
    await page.getByLabel('Find a test').fill('Sodium');
    await expect(page.getByText(/No clear difference|Better than before|Worse than before|Too few to say/).first()).toBeVisible();
});
