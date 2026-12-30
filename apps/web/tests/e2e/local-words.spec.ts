import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn } from './people';

test.beforeAll(() => { execFileSync('php', ['artisan', 'demo:languages', '--read=40', '--trials']); execFileSync('php', ['artisan', 'demo:countries']); });

test('a patient says which text is not clear, HQ tries words with a person, and a new free day waits for a second person', async ({ page, browser }) => {
    test.setTimeout(240_000);
    await signIn(page, number());
    await page.waitForURL((u) => !u.pathname.includes('sign-in'));
    await page.goto('/me');
    await page.getByRole('button', { name: 'Is a text not clear?' }).click();
    const box = page.getByRole('dialog', { name: 'Is a text not clear?' });
    await expect(box.getByRole('heading', { name: 'Which text is not clear?' })).toBeVisible();
    await looksRight(page, 'unclear-choose');
    await box.getByRole('listitem').first().getByRole('button').click();
    await expect(box.getByRole('heading', { name: 'Why is it not clear?' })).toBeVisible();
    await box.getByRole('button', { name: 'I do not know a word' }).click();
    await expect(done(page)).toContainText('We do not know who told us.');

    const boss = number();
    execFileSync('php', ['artisan', 'hq:add', boss, 'Naledi Mokoena', 'hq-super-admin']);
    const hq = await (await browser.newContext()).newPage();
    await signIn(hq, boss);
    await hq.getByRole('button', { name: /HQ/ }).first().click();
    await setUpSecondStep(hq);
    await hq.goto('/hq');
    await menu(hq, 'Languages');
    await hq.getByRole('button', { name: 'Add a language' }).click();
    await hq.getByRole('button', { name: 'Add the language' }).click();
    await expect(hq.getByText('Write the name in the language itself.')).toBeVisible();
    await hq.getByRole('button', { name: 'Back', exact: true }).click();
    await hq.getByRole('button', { name: 'Try the words with people' }).click();
    await expect(hq.getByRole('heading', { name: /not clear$/ }).first()).toBeVisible();
    await looksRight(hq, 'trials-board');
    await hq.getByRole('button', { name: 'Sit down with a person' }).click();
    await expect(hq.getByRole('heading', { name: 'Text 1 of 8' })).toBeVisible();
    await hq.getByLabel(/^What did the person think/).fill('Made-up answer: it is about the next visit');
    await looksRight(hq, 'trials-sitting');
    await hq.getByRole('button', { name: 'Understood', exact: true }).click();
    await expect(hq.getByRole('heading', { name: 'Text 2 of 8' })).toBeVisible();
    await hq.getByRole('button', { name: 'Stop here' }).click();

    const day = new Date(Date.now() + (40 + Math.floor(Math.random() * 300)) * 864e5).toISOString().slice(0, 10);
    await hq.goto('/hq/countries/ZA');
    const card = hq.locator('section').filter({ has: hq.getByRole('heading', { name: 'Free days that are not each year' }) });
    await card.getByRole('button', { name: 'Add a day' }).click();
    await card.getByLabel('Day', { exact: true }).fill(day);
    await card.getByLabel('Name of the day').fill(`Made-up day ${boss.slice(5)}`);
    await card.getByLabel(/^Where does the day stand/).fill('Made-up notice for this test');
    await looksRight(hq, 'trials-day');
    await card.getByRole('button', { name: 'Write the day down' }).click();
    // The day by chance can be a holiday already: then it says so.
    await expect(hq.getByText(/It counts when a second person has looked at the source|This day is free already|stands on the list already/)).toBeVisible();
    await hq.context().close();
});
