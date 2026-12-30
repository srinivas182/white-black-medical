import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn } from './people';

test('ward by ward: a day moves with a reason, champions say yes, a question is answered for all wards, and HQ sees numbers', async ({ page }) => {
    test.setTimeout(240_000);
    const owner = number();
    const centre = `Hillside ${owner.slice(5)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, '--beds=', '--ward-plan']);
    execFileSync('php', ['artisan', 'hq:add', owner, 'Naledi Mokoena', 'hq-super-admin']);
    await signIn(page, owner);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await page.goto('/centre/beds');
    await page.getByRole('button', { name: 'Ward by ward' }).click();
    await expect(page.getByRole('heading', { name: /^1 of \d wards work with it$/ })).toBeVisible();
    await looksRight(page, 'plan-all');

    // Nobody is a champion without saying yes.
    await page.getByRole('button', { name: 'Yes: Mothers, Day' }).click();
    await expect(done(page)).toContainText('Thank you');
    await expect(page.getByRole('heading', { name: 'You are asked' })).toHaveCount(0);

    // One question, answered for every ward.
    await page.getByRole('button', { name: /^Answer: .*first week/ }).click();
    await page.getByRole('button', { name: 'Send the answer' }).click();
    await expect(page.getByText('Write the answer, without the name of a patient.')).toBeVisible();
    await page.getByLabel('Your answer').fill('Made-up answer: only when the network is gone');
    await page.getByRole('button', { name: 'Send the answer' }).click();
    await expect(done(page)).toContainText('All wards can read it now.');

    // A day moves, and the ward reads why.
    await page.getByRole('button', { name: 'Open Ward B' }).click();
    await expect(page.getByRole('heading', { name: 'Champions' })).toBeVisible();
    await looksRight(page, 'plan-ward');
    await page.getByRole('button', { name: 'Move the day' }).click();
    const day = new Date(Date.now() + 20 * 864e5).toISOString().slice(0, 10);
    await page.getByLabel('Which day?').fill(day);
    await page.getByRole('button', { name: 'Write the day down' }).click();
    await expect(page.getByText('Write why the day moves. The ward wants to know it.')).toBeVisible();
    await page.getByLabel('Why does the day move?').fill('The new tablets come a week later');
    await page.getByRole('button', { name: 'Write the day down' }).click();
    await expect(done(page)).toContainText('The day is written down');
    await expect(page.getByText('The new tablets come a week later')).toBeVisible();

    // The last thing is ready. Only then a lead can sign, and the ward still does not begin.
    await page.getByRole('checkbox', { name: /champions have no own patients/ }).click();
    await page.getByLabel('What did you look at, and what do you think?').fill('I was on the ward this morning, and they are calm.');
    await page.getByRole('button', { name: 'Put my name under it' }).click();
    await expect(done(page)).toContainText('It opens nothing by itself.');
    await expect(page.getByRole('button', { name: 'The ward begins now' })).toHaveCount(0);

    await page.goto('/hq');
    await menu(page, 'Ward by ward');
    await expect(page.getByText(centre).filter({ visible: true }).first()).toBeVisible();
    await looksRight(page, 'plan-hq');
});
