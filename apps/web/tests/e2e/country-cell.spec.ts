import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn } from './people';

test('HQ writes where data stands, and takes over what another cell knows', async ({ page }) => {
    test.setTimeout(150_000);
    const me = number();
    execFileSync('php', ['artisan', 'demo:countries', '--cell']);
    execFileSync('php', ['artisan', 'hq:add', me, 'Naledi Mokoena', 'hq-super-admin']);
    await signIn(page, me);
    await page.getByRole('button', { name: /^HQ/ }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: /^HQ/ }).click();
    await page.goto('/hq/countries/ZA');
    await page.getByRole('button', { name: 'Open the way' }).click();
    await expect(page.getByRole('heading', { name: 'Compare what cell za-2 knows' })).toBeVisible();
    await expect(page.getByText('Other here, stays')).toBeVisible();
    await looksRight(page, 'cell-pack');
    await page.getByRole('button', { name: /^It is right, take over 2/ }).click();
    await expect(done(page)).toContainText('What was here already is unchanged.');
    await expect(page.getByRole('heading', { name: 'What another cell knows' })).toBeVisible();
    // Whatever a run before this one has left behind.
    const old = page.getByRole('button', { name: 'Take out: Second site' });
    if (await old.isVisible()) { await old.click(); await expect(done(page)).toContainText('open again'); }
    await page.getByRole('button', { name: 'Write where: Second site' }).click();
    await page.getByLabel(/^In which country/).fill('Cape Town');
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(page.getByText('Say in which country it stands, with two letters.')).toBeVisible();
    await page.getByLabel(/^In which country/).fill('za');
    await page.getByLabel('Company and place').fill('Made-up company, Durban');
    await page.getByLabel(/^Which contract/).fill('Made-up contract');
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('when a second person has read');
    await expect(page.getByText('Waits for a second person: South Africa')).toBeVisible();
    await looksRight(page, 'cell-way');
    await page.getByRole('button', { name: 'Take out: Second site' }).click();
    await expect(done(page)).toContainText('open again');

    // Another country: its own cell answers for its data.
    await page.goto('/hq/countries/XT/cell');
    await expect(page.getByText(/^Each cell answers for itself/)).toBeVisible();
    await looksRight(page, 'cell-other');
});
