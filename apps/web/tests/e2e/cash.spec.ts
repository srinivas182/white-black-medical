import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { fits } from './checks';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

async function work(page: Page, phone: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: /Sunrise/ }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: /Sunrise/ }).click();
}
const cashUp = async (page: Page) => {
    await menu(page, 'Bills');
    await page.getByRole('main').getByRole('button', { name: 'Cash-up' }).click();
    await expect(page.getByText('Last drawers').first()).toBeVisible();
};

test('a shift: start, take cash, count, explain, and the owner says yes', async ({ page, browser }) => {
    test.setTimeout(150_000);
    const phone = number();
    const desk = number();
    execFileSync('php', ['artisan', 'demo:centre', phone]);
    await work(page, phone);
    await menu(page, 'Team');
    await page.getByRole('button', { name: 'Invite someone' }).click();
    await page.getByLabel('Name', { exact: true }).fill('Zanele Dube');
    await page.getByLabel('Phone number').fill(desk);
    await page.getByRole('button', { name: 'Receptionist', exact: true }).click();
    await page.getByRole('button', { name: 'Invite', exact: true }).click();
    await expect(done(page)).toBeVisible();

    const other = await someone(browser);
    await work(other, desk);
    await cashUp(other);
    await other.getByLabel('Cash for change').fill('500');
    await looksRight(other, 'cash-start');
    await other.getByRole('button', { name: 'Start my drawer' }).click();
    await expect(done(other)).toContainText('Your drawer is open');
    await menu(other, 'Patients');
    await other.getByRole('button', { name: 'Open the file of Kagiso Molefe' }).filter({ visible: true }).click();
    await other.getByRole('button', { name: 'Make a bill' }).click();
    await other.getByRole('button', { name: 'Add Doctor visit' }).click();
    await other.getByRole('button', { name: 'Make the bill' }).click();
    await expect(done(other)).toContainText('is ready');
    await other.getByRole('button', { name: 'Cash', exact: true }).click();
    await other.getByRole('button', { name: 'Save the payment' }).click();
    await expect(other.getByRole('heading', { name: 'Paid in full' })).toBeVisible();

    await cashUp(other);
    await other.getByRole('button', { name: 'Count my drawer' }).click();
    await other.getByLabel('Amount').fill('60');
    await other.getByLabel('What for?').fill('Milk for the kitchen');
    await other.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(other)).toContainText('Written down');
    await other.getByLabel('R200', { exact: true }).fill('4');
    await other.getByLabel('R200', { exact: true }).press('Enter');
    await expect(other.getByLabel('R100', { exact: true })).toBeFocused();
    await other.getByLabel('R100', { exact: true }).fill('1');
    await other.getByLabel('R20', { exact: true }).fill('2');
    await expect(other.getByText('R940', { exact: true })).toBeVisible();
    await looksRight(other, 'cash-count');
    await other.getByRole('button', { name: 'This is my count' }).click();
    await expect(other.getByRole('heading', { name: 'R20 too little' })).toBeVisible();
    await other.getByLabel('Reason').fill('Gave wrong change');
    await looksRight(other, 'cash-reason');
    await other.getByRole('button', { name: 'Larger text' }).click();
    await fits(other);
    await other.getByRole('button', { name: 'Send for a yes' }).click();
    await expect(done(other)).toContainText('Sent for a yes');

    await cashUp(page);
    await looksRight(page, 'cash');
    await page.getByRole('button', { name: 'Open the drawer of Zanele Dube', exact: true }).click();
    await expect(page.getByText('Milk for the kitchen')).toBeVisible();
    await looksRight(page, 'cash-decide');
    await page.getByRole('button', { name: 'Yes, finish it' }).click();
    await expect(done(page)).toContainText('The drawer is finished');
    await menu(page, 'Activity');
    await expect(page.getByText('said yes to the drawer of Zanele Dube')).toBeVisible();
    await fits(page);
});
