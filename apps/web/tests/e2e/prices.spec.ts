import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { fits } from './checks';
import { done, looksRight, menu, number, setUpSecondStep, signIn } from './people';

async function ownerOf(page: Page, ...options: string[]) {
    const phone = number();
    execFileSync('php', ['artisan', 'demo:centre', phone, ...options]);
    await signIn(page, phone);
    await page.getByRole('button', { name: /Sunrise/ }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: /Sunrise/ }).click();
    await menu(page, 'Prices');
}
const inDays = (n: number) => new Date(Date.now() + n * 86_400_000).toISOString().slice(0, 10);

test('an owner starts a price list', async ({ page }) => {
    test.setTimeout(60_000);
    await ownerOf(page, '--empty');
    await expect(page.getByRole('heading', { name: 'What do you offer?' })).toBeVisible();
    await looksRight(page, 'prices-start');
    await page.getByRole('button', { name: 'Add my own' }).click();
    await page.getByLabel('Name').fill('Travel vaccine');
    await page.getByLabel('Minutes').fill('2');
    await page.getByRole('button', { name: 'Add and set the price' }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'from 5 to 480' })).toBeVisible();
    await page.getByLabel('Minutes').fill('15');
    await looksRight(page, 'prices-service');
    await page.getByRole('button', { name: 'Add and set the price' }).click();
    await expect(done(page)).toContainText('Travel vaccine is added');

    await page.getByLabel('New price').fill('1,520');
    await page.getByRole('button', { name: 'Save the price' }).click();
    await expect(page.getByRole('alert').filter({ hasText: '520,50' })).toBeVisible();
    await page.getByLabel('New price').fill('480');
    await page.getByRole('button', { name: 'Save the price' }).click();
    await expect(done(page)).toContainText('The price is saved');
    await page.getByLabel('New price').fill('510');
    await page.getByLabel('From').fill(inDays(40));
    await page.getByRole('button', { name: 'Save the price' }).click();
    await expect(page.getByText('Starts')).toBeVisible();
    await looksRight(page, 'prices-one');
    await page.getByRole('button', { name: 'Larger text' }).click();
    await fits(page);
});

test('an owner sets VAT, raises all prices, and the log tells it', async ({ page }) => {
    test.setTimeout(60_000);
    await ownerOf(page);
    await page.getByRole('button', { name: 'VAT' }).click();
    await page.getByRole('button', { name: /^Registered/ }).click();
    await page.getByLabel('VAT number').fill('12');
    await page.getByRole('button', { name: 'Save VAT' }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'starts with 4' })).toBeVisible();
    await page.getByLabel('VAT number').fill('4123456789');
    await looksRight(page, 'prices-vat');
    await page.getByRole('button', { name: 'Save VAT' }).click();
    await expect(done(page)).toContainText('VAT is saved');

    await page.getByRole('button', { name: 'Change all prices' }).click();
    await page.getByLabel('Percentage').fill('6,5');
    await page.getByLabel('From').fill(inDays(30));
    await expect(page.getByRole('button', { name: 'Change 16 prices' })).toBeEnabled();
    await expect(page.getByRole('cell', { name: 'R555' })).toBeVisible();
    await looksRight(page, 'prices-raise');
    await page.getByRole('button', { name: 'Change 16 prices' }).click();
    await expect(done(page)).toContainText('16 prices are raised');
    await looksRight(page, 'prices');

    await page.getByRole('button', { name: 'Stop offering Injection' }).filter({ visible: true }).click();
    await expect(page.getByRole('button', { name: 'Offer Injection again' }).filter({ visible: true })).toBeVisible();
    await fits(page);
    await page.getByRole('button', { name: 'Larger text' }).click();
    await fits(page);
    await menu(page, 'Activity');
    await expect(page.getByText('changed 16 prices by 6,5%')).toBeVisible();
});
