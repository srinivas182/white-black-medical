import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]);
async function hq(page: Page, name: string, role?: string) {
    const phone = number();
    artisan('hq:add', phone, name, ...(role ? [role] : []));
    await signIn(page, phone);
    await page.getByRole('button', { name: /^HQ/ }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: /^HQ/ }).click();
}

test('HQ sees how the first vendors do, and tries an order with one of them', async ({ page }) => {
    test.setTimeout(150_000);
    const [head, branch, crew, clinic] = [number(), number(), number(), number()];
    const shop = `Aloe Supplies ${head.slice(5)}`;
    artisan('demo:centre', clinic, `Clinic ${clinic.slice(5)}`);
    artisan('demo:shop', head, shop, `--branches=${branch}`, `--crew=${crew}`, `--centre=${clinic}`);
    artisan('demo:vendor-package', head);
    await hq(page, 'Naledi Dube', 'hq-vendor-manager');
    await menu(page, 'First orders');
    await expect(page.getByRole('heading', { name: 'The first 50 orders' })).toBeVisible();
    // A test system can have more shops than the list shows.
    await page.goto(`/hq/first-orders?find=${encodeURIComponent(shop)}`);
    await looksRight(page, 'first-orders');
    await page.getByRole('button', { name: `Trial order of ${shop}` }).click();
    await expect(page.getByText('The label did not print on the small printer.').first()).toBeVisible();
    await page.getByRole('button', { name: `Try again: Send, ${shop}` }).click();
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(page.getByText('Did it work?', { exact: true }).last()).toBeVisible();
    await expect(page.getByText('Say in a few words what you saw.')).toBeVisible();
    await page.getByRole('button', { name: 'It works' }).click();
    await page.getByLabel('What did you see?').fill('The label comes out now.');
    await looksRight(page, 'first-orders-trial');
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('Written down');
});

test('a vendor gets an invoice for its shop, and reads what it is made of', async ({ page, browser }) => {
    test.setTimeout(150_000);
    const [head, branch] = [number(), number()];
    const shop = `Baobab Medical ${head.slice(5)}`;
    artisan('demo:shop', head, shop, `--branches=${branch}`);
    artisan('demo:vendor-package', head);
    await hq(page, 'Lindiwe Maseko');
    await menu(page, 'Packages');
    await expect(page.getByRole('heading', { name: 'For vendors' })).toBeVisible();
    await looksRight(page, 'vendor-prices');
    await menu(page, 'Invoices');
    await expect(page.getByRole('heading', { name: 'Vendors', exact: true })).toBeVisible();
    await page.goto(`/hq/store?find=${encodeURIComponent(shop)}`);
    await page.getByRole('button', { name: `Open vendor ${shop}` }).filter({ visible: true }).click();
    await page.getByRole('button', { name: 'Package and invoices' }).click();
    await expect(page.getByRole('heading', { name: 'Package of a vendor' })).toBeVisible();
    await expect(page.getByText('2 branches × R299').first()).toBeVisible();
    await looksRight(page, 'vendor-terms');
    await page.getByLabel('First month with an invoice').selectOption({ index: 1 });
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(done(page)).toContainText('Saved');

    const vendor = await someone(browser);
    await signIn(vendor, head);
    const enter = () => vendor.getByRole('button', { name: new RegExp(shop) }).click();
    await enter();
    await setUpSecondStep(vendor);
    await enter();
    await menu(vendor, 'Our package');
    await expect(vendor.getByRole('heading', { name: 'How your orders go' })).toBeVisible();
    await looksRight(vendor, 'vendor-package');
    await vendor.getByRole('button', { name: 'Open the invoice' }).click();
    await expect(vendor.getByRole('heading', { name: 'Tax invoice' })).toBeVisible();
    await expect(vendor.getByText('One more branch')).toBeVisible();
    await looksRight(vendor, 'vendor-invoice');
    await vendor.context().close();
});
