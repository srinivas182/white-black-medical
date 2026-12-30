import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn } from './people';

test('money today: a bill that waits, a second look, a day that does not agree, and a day that nobody has read', async ({ page }) => {
    test.setTimeout(240_000);
    const owner = number();
    const centre = `Hillside ${owner.slice(5)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, '--beds=', '--coming=', '--stay-bill=', '--money-day'], { timeout: 180_000 });
    await signIn(page, owner);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await page.goto('/centre/stay-bills');
    await page.getByRole('button', { name: 'Money today' }).click();
    await expect(page.getByRole('heading', { name: /things? to do$/ })).toBeVisible();
    await expect(page.getByText(/Each one needs a second person/)).toBeVisible();
    await looksRight(page, 'money-today');

    // Why it waits, for everybody who works with bills.
    const job = page.getByTestId('job').first();
    await job.getByRole('button', { name: /^Say why it waits/ }).click();
    await job.getByLabel('Why does it wait?').fill('');
    await job.getByRole('button', { name: 'Write it down' }).click();
    await expect(page.getByText('Write why it waits, without an illness.')).toBeVisible();
    await job.getByLabel('Why does it wait?').fill('Made-up reason: one paper is missing');
    await job.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('Written down');
    await expect(page.getByText('Made-up reason: one paper is missing')).toBeVisible();

    // A colleague has written why a day is different. A second person agrees.
    await page.getByRole('button', { name: /Needs a second person/ }).click();
    await expect(page.getByRole('heading', { name: 'Somebody has written why' })).toBeVisible();
    await looksRight(page, 'money-day');
    await page.getByRole('button', { name: 'I have looked, and close the day' }).click();
    await expect(done(page)).toContainText('This day is closed');

    // Yesterday: first somebody types what stands on the slip, then ours is shown.
    await page.goto('/centre/money-today');
    await page.getByRole('button', { name: /Not closed/ }).nth(1).click();
    await expect(page.getByText('Not read yet').first()).toBeVisible();
    await page.getByLabel('Total on the slip of the machine').fill('1,000');
    await page.getByRole('button', { name: 'Compare' }).first().click();
    await expect(page.getByText('Type it like 2450 or 2450,50.')).toBeVisible();
    await page.getByLabel('Total on the slip of the machine').fill('-500');
    await page.getByRole('button', { name: 'Compare' }).first().click();
    await expect(page.getByRole('button', { name: 'Read it again: Card machine' })).toBeVisible();
});
