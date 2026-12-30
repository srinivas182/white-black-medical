import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn, someone } from './people';

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words], { timeout: 60_000 });

test('one person prepares a cell, another one allows it, and the new server gets one command', async ({ page, browser }) => {
    test.setTimeout(180_000);
    const [one, two] = [number(), number()];
    const cell = `za-${one.slice(4)}`;
    const title = `Durban ${one.slice(4)}`;
    artisan('hq:add', one, 'Zanele Dube', 'hq-super-admin');
    artisan('hq:add', two, 'Pieter Botha', 'hq-super-admin');
    artisan('demo:growth');
    const enter = async (who: typeof page, phone: string) => {
        await signIn(who, phone);
        await who.getByRole('button', { name: /^HQ/ }).click();
        await setUpSecondStep(who);
        await who.getByRole('button', { name: /^HQ/ }).click();
        await who.goto('/hq/cell-plans');
    };
    await enter(page, one);
    await expect(page.getByRole('heading', { name: /10\s000 centres need/ })).toBeVisible();
    await page.getByRole('button', { name: 'Prepare the next cell' }).click();
    await page.getByRole('button', { name: 'Prepare it' }).click();
    await expect(page.getByText('Give it a name that people understand.')).toBeVisible();
    await page.getByLabel(/^Name for people/).fill(title);
    await page.getByLabel(/^Short name/).fill(cell);
    await page.getByLabel(/^Address/).fill(`https://${cell}.example`);
    await page.getByLabel(/^Where do its servers stand/).fill('Durban, South Africa');
    await page.getByRole('button', { name: 'Real centres' }).click();
    await page.getByLabel('First person of HQ there').fill('Zanele Dube');
    await page.getByLabel('Phone number of this person').fill(one);
    await looksRight(page, 'cell-prepare');
    await page.getByRole('button', { name: 'Prepare it' }).click();
    await expect(done(page)).toContainText('Nothing is started and nothing is paid');
    const mine = page.getByTestId('plan').filter({ hasText: title });
    await expect(mine).toContainText('another super admin allows it');
    await looksRight(page, 'cell-growth');

    const second = await someone(browser);
    await enter(second, two);
    await second.getByRole('button', { name: `Allow ${title}` }).click();
    await expect(done(second)).toContainText('You see the code only now');
    await expect(second.getByTestId('cell-code')).toContainText('php artisan cell:setup --plan=');
    await looksRight(second, 'cell-code');
    await second.reload();
    await expect(second.getByTestId('cell-code')).toHaveCount(0);
    await second.getByRole('button', { name: `Take back ${title}` }).click();
    await second.getByLabel('Why?').fill('Only a test');
    await second.getByRole('button', { name: 'Take it back', exact: true }).last().click();
    await expect(done(second)).toContainText('The code does not work any more');
});
