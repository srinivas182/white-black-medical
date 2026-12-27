import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn } from './people';

const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: true }).filter({ visible: true }).first().click();
const answers = async (page: Page) => { await menu(page, 'Claims'); await press(page, /^Send and read answers/); await expect(page.getByRole('heading', { name: 'Last days' })).toBeVisible(); };

test('20 claims go with one tap, and every answer has a next step', async ({ page }) => {
    test.setTimeout(240_000);
    const clerk = number();
    const centre = `Answers ${clerk.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', number(), centre, `--claims=${clerk}`, '--link', '--answers']);
    await signIn(page, clerk);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await menu(page, 'Claims');
    await looksRight(page, 'answers-claims');
    await answers(page);
    await looksRight(page, 'answers-board');

    // One stays here, the others go.
    await page.getByLabel(/^Send the claim of Rajesh Pillay/).first().uncheck();
    await press(page, /^Send 23 claims/);
    await expect(done(page)).toContainText('23 claims are on the way');
    await expect(page.getByText('Rajesh Pillay').first()).toBeVisible();
    await expect(page.getByText('Group 1', { exact: true })).toBeVisible();
    await expect(async () => {
        await press(page, 'Ask for answers now');
        await expect(page.getByRole('button', { name: /^Open the answer for Johan Botha/ }).filter({ visible: true })).toHaveCount(2, { timeout: 4_000 });
    }).toPass({ timeout: 60_000 });
    await looksRight(page, 'answers-came');

    // Less than asked for: look at the account, write it down, decide about the rest.
    await page.getByRole('button', { name: /^Open the answer for Johan Botha/ }).filter({ visible: true }).last().click();
    await expect(page.getByRole('heading', { name: 'Pays a part' })).toBeVisible();
    await looksRight(page, 'answers-less');
    await press(page, 'Write down the payment');
    await expect(page.getByText('Look first, and then tick it.')).toBeVisible();
    await page.getByLabel('I have seen this money in the account of the centre').check();
    await press(page, 'Write down the payment');
    await expect(done(page)).toContainText('Written down');
    await expect(page.getByText('is still open.')).toBeVisible();
    await looksRight(page, 'answers-rest');
    await press(page, 'The patient pays, on the bill');
    await expect(page.getByRole('heading', { name: /open/ }).first()).toBeVisible();

    // They want to know more.
    await answers(page);
    await page.getByRole('button', { name: /^Open the answer for Sarah Adams/ }).filter({ visible: true }).first().click();
    await expect(page.getByRole('heading', { name: 'Wants to know more' })).toBeVisible();
    await looksRight(page, 'answers-needs');
    await press(page, 'I have sent it');
    await page.getByLabel('What did you send?').fill('The report of the visit');
    await press(page, 'It is sent');
    await expect(done(page)).toContainText('30 days again');

    // The answer came on paper.
    await press(page, 'Write down the answer');
    await page.getByLabel(/^They pay/).first().fill('100');
    await press(page, 'Save the answer');
    await expect(page.getByText('Write the reason, as it stands on the statement.')).toBeVisible();
    await page.getByLabel(/^Why less/).first().fill('Limit of the year');
    await looksRight(page, 'answers-hand');
    await press(page, 'Save the answer');
    await expect(done(page)).toContainText('The answer is written down');
    await expect(page.getByRole('heading', { name: 'Pays a part' })).toBeVisible();
});
