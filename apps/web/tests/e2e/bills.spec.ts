import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { fits, usable } from './checks';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

async function work(page: Page, phone: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: /Sunrise/ }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: /Sunrise/ }).click();
}
const billFor = async (page: Page, patient: string) => {
    await menu(page, 'Patients');
    await page.getByRole('button', { name: `Open the file of ${patient}` }).filter({ visible: true }).click();
    await page.getByRole('button', { name: 'Make a bill' }).click();
    await expect(page.getByRole('heading', { name: `Bill for ${patient}` })).toBeVisible();
};

test('from a visit to a paid bill, a cancelled bill and a discount with a yes', async ({ page, browser }) => {
    test.setTimeout(150_000);
    const phone = number();
    const desk = number();
    execFileSync('php', ['artisan', 'demo:centre', phone]);
    await work(page, phone);
    await menu(page, 'Prices');
    await page.getByRole('button', { name: 'VAT' }).click();
    await page.getByRole('button', { name: /^Registered/ }).click();
    await page.getByLabel('VAT number').fill('4123456789');
    await page.getByRole('button', { name: 'Save VAT' }).click();
    await expect(done(page)).toContainText('VAT is saved');
    await menu(page, 'Bills');
    await page.getByRole('main').getByRole('button', { name: 'Settings' }).click();
    await page.getByLabel('Address of the centre').fill('12 Long Street\nPretoria');
    await page.getByLabel('Bank details for a transfer').fill('Test Bank\nAccount 000 000');
    await looksRight(page, 'bills-settings');
    await page.getByRole('button', { name: 'Save' }).click();
    await expect(done(page)).toContainText('Saved');
    await looksRight(page, 'bills');

    await billFor(page, 'Nomsa Dlamini');
    await page.getByRole('button', { name: 'Add Doctor visit' }).click();
    await page.getByRole('button', { name: 'Add Injection' }).click();
    await page.getByRole('button', { name: 'One Injection more' }).click();
    await page.getByLabel('Discount').fill('10%');
    await page.getByLabel('Reason for the discount').fill('Pensioner');
    await expect(page.getByText('R738', { exact: true })).toBeVisible();
    await looksRight(page, 'bills-new');
    await page.getByRole('button', { name: 'Make the bill' }).click();
    await expect(done(page)).toContainText('is ready');
    await page.getByLabel('Amount').fill('200');
    await page.getByRole('button', { name: 'Save the payment' }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'Choose how the money came in' })).toBeVisible();
    await page.getByRole('button', { name: 'Cash', exact: true }).click();
    await page.getByRole('button', { name: 'Save the payment' }).click();
    await expect(page.getByRole('heading', { name: 'R538 to pay' })).toBeVisible();
    await looksRight(page, 'bill');
    await page.getByRole('button', { name: 'Print or save' }).click();
    await expect(page.getByRole('heading', { name: 'Tax invoice' })).toBeVisible();
    await expect(page.getByText('Black and White')).toHaveCount(0);
    await looksRight(page, 'bill-paper');
    await page.getByRole('button', { name: 'Back' }).click();
    await page.getByRole('button', { name: 'Card', exact: true }).click();
    await page.getByRole('button', { name: 'Save the payment' }).click();
    await expect(page.getByRole('heading', { name: 'Paid in full' })).toBeVisible();
    await page.getByRole('button', { name: 'Cancel this bill' }).click();
    await page.getByLabel('Reason').fill('Wrong patient');
    await page.getByRole('button', { name: 'Yes, cancel the bill' }).click();
    await expect(page.getByRole('heading', { name: 'Give R738 back' })).toBeVisible();
    await page.getByRole('button', { name: 'Undo the payment of R200' }).click();
    await page.getByLabel('Reason').fill('Money given back');
    await page.getByRole('button', { name: 'Yes, undo it' }).click();
    await expect(page.getByRole('heading', { name: 'Give R538 back' })).toBeVisible();
    await page.getByRole('button', { name: 'Larger text' }).click();
    await fits(page);
    await page.getByRole('button', { name: 'Larger text' }).click();

    await menu(page, 'Team');
    await page.getByRole('button', { name: 'Invite someone' }).click();
    await page.getByLabel('Name', { exact: true }).fill('Zanele Dube');
    await page.getByLabel('Phone number').fill(desk);
    await page.getByRole('button', { name: 'Receptionist', exact: true }).click();
    await page.getByRole('button', { name: 'Invite', exact: true }).click();
    await expect(done(page)).toBeVisible();

    const other = await someone(browser);
    await work(other, desk);
    await billFor(other, 'Kagiso Molefe');
    await other.getByRole('button', { name: 'Add Doctor visit' }).click();
    await other.getByLabel('Discount').fill('50');
    await other.getByLabel('Reason for the discount').fill('Waited two hours');
    await other.getByRole('button', { name: 'Ask for the discount' }).click();
    await expect(done(other)).toContainText('sent for a yes');
    await usable(other);

    await menu(page, 'Bills');
    await expect(page.getByText('Waited two hours')).toBeVisible();
    await looksRight(page, 'bills-waiting');
    await page.getByRole('button', { name: 'Yes to the discount for Kagiso Molefe' }).click();
    await expect(done(page)).toContainText('is made');
});
