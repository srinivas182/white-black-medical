import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import { fits } from './checks';
import { done, looksRight, menu, number, signIn } from './people';

test('a family answers, corrects a name, downloads and signs out everywhere', async ({ page }) => {
    test.setTimeout(60_000);
    await signIn(page, number());
    const add = async (first: string, date: string, who?: string) => {
        if (who) await page.getByRole('button', { name: who }).click();
        await page.getByLabel('First name').fill(first);
        await page.getByLabel('Last name').fill('Khumalo');
        await page.getByLabel('Birth date').fill(date);
        await page.getByRole('button', { name: 'Save this person' }).click();
        await expect(done(page)).toContainText(first);
    };
    await add('Lerato', '1992-03-14');
    await page.getByRole('button', { name: 'Add a person' }).click();
    await add('Grace', '1958-01-01', 'My parent');
    await page.getByRole('button', { name: 'Correct Grace Khumalo' }).click();
    await expect(page.getByLabel('Birth date')).toHaveValue('1958-01-01');
    await add('Gracia', '1958-01-01');

    await menu(page, 'Privacy');
    await expect(page.getByRole('heading', { name: '8 questions for you' })).toBeVisible();
    await looksRight(page, 'privacy-start');
    await page.getByRole('button', { name: 'Yes to Reminders by message' }).click();
    await expect(done(page)).toContainText('Saved for Lerato');
    await page.getByRole('button', { name: 'No to News and offers' }).click();
    await expect(page.getByRole('button', { name: 'No to News and offers' })).toHaveAttribute('aria-pressed', 'true');
    await page.getByRole('button', { name: 'Gracia', exact: true }).click();
    await page.getByRole('button', { name: 'Yes to Reminders by message' }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'Ask Gracia first' })).toBeVisible();
    await page.getByRole('checkbox').check();
    await page.getByRole('button', { name: 'Yes to Reminders by message' }).click();
    await expect(page.getByRole('heading', { name: '5 questions for you' })).toBeVisible();
    await looksRight(page, 'privacy');

    const [file] = await Promise.all([page.waitForEvent('download'), page.getByRole('button', { name: 'To read' }).click()]);
    const text = readFileSync(await file.path(), 'utf8');
    expect(text).toContain('Gracia Khumalo');
    expect(text).toContain('Reminders by message');
    await page.getByRole('button', { name: 'Sign out everywhere else' }).click();
    await expect(done(page)).toContainText('signed out everywhere else');
    await page.getByRole('button', { name: 'Larger text' }).click();
    await fits(page);
});
