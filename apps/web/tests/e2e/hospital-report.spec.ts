import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn } from './people';

test('an owner reads beds, waits and infections, writes a goal, and takes the file', async ({ page }) => {
    test.setTimeout(240_000);
    const owner = number();
    const centre = `Hillside ${owner.slice(5)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, '--beds=', '--hospital-report'], { timeout: 120_000 });
    await signIn(page, owner);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await menu(page, 'Reports');
    await page.getByRole('button', { name: /^Beds, waits and infections/ }).click();
    await expect(page.getByRole('heading', { name: 'Ward by ward' })).toBeVisible();
    await expect(page.getByText('By name, not from best to worst.', { exact: false })).toBeVisible();
    // The program did not run in six nights.
    await expect(page.getByText(/^The beds were counted in \d+ of \d+ nights/)).toBeVisible();
    await expect(page.getByTestId('ward')).toHaveCount(3);
    await expect(page.getByTestId('ward').filter({ hasText: 'Ward A' }).getByText(/^More people over 65/)).toBeVisible();
    await looksRight(page, 'hospital-report');
    await page.getByRole('button', { name: 'Last 12 months', exact: true }).click();
    await expect(page).toHaveURL(/period=year/);
    await expect(page.getByTestId('ward').filter({ hasText: 'Ward B' }).getByText('More than luck explains', { exact: false })).toBeVisible();
    await looksRight(page, 'hospital-year');

    await page.getByRole('button', { name: 'Save the goal: Wait for a bed' }).scrollIntoViewIfNeeded();
    await page.getByRole('textbox', { name: /^Wait for a bed/ }).fill('0');
    await page.getByRole('button', { name: 'Save the goal: Wait for a bed' }).click();
    await expect(page.getByText(/^Write whole minutes/)).toBeVisible();
    await page.getByRole('textbox', { name: /^Wait for a bed/ }).fill('30');
    await page.getByRole('button', { name: 'Save the goal: Wait for a bed' }).click();
    await expect(done(page)).toContainText('The goal counts now');
    await expect(page.getByRole('heading', { name: /^People wait longer than your goal for a bed/ })).toBeVisible();
    await page.getByRole('button', { name: 'Take part', exact: true }).click();
    await expect(done(page)).toContainText('Your hospital counts too');
    const [file] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: 'File' }).click()]);
    expect(file.suggestedFilename()).toMatch(/^hospital-year-.*\.csv$/);
});
