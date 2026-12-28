import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn } from './people';

const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: true }).filter({ visible: true }).first().click();

test('two systems side by side, the money to the cent, and a cancelled claim taken back', async ({ page }) => {
    test.setTimeout(240_000);
    const [owner, clerk] = [number(), number()];
    const centre = `Trial ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--claims=${clerk}`, '--link', '--answers', '--trial'], { timeout: 180_000 });
    await signIn(page, clerk);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await menu(page, 'Claims');
    await press(page, 'Side by side');
    await expect(page.getByRole('heading', { name: /claims? needs? a look/ })).toBeVisible();
    await expect(page.getByText('The first line is the sum of the other four.')).toBeVisible();
    await expect(page.getByText('25 of 25').filter({ visible: true }).first()).toBeVisible();
    await looksRight(page, 'trial-sides');

    // Theirs first. Ours comes up only when it says something else.
    await press(page, 'To compare');
    const row = page.getByRole('list', { name: 'Claims to compare' }).getByRole('listitem').filter({ hasText: 'Test Aid Careful' }).first();
    await row.getByRole('button', { name: /^Compare bill/ }).click();
    await expect(row.getByText('Ours', { exact: true })).toHaveCount(0);
    await row.getByRole('button', { name: 'Pays all of it' }).click();
    await row.getByRole('button', { name: 'Compare', exact: true }).click();
    await expect(row.getByText(/^Ours says: Pays a part/)).toBeVisible();
    await looksRight(page, 'trial-reason');
    await row.getByRole('button', { name: 'The other system is wrong' }).click();
    await row.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('The difference is written down');

    // The bill of this claim was cancelled after it had gone out.
    await press(page, /^Open the cancelled claim of bill/);
    await expect(page.getByRole('heading', { name: 'The medical aid still has this claim' })).toBeVisible();
    await looksRight(page, 'trial-back');
    await press(page, 'Take it back there');
    await expect(page.getByRole('heading', { name: 'Taken back at the medical aid' })).toBeVisible({ timeout: 15_000 });
});

test('HQ runs every case, and nobody can give ourselves a certificate', async ({ page }) => {
    const phone = number();
    execFileSync('php', ['artisan', 'hq:add', phone, 'Lindiwe Maseko', 'hq-super-admin']);
    await signIn(page, phone);
    await page.getByRole('button', { name: /HQ/ }).first().click();
    await setUpSecondStep(page);
    await page.goto('/hq/switch-trial');
    await press(page, 'Run every case');
    await expect(done(page)).toContainText('Every case passed', { timeout: 30_000 });
    await expect(page.getByText('18 of 18').filter({ visible: true }).first()).toBeVisible();
    await expect(page.getByText('our own test switch can never give one', { exact: false })).toBeVisible();
    await page.getByText('Messages: The line breaks after the claim arrived').click();
    await looksRight(page, 'trial-hq');
    await press(page, 'Open the paper');
    await expect(page.getByText('It is no certificate', { exact: false })).toBeVisible();
    await looksRight(page, 'trial-paper');
});
