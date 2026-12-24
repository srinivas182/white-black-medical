import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { fits } from './checks';
import { done, looksRight, menu, number, setUpSecondStep, signIn } from './people';

test('the owner sees the income, takes cash to the bank, sets a limit and prints the day', async ({ page }) => {
    test.setTimeout(120_000);
    const phone = number();
    execFileSync('php', ['artisan', 'demo:centre', phone, '--history']);
    await signIn(page, phone);
    await page.getByRole('button', { name: /Sunrise/ }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: /Sunrise/ }).click();

    await menu(page, 'Income');
    await expect(page.getByRole('heading', { name: 'How old are open bills?' })).toBeVisible();
    await looksRight(page, 'income');
    await page.getByRole('button', { name: 'Today', exact: true }).click();
    await expect(page.getByText('Last 7 days')).toBeVisible();
    await looksRight(page, 'income-day');
    await page.getByRole('button', { name: 'Larger text' }).click();
    await fits(page);
    await page.getByRole('button', { name: 'Larger text' }).click();

    await page.getByRole('button', { name: 'Safe and bank' }).click();
    await expect(page.getByText('Should be in the safe now')).toBeVisible();
    await page.getByLabel('Amount').fill('90000');
    await page.getByLabel('Number on the deposit slip').fill('DEP 40830');
    await page.getByRole('button', { name: 'Write down the deposit' }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'There should be only' })).toBeVisible();
    await page.getByLabel('Amount').fill('500');
    await page.getByRole('button', { name: 'Write down the deposit' }).click();
    await expect(done(page)).toContainText('The deposit is written down');
    await looksRight(page, 'safe');
    await page.getByRole('button', { name: 'I see R2 500 on the bank statement' }).click();
    await expect(done(page)).toContainText('The money is in the bank');
    await page.getByRole('button', { name: /^Undo R500 of/ }).click();
    await expect(done(page)).toContainText('Undone');
    await page.getByRole('button', { name: /^Count the safe/ }).click();
    await page.getByLabel('Counted, all together').fill('100');
    await page.getByRole('button', { name: 'Save the count' }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'too little' })).toBeVisible();

    await page.getByRole('main').getByRole('button', { name: 'Cash-up' }).click();
    await page.getByLabel('Up to').fill('20');
    await page.getByRole('button', { name: 'Save the limit' }).click();
    await expect(done(page)).toContainText('Saved');
    await looksRight(page, 'cash-limit');
    await page.getByRole('button', { name: 'Print the day' }).click();
    await expect(page.getByRole('heading', { name: 'Cash-up' })).toBeVisible();
    await expect(page.getByText('Not complete.')).toBeVisible();
    await page.getByRole('button', { name: 'Day before' }).click();
    await expect(page.getByText('Not complete.')).toHaveCount(0);
    await expect(page.getByText('Gave change for a R20 note twice.', { exact: false })).toBeVisible();
    await looksRight(page, 'day-paper');
});
