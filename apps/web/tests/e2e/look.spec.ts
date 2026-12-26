import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { fits } from './checks';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

test('an owner sets logo, name, colour and own texts, and patients see them', async ({ page, browser }) => {
    test.setTimeout(200_000);
    const phone = number();
    const centre = `Sunrise ${number().slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', phone, centre, '--online']);
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await menu(page, 'Settings');
    await page.getByRole('button', { name: /^Logo, name and colour/ }).click();
    await expect(page.getByRole('heading', { name: 'Make it yours' })).toBeVisible();
    await looksRight(page, 'look-empty');

    const file = page.getByLabel('Logo file');
    await file.setInputFiles({ name: 'logo.svg', mimeType: 'image/svg+xml', buffer: Buffer.from('<svg xmlns="http://www.w3.org/2000/svg"/>') });
    await expect(page.getByText('This file is not a picture we can use')).toBeVisible();
    await file.setInputFiles('resources/demo/sunrise.png');
    await expect(done(page)).toContainText('Your logo is there');

    await page.getByLabel('Name that people see').fill('Sunrise Family Care');
    await page.getByLabel(/^Name in messages/).fill('Sunrise');
    await page.getByLabel(/^Or your own colour/).fill('#38c08d');
    await expect(page.getByText('White words on this colour are hard to read.')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Save my look' })).toBeDisabled();
    await looksRight(page, 'look-light');
    await page.getByRole('button', { name: 'Use the darker one' }).click();
    await page.getByRole('button', { name: 'Green', exact: true }).click();
    await page.getByRole('button', { name: 'Save my look' }).click();
    await expect(done(page)).toContainText('Your look is saved');
    await expect(page.getByTestId('look-preview')).toContainText('Sunrise Family Care');
    await page.waitForFunction(() => [...document.images].every((i) => i.complete && i.naturalWidth > 0));
    await looksRight(page, 'look');
    for (const place of ['Television', 'Bill']) {
        await page.getByRole('button', { name: place, exact: true }).click();
        await looksRight(page, `look-${place.toLowerCase()}`);
    }

    await page.getByRole('main').getByRole('button', { name: 'Settings', exact: true }).click();
    await page.getByRole('button', { name: /^Own message texts/ }).click();
    await page.getByRole('button', { name: 'Change Bill with a link to pay' }).click();
    const box = page.getByLabel('Your words');
    await box.fill('Hello from {centre}. Your HIV test: bill {number} is {total}, open {open}. ');
    await page.getByRole('button', { name: 'Link to pay' }).click();
    await page.getByRole('button', { name: 'Save this text' }).click();
    await expect(page.getByText('"hiv" can tell others why the patient comes to you.')).toBeVisible();
    await looksRight(page, 'texts-refused');
    await box.fill('Hello from {centre}. Bill {number} is {total}, open {open}. Pay with one tap: ');
    await page.getByRole('button', { name: 'Link to pay' }).click();
    await page.getByRole('button', { name: 'Save this text' }).click();
    await expect(done(page)).toContainText('Your text is saved');
    await expect(page.getByRole('heading', { name: /^1 of \d+ in your own words$/ })).toBeVisible();
    await looksRight(page, 'texts');

    await menu(page, 'Bills');
    await page.getByRole('button', { name: 'Open bill 4' }).filter({ visible: true }).click();
    await page.getByRole('button', { name: 'Send to phone' }).click();
    await expect(done(page)).toContainText('The message is on its way');
    await page.getByRole('button', { name: 'Show the code to pay' }).click();
    const link = await page.getByTestId('pay-link').innerText();
    const patient = await someone(browser);
    // Says if the server refused, or if the page was only slow.
    expect((await patient.goto(link))?.status()).toBe(200);
    await expect(patient.getByText('Sunrise Family Care', { exact: true })).toBeVisible();
    await expect(patient.getByText(`Registered as ${centre}`)).toBeVisible();
    await looksRight(patient, 'look-pay');
    await patient.goto('/screen');
    const code = await patient.getByTestId('screen-code').innerText();
    await menu(page, 'Messages');
    await expect(page.getByText(/^Hello from Sunrise\. Bill 4 is/)).toBeVisible();
    await menu(page, 'Queue');
    await page.getByLabel('Letters on the screen').fill(code);
    await page.getByRole('button', { name: 'Connect the screen' }).click();
    await expect(patient.getByRole('heading', { name: 'Sunrise Family Care' })).toBeVisible({ timeout: 10_000 });
    await looksRight(patient, 'look-screen');
    await page.goto('/centre/cash/paper');
    // The whole logo is seen, nothing is cut off.
    const cut = await page.evaluate(() => [...document.images].filter((i) => { const [a, b] = [i.getBoundingClientRect(), i.parentElement!.getBoundingClientRect()]; return a.height > b.height + 1 || a.width > b.width + 1; }).length);
    expect(cut).toBe(0);
    await looksRight(page, 'look-paper');

    await page.goto('/centre/settings/look');
    await page.getByRole('button', { name: 'Larger text' }).click();
    await fits(page);
    await page.goto('/centre/settings/texts');
    await page.getByRole('button', { name: 'Change Reminder' }).click();
    await fits(page);
});
