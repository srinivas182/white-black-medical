import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn } from './people';

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]);

test('HQ sees if the second site could take over, and writes down a practice', async ({ page }) => {
    test.setTimeout(150_000);
    const me = number();
    artisan('hq:add', me, `Naledi ${me.slice(5)}`, 'hq-support');
    artisan('demo:second-site');
    await signIn(page, me);
    await page.getByRole('button', { name: /^HQ/ }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: /^HQ/ }).click();
    await menu(page, 'Second site');
    await expect(page.getByRole('heading', { name: 'The second site can take over, but look at it' })).toBeVisible();
    await expect(page.getByText('9 of 10')).toBeVisible();
    await expect(page.getByText('php artisan site:ready')).toBeVisible();
    await looksRight(page, 'second-site');
    await page.getByRole('button', { name: 'Write one down' }).click();
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(page.getByText('Did it work?').last()).toBeVisible();
    await expect(page.getByText('Type the minutes, for example 4 or 3.5.')).toBeVisible();
    await page.getByRole('button', { name: 'On one computer' }).click();
    await page.getByRole('button', { name: 'Yes', exact: true }).click();
    await page.getByLabel('Minutes until people could work').fill('0.5');
    await page.getByLabel('Missing lines, if counted').fill('0');
    await page.getByLabel('What went well, and what did not?').fill(`The script of the practice, ${me}`);
    await looksRight(page, 'second-site-practice');
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('Written down');
    await expect(page.getByText(`The script of the practice, ${me}`).filter({ visible: true })).toBeVisible();
});
