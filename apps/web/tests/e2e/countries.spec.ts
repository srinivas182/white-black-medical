import { execFileSync } from 'node:child_process';
import { randomInt } from 'node:crypto';
import { expect, test } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn } from './people';

const letter = () => String.fromCharCode(65 + randomInt(26));

test('HQ prepares a country: an answer, a check by somebody who knows it, and the paper with questions', async ({ page }) => {
    test.setTimeout(150_000);
    const keeper = number();
    execFileSync('php', ['artisan', 'demo:countries']);
    execFileSync('php', ['artisan', 'hq:add', keeper, 'Lindiwe Maseko', 'hq-country-manager']);
    await signIn(page, keeper);
    await page.getByRole('button', { name: /^HQ/ }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: /^HQ/ }).click();
    await menu(page, 'Countries');
    await expect(page.getByRole('heading', { name: /^South Africa: \d+ of 26 points are not checked$/ })).toBeVisible();
    await looksRight(page, 'countries-all');
    await page.getByRole('button', { name: 'Open South Africa' }).click();
    await expect(page.getByRole('heading', { name: /^Not ready: / })).toBeVisible();
    await expect(page.getByText('15% from 2018-04-01')).toBeVisible();
    await looksRight(page, 'countries-one');

    // A new one begins empty. Somebody else may have taken these two letters in another test.
    const title = `Example ${keeper.slice(4)}`;
    await page.getByRole('button', { name: 'All countries' }).click();
    await page.getByRole('button', { name: 'Prepare a country' }).click();
    await page.getByLabel('Name of the country').fill(title);
    await expect(async () => {
        await page.getByLabel(/^Two letters/).fill(`${letter()}${letter()}`);
        await page.getByRole('button', { name: 'Begin to prepare it' }).click();
        await expect(page.getByRole('heading', { name: 'Not ready: 26 of 26 points are open' })).toBeVisible({ timeout: 3000 });
    }).toPass({ timeout: 40_000 });
    const phone = page.getByTestId('point').filter({ hasText: 'Phone numbers' });
    await phone.getByRole('button', { name: 'Write the answer: Phone numbers' }).click();
    await phone.getByRole('button', { name: 'Save the answer' }).click();
    await expect(phone.getByText('Write the answer, in simple words.')).toBeVisible();
    await phone.getByLabel('The answer').fill('A made-up answer for this test');
    await phone.getByLabel(/^Where does it stand\?/).fill('A made-up page');
    await phone.getByRole('button', { name: 'Save the answer' }).click();
    await expect(done(page)).toContainText('Written down');
    await phone.getByRole('button', { name: 'It is checked: Phone numbers' }).click();
    await phone.getByLabel(/^Who has said so\?/).fill('Made-up Person');
    await phone.getByLabel(/^Where does it stand\?/).fill('A made-up letter');
    await looksRight(page, 'countries-check');
    await phone.getByRole('button', { name: 'It is right' }).click();
    await expect(done(page)).toContainText('It counts until the answer changes');
    await expect(page.getByRole('heading', { name: 'Not ready: 25 of 26 points are open' })).toBeVisible();
    await page.getByRole('button', { name: 'Health lawyer' }).last().click();
    await expect(page.getByRole('heading', { name: `${title}: questions for a health lawyer` })).toBeVisible();
    await looksRight(page, 'countries-paper');
});

test.describe('a server of the made-up country', () => {
    test.use({ baseURL: 'http://localhost:8001' });
    test('a centre in Testland has its own money, papers, phones and days', async ({ page }) => {
        test.setTimeout(150_000);
        const owner = `8${randomInt(1_000_000, 9_999_999)}`;
        const centre = `Testland ${owner.slice(3)}`;
        execFileSync('php', ['artisan', 'demo:centre', owner, centre, '--finance='], { env: { ...process.env, PLATFORM_COUNTRY: 'XT' }, timeout: 120_000 });
        await signIn(page, owner);
        await page.getByRole('button', { name: new RegExp(centre) }).click();
        await setUpSecondStep(page);
        await page.getByRole('button', { name: new RegExp(centre) }).click();
        await expect(page.getByRole('navigation').first()).toBeVisible();
        await page.goto('/centre/patients?new=1');
        await page.getByRole('button', { name: 'Card of Testland' }).click();
        await page.getByLabel('ID number').fill('T12345678');
        await expect(page.getByPlaceholder('7234 5678')).toBeVisible();
        await looksRight(page, 'countries-testland-patient');
        await page.goto('/centre/finance');
        await expect(page.getByText(/T\$[\d.]+/).first()).toBeVisible();
        await expect(page.getByText(/(^|\s)R ?\d/)).toHaveCount(0);
        await looksRight(page, 'countries-testland-money');
    });
});
