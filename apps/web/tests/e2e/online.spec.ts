import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { fits } from './checks';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

test('a patient scans, pays online, and gets a part back', async ({ page, browser }) => {
    test.setTimeout(150_000);
    const phone = number();
    execFileSync('php', ['artisan', 'demo:centre', phone]);
    await signIn(page, phone);
    await page.getByRole('button', { name: /Sunrise/ }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: /Sunrise/ }).click();
    await menu(page, 'Integrations');
    await page.getByRole('main').getByRole('button', { name: 'Connect Online payment' }).click();
    await looksRight(page, 'online-connect');
    await page.getByRole('button', { name: 'Test service' }).click();
    await page.getByLabel(/^Type anything/).fill('yes');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(done(page)).toContainText('is saved');
    await page.getByRole('button', { name: 'Test Online payment' }).click();
    await expect(done(page)).toContainText('It works');
    await expect(page.getByText('no real money moves')).toBeVisible();
    await looksRight(page, 'online-settings');

    await menu(page, 'Patients');
    await page.getByRole('button', { name: 'Open the file of Nomsa Dlamini' }).filter({ visible: true }).click();
    await page.getByRole('button', { name: 'Make a bill' }).click();
    await page.getByRole('button', { name: 'Add Doctor visit' }).click();
    await page.getByRole('button', { name: 'Make the bill' }).click();
    await expect(done(page)).toContainText('is ready');
    await page.getByRole('button', { name: 'Show the code to pay' }).click();
    await expect(page.getByRole('img', { name: 'Code to scan with a phone' })).toBeVisible();
    await looksRight(page, 'online-code');
    const link = await page.getByTestId('pay-link').innerText();

    const patient = await someone(browser);
    await patient.goto(link);
    await expect(patient.getByRole('heading', { name: 'R520 to pay' })).toBeVisible();
    await expect(patient.getByText('Nomsa')).toHaveCount(0);
    await looksRight(patient, 'online-pay');
    await patient.getByRole('button', { name: 'Pay R520' }).click();
    await patient.getByRole('button', { name: 'Play: the bank refused it' }).click();
    await expect(patient.getByRole('heading', { name: 'Nothing was paid' })).toBeVisible();
    await patient.getByRole('button', { name: 'Pay R520' }).click();
    await patient.getByRole('button', { name: 'Play: it is paid' }).click();
    await expect(patient.getByRole('heading', { name: 'Paid. Thank you' })).toBeVisible();
    await looksRight(patient, 'online-paid');

    // The bill at the desk changes by itself.
    await expect(page.getByRole('heading', { name: 'Paid in full' })).toBeVisible({ timeout: 15_000 });
    await page.getByRole('button', { name: 'Give back the payment of R520' }).click();
    await page.getByLabel('How much?').fill('100');
    await page.getByLabel('Reason').fill('Agreed discount');
    await looksRight(page, 'online-back');
    await page.getByRole('button', { name: 'Yes, give it back' }).click();
    await expect(done(page)).toContainText('The money goes back');
    await expect(page.getByText('Money given back online')).toBeVisible();
    await looksRight(page, 'online-bill');
    await page.getByRole('button', { name: 'Larger text' }).click();
    await fits(page);
});
