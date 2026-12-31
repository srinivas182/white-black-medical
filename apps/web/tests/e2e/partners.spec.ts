import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn, someone } from './people';

const artisan = (...of: string[]) => execFileSync('php', ['artisan', ...of], { timeout: 120_000 });

test('a partner agrees, follows its centres, and gets a paper for its fee', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [lead, sales, books] = [number(), number(), number()];
    const name = `Bright Path ${lead.slice(5)}`;
    artisan('demo:partner', lead, name);
    artisan('hq:add', sales, 'Naledi Mokoena', 'hq-sales');
    artisan('hq:add', books, 'Pieter Botha', 'hq-finance');

    const enter = async (who: typeof page, phone: string, place: RegExp) => {
        await signIn(who, phone);
        await who.getByRole('button', { name: place }).click();
        await setUpSecondStep(who);
        await who.getByRole('button', { name: place }).click();
    };
    const hq = await someone(browser);
    await enter(hq, sales, /^HQ/);
    await hq.goto('/hq/partners');
    await expect(hq.getByRole('button', { name: `Open ${name}` }).filter({ visible: true })).toBeVisible();
    await hq.getByRole('button', { name: `Open ${name}` }).filter({ visible: true }).click();
    await hq.getByRole('button', { name: 'Write a new one' }).click();
    await hq.getByLabel('Percent of what a centre pays us').fill('12,5');
    await hq.getByLabel('For how many months of a centre?').fill('6');
    await hq.getByLabel('Once for each centre').fill('0');
    await hq.getByLabel('Target').fill('5');
    await hq.getByLabel('What does the partner do for it?').fill('Shows the program and sits beside the team on the first day.');
    await hq.getByRole('button', { name: 'Write it' }).click();
    await expect(done(hq)).toContainText('looks after invoices');

    const money = await someone(browser);
    await enter(money, books, /^HQ/);
    await money.goto(new URL(hq.url()).pathname);
    await money.getByRole('button', { name: 'I agree' }).click();
    await expect(done(money)).toContainText('the partner reads it');
    await looksRight(money, 'partner-hq');
    await money.getByRole('button', { name: 'Write the paper' }).click();
    await expect(done(money)).toContainText('Paper 2 is written');

    await enter(page, lead, new RegExp(name));
    await expect(page.getByText('The owner has not opened this for you').filter({ visible: true })).toBeVisible();
    await looksRight(page, 'partner-home');
    await page.goto('/partner/money');
    await page.getByRole('button', { name: 'Yes, we agree' }).click();
    await expect(page.getByText('We can only work together when this is true.')).toBeVisible();
    await looksRight(page, 'partner-money');
    await page.getByLabel(/^We get this fee for the program only/).check();
    await page.getByRole('button', { name: 'Yes, we agree' }).click();
    await expect(done(page)).toContainText('It is agreed');

    await page.goto('/partner/talks');
    await page.getByRole('button', { name: 'Change: Palm Tree Practice' }).click();
    await page.getByRole('button', { name: 'Asks to join', exact: true }).click();
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(done(page)).toContainText('Saved');
    await looksRight(page, 'partner-talks');

    await page.goto('/partner');
    const link = await page.getByText(/\/join\?by=/).innerText();
    const guest = await someone(browser);
    await guest.goto(link);
    await expect(guest.getByText(`${name} told you about us`)).toBeVisible();
    await looksRight(guest, 'partner-join');
});

test('a branch sees its target and what it has earned', async ({ page }) => {
    test.setTimeout(240_000);
    const [seller, manager] = [number(), number()];
    const shop = `Aim shop ${seller.slice(5)}`;
    artisan('demo:partner', number(), `Switch ${seller.slice(5)}`);
    artisan('demo:shop', seller, shop, `--branches=${manager}`);
    await signIn(page, seller);
    await page.getByRole('button', { name: new RegExp(shop) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(shop) }).click();
    await page.goto('/vendor/branches');
    await page.getByRole('button', { name: 'Open Soweto branch' }).filter({ visible: true }).click();
    await page.getByRole('button', { name: 'Target and earnings' }).click();
    await page.getByRole('button', { name: 'Change what is agreed' }).click();
    await page.getByLabel('Orders in a month').fill('20');
    await page.getByLabel('For each order that has arrived').fill('35');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(done(page)).toContainText('The branch sees it now');
    await expect(page.getByRole('heading', { name: '20 more to the target' })).toBeVisible();
    await looksRight(page, 'partner-branch');
});
