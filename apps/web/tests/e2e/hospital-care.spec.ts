import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn } from './people';

test('hospitals at HQ: who cares, a talk with what was agreed, and who answers when', async ({ page }) => {
    test.setTimeout(240_000);
    const owner = number();
    const centre = `Vlei Hospital ${owner.slice(5)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, '--beds=', '--ward-plan']);
    execFileSync('php', ['artisan', 'hq:add', owner, 'Naledi Mokoena', 'hq-super-admin']);
    execFileSync('php', ['artisan', 'demo:hospitals', owner]);
    await signIn(page, owner);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.goto('/hq');
    await menu(page, 'Hospitals');
    await expect(page.getByRole('heading', { name: 'Who answers when' })).toBeVisible();
    await looksRight(page, 'care-all');

    const find = page.getByLabel('Find a hospital');
    if (await find.isVisible()) await find.fill(centre);
    await page.getByRole('button', { name: `Open ${centre}` }).click();
    await expect(page.getByRole('heading', { name: 'What was agreed' })).toBeVisible();
    await looksRight(page, 'care-one');

    await page.getByRole('button', { name: 'Write a talk down' }).click();
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(page.getByText('Write what you talked about, without a patient and without a name.')).toBeVisible();
    await page.getByLabel('What did you talk about?').fill('Made-up example: the second ward begins soon');
    await page.getByRole('button', { name: 'Something was agreed' }).click();
    await page.getByRole('textbox', { name: 'Agreed 1' }).fill('Made-up example: call on the first evening');
    const day = new Date(Date.now() + 5 * 864e5).toISOString().slice(0, 10);
    await page.getByLabel('Until').fill(day);
    await page.getByLabel(/^Next talk/).fill(day);
    await looksRight(page, 'care-talk');
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('What we agreed stands on top until it is done.');

    await page.getByRole('button', { name: 'Done: Made-up example: call on the first evening' }).click();
    await page.getByRole('button', { name: 'It is done' }).click();
    await expect(done(page)).toContainText('Tell the hospital.');

    // An hour goes into the plan. Other tests run beside this one, so only our own words are looked at.
    await page.getByRole('button', { name: 'All hospitals' }).click();
    await page.getByRole('button', { name: 'Add hours' }).click();
    await page.getByRole('button', { name: 'Put it in the plan' }).click();
    await expect(page.getByText('Choose the days.')).toBeVisible();
    await page.getByRole('button', { name: 'Sunday', exact: true }).click();
    await page.getByLabel('From').fill('22:00');
    await page.getByLabel('Until').fill('06:00');
    await page.getByLabel('Who answers').selectOption({ label: 'Naledi Mokoena' });
    await page.getByRole('button', { name: 'Put it in the plan' }).click();
    await expect(done(page)).toContainText('Look at the hours that are still empty.');
});
