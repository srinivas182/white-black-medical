import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn } from './people';

async function come(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
}

test('by the hour, what somebody wishes, a decision of two doctors, and the last steps', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [owner, doctor, nurse] = [number(), number(), number()];
    const centre = `Hillside ${owner.slice(5)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, '--beds=', `--round=${doctor}`, `--nurse=${nurse}`, '--close']);
    await come(page, nurse, centre);
    await page.goto('/centre/beds/hours');
    await expect(page.getByRole('heading', { name: 'One person has an hour without a line' })).toBeVisible();
    await looksRight(page, 'close-board');
    await page.getByRole('button', { name: /^Open: / }).first().click();
    await expect(page.getByText('A decision counts')).toBeVisible();
    await looksRight(page, 'close-hours');
    await page.getByRole('button', { name: /^Write \d\d:00$/ }).click();
    await page.getByRole('textbox', { name: /^Example: drip/ }).fill('abc');
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(page.getByText('Write a number, 0 or more.')).toBeVisible();
    await page.getByRole('textbox', { name: /^Example: drip/ }).fill('82,5');
    await page.getByRole('textbox', { name: /^Example: urine/ }).fill('60');
    await looksRight(page, 'close-write');
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('Written down');
    await expect(page.getByText(/82,5/).filter({ visible: true }).first()).toBeVisible();

    // What matters to this person.
    await page.getByRole('button', { name: 'Wishes', exact: true }).first().click();
    await expect(page.getByText('"My daughter, day and night."')).toBeVisible();
    await page.getByRole('button', { name: 'Write it down: What I do not want' }).click();
    await page.getByLabel('In the words of this person').fill('No visitors in the morning.');
    await page.getByLabel(/^Who said it/).fill('The patient');
    await page.getByRole('button', { name: 'Write it down', exact: true }).click();
    await expect(page.getByText('"No visitors in the morning."')).toBeVisible();
    await looksRight(page, 'close-words');

    // A second doctor reads a decision and agrees.
    const second = await (await browser.newContext()).newPage();
    await come(second, doctor, centre);
    await second.goto('/centre/beds/hours');
    await second.getByRole('button', { name: /^Open: / }).nth(1).click();
    await expect(second.getByText('Does not count yet. A second doctor has to agree').first()).toBeVisible();
    await second.getByRole('button', { name: 'Read all of it' }).click();
    await second.getByRole('checkbox', { name: /I have read every word/ }).click();
    await second.getByRole('button', { name: 'I agree, with my name' }).click();
    await expect(done(second)).toContainText('It counts');

    // Quiet pages for somebody who has died.
    await page.goto('/centre/beds/last');
    await looksRight(page, 'close-last-board');
    await page.getByRole('button', { name: /^Open: / }).first().click();
    await page.getByRole('button', { name: 'Done: Example: ask about faith and customs, and make room for them' }).click();
    await expect(done(page)).toContainText('Written down');
    await page.getByLabel('Who takes over?').fill('Mr Example Dlamini');
    await page.getByLabel('From where?').fill('Made-up undertaker');
    await page.getByRole('button', { name: 'Write it down', exact: true }).click();
    await expect(page.getByText('Choose the second person who looked.')).toBeVisible();
    await looksRight(page, 'close-last');
    await page.getByLabel('Who looked together with you?').selectOption({ index: 1 });
    await page.getByRole('checkbox', { name: /We both read the name and the band/ }).click();
    await page.getByRole('button', { name: 'Write it down', exact: true }).click();
    await expect(page.getByText('Mr Example Dlamini')).toBeVisible();
    await page.goto('/centre/beds/last/sheets');
    await looksRight(page, 'close-last-sheet');
    await page.goto('/centre/beds/hours/sheets');
    await looksRight(page, 'close-sheets');
});
